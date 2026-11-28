<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\RelationManagers;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ChangeIncidentTimeline;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\IncidentTime;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\Audience;
use App\Filament\Concerns\EnforcesRelationManagerAccessRule;
use App\Filament\Resources\IncidentResource\Concerns\GuardsEntrySecrets;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The timeline of an incident on its hub (INC-02; D-01, D-02, D-03, D-06): what happened and when, one entry per line,
 * listed by time. The time is entered as the wall-clock time of the incident's own zone and shown in that zone with the
 * zone named. Every write is a call of {@see ChangeIncidentTimeline} through the guarded path of
 * {@see GuardsEntrySecrets}. Admin only, and read-only while the incident is archived (PD-4).
 */
#[AccessRule(Audience::AdminOnly, reason: 'The timeline of an incident is part of its internal post-mortem; a Partner never sees it.')]
final class IncidentTimelineRelationManager extends RelationManager
{
    use EnforcesRelationManagerAccessRule;
    use GuardsEntrySecrets;

    protected static string $relationship = 'timelineEntries';

    /**
     * A relation manager on a view page is read-only by default, which would hide the actions.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('knowledge.incidents.sections.timeline');
    }

    /**
     * The hub shows the title as the heading of its section, so the table carries none of its own.
     */
    protected function getTableHeading(): string
    {
        return '';
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort(static fn (Builder $query): Builder => $query->orderBy('occurred_at')->orderBy('id'))
            ->columns([
                TextColumn::make('occurred_at')
                    ->label(__('knowledge.incident_entries.fields.occurred_at'))
                    ->state(fn (IncidentTimelineEntry $record): string => IncidentTime::format($record->occurred_at, $this->incidentZone()))
                    ->extraAttributes(['style' => 'white-space: nowrap;']),
                TextColumn::make('text')
                    ->label(__('knowledge.incident_entries.fields.text'))
                    ->wrap(),
            ])
            ->paginated(false)
            ->headerActions([$this->createAction()])
            ->recordActions([$this->editAction(), $this->deleteAction()])
            ->emptyStateHeading(__('knowledge.incident_entries.empty.timeline'));
    }

    private function createAction(): Action
    {
        return Action::make('create')
            ->label(__('knowledge.incident_entries.actions.add_timeline'))
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading(__('knowledge.incident_entries.actions.add_timeline'))
            ->modalWidth(Width::TwoExtraLarge)
            ->hidden(fn (): bool => $this->incidentArchived())
            ->fillForm(function (): null {
                $this->clearEntryGuard();

                return null;
            })
            ->schema($this->formComponents())
            ->action(function (array $data, Action $action): void {
                $occurredAt = $data['occurred_at'] ?? null;
                $text = $data['text'] ?? null;

                $this->changeEntry(
                    $action,
                    $data,
                    ['text' => is_string($text) ? $text : null],
                    'added',
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentTimeline::class)->add($actor, $hub, $occurredAt, $text, $acknowledge),
                );
            });
    }

    private function editAction(): Action
    {
        return Action::make('edit')
            ->label(__('knowledge.incident_entries.actions.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->iconButton()
            ->modalHeading(__('knowledge.incident_entries.actions.edit'))
            ->modalWidth(Width::TwoExtraLarge)
            ->hidden(fn (): bool => $this->incidentArchived())
            ->fillForm(function (Model $record): array {
                assert($record instanceof IncidentTimelineEntry);

                $this->clearEntryGuard();

                // The state is the instant in the application zone (UTC); the picker shows it in the incident's zone.
                return ['occurred_at' => $record->occurred_at, 'text' => $record->text];
            })
            ->schema($this->formComponents())
            ->action(function (array $data, Action $action, Model $record): void {
                $occurredAt = $data['occurred_at'] ?? null;
                $text = $data['text'] ?? null;
                $id = $record->getKey();

                $this->changeEntry(
                    $action,
                    $data,
                    ['text' => is_string($text) ? $text : null],
                    'saved',
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentTimeline::class)->update($actor, $hub, $id, $occurredAt, $text, $acknowledge),
                );
            });
    }

    private function deleteAction(): Action
    {
        return Action::make('delete')
            ->label(__('knowledge.incident_entries.actions.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->iconButton()
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('knowledge.incident_entries.actions.delete_heading'))
            ->modalDescription(__('knowledge.incident_entries.actions.delete_description'))
            ->hidden(fn (): bool => $this->incidentArchived())
            ->action(function (Action $action, Model $record): void {
                $id = $record->getKey();

                $this->changeEntry(
                    $action,
                    [],
                    [],
                    'deleted',
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentTimeline::class)->remove($actor, $hub, $id),
                );
            });
    }

    /**
     * The dialog of an add and of an edit: the time in the incident's zone, the text and the guard callouts.
     *
     * @return array<Component>
     */
    private function formComponents(): array
    {
        return [
            ...$this->entryGuardComponents(),
            DateTimePicker::make('occurred_at')
                ->label(__('knowledge.incident_entries.fields.occurred_at'))
                ->hint(fn (): string => $this->incidentZone())
                ->seconds(false)
                ->required()
                ->timezone(fn (): string => $this->incidentZone())
                ->validationMessages(['required' => __('knowledge.incident_entries.errors.time_required')]),
            Textarea::make('text')
                ->label(__('knowledge.incident_entries.fields.text'))
                ->rows(4)
                ->required()
                ->maxLength(IncidentTimelineEntry::MAX_TEXT_LENGTH)
                ->validationMessages([
                    'required' => __('knowledge.incident_entries.errors.text_required'),
                    'max' => __('knowledge.incident_entries.errors.text_too_long', ['max' => IncidentTimelineEntry::MAX_TEXT_LENGTH]),
                ]),
        ];
    }
}
