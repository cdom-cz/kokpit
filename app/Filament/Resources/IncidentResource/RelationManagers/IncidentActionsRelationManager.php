<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\RelationManagers;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ChangeIncidentActions;
use App\Domain\Knowledge\Models\IncidentAction;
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
 * The actions taken during an incident on its hub (INC-02; D-01, D-02, D-03, D-06): what was done, with an optional time
 * in the incident's own zone. Every write is a call of {@see ChangeIncidentActions} through the guarded path of
 * {@see GuardsEntrySecrets}. Admin only, and read-only while the incident is archived (PD-4).
 */
#[AccessRule(Audience::AdminOnly, reason: 'The actions taken during an incident are part of its internal post-mortem; a Partner never sees them.')]
final class IncidentActionsRelationManager extends RelationManager
{
    use EnforcesRelationManagerAccessRule;
    use GuardsEntrySecrets;

    protected static string $relationship = 'actionsTaken';

    /**
     * A relation manager on a view page is read-only by default, which would hide the actions.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('knowledge.incidents.sections.actions');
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
            // PostgreSQL sorts a missing time last in an ascending order, so the rows with a time come first.
            ->defaultSort(static fn (Builder $query): Builder => $query->orderBy('taken_at')->orderBy('created_at')->orderBy('id'))
            ->columns([
                TextColumn::make('text')
                    ->label(__('knowledge.incident_entries.fields.text'))
                    ->wrap(),
                TextColumn::make('taken_at')
                    ->label(__('knowledge.incident_entries.fields.taken_at'))
                    ->state(fn (IncidentAction $record): ?string => $record->taken_at === null ? null : IncidentTime::format($record->taken_at, $this->incidentZone()))
                    ->extraAttributes(['style' => 'white-space: nowrap;']),
            ])
            ->paginated(false)
            ->headerActions([$this->createAction()])
            ->recordActions([$this->editAction(), $this->deleteAction()])
            ->emptyStateHeading(__('knowledge.incident_entries.empty.actions'));
    }

    private function createAction(): Action
    {
        return Action::make('create')
            ->label(__('knowledge.incident_entries.actions.add_action'))
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading(__('knowledge.incident_entries.actions.add_action'))
            ->modalWidth(Width::TwoExtraLarge)
            ->hidden(fn (): bool => $this->incidentArchived())
            ->fillForm(function (): null {
                $this->clearEntryGuard();

                return null;
            })
            ->schema($this->formComponents())
            ->action(function (array $data, Action $action): void {
                $text = $data['text'] ?? null;
                $takenAt = $data['taken_at'] ?? null;

                $this->changeEntry(
                    $action,
                    $data,
                    ['text' => is_string($text) ? $text : null],
                    'added',
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentActions::class)->add($actor, $hub, $text, $takenAt, $acknowledge),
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
                assert($record instanceof IncidentAction);

                $this->clearEntryGuard();

                // The state is the instant in the application zone (UTC); the picker shows it in the incident's zone.
                return ['text' => $record->text, 'taken_at' => $record->taken_at];
            })
            ->schema($this->formComponents())
            ->action(function (array $data, Action $action, Model $record): void {
                $text = $data['text'] ?? null;
                $takenAt = $data['taken_at'] ?? null;
                $id = $record->getKey();

                $this->changeEntry(
                    $action,
                    $data,
                    ['text' => is_string($text) ? $text : null],
                    'saved',
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentActions::class)->update($actor, $hub, $id, $text, $takenAt, $acknowledge),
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
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentActions::class)->remove($actor, $hub, $id),
                );
            });
    }

    /**
     * The dialog of an add and of an edit: the text, the optional time in the incident's zone and the guard callouts.
     *
     * @return array<Component>
     */
    private function formComponents(): array
    {
        return [
            ...$this->entryGuardComponents(),
            Textarea::make('text')
                ->label(__('knowledge.incident_entries.fields.text'))
                ->rows(4)
                ->required()
                ->maxLength(IncidentAction::MAX_TEXT_LENGTH)
                ->autofocus()
                ->validationMessages([
                    'required' => __('knowledge.incident_entries.errors.text_required'),
                    'max' => __('knowledge.incident_entries.errors.text_too_long', ['max' => IncidentAction::MAX_TEXT_LENGTH]),
                ]),
            DateTimePicker::make('taken_at')
                ->label(__('knowledge.incident_entries.fields.taken_at'))
                ->hint(fn (): string => $this->incidentZone())
                ->seconds(false)
                ->timezone(fn (): string => $this->incidentZone()),
        ];
    }
}
