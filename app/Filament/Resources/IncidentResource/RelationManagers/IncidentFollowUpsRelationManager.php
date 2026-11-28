<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\RelationManagers;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ChangeIncidentFollowUps;
use App\Domain\Knowledge\Enums\FollowUpStatus;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\Audience;
use App\Filament\Concerns\EnforcesRelationManagerAccessRule;
use App\Filament\Resources\IncidentResource\Concerns\GuardsEntrySecrets;
use App\Providers\LocalisationServiceProvider;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The follow-ups of an incident on its hub (INC-02, INC-05; D-01, D-02, D-03, D-06): a title, optional details, an
 * optional due date and a status (open, done, cancelled), listed open first and by due date. They can be narrowed by
 * status and to the overdue ones: open and due before today in the incident's own zone. Every write is a call of
 * {@see ChangeIncidentFollowUps} through the guarded path of {@see GuardsEntrySecrets}. The action that turns a follow-up
 * into a task follows in plan 21-13. Admin only, and read-only while the incident is archived (PD-4).
 */
#[AccessRule(Audience::AdminOnly, reason: 'The follow-ups of an incident are part of its internal post-mortem; a Partner never sees them.')]
final class IncidentFollowUpsRelationManager extends RelationManager
{
    use EnforcesRelationManagerAccessRule;
    use GuardsEntrySecrets;

    protected static string $relationship = 'followUps';

    /**
     * A relation manager on a view page is read-only by default, which would hide the actions.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('knowledge.incidents.sections.follow_ups');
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
            // Open first, then by due date (a missing date sorts last in PostgreSQL), then by age.
            ->defaultSort(static fn (Builder $query): Builder => $query
                ->orderByRaw("case when status = 'open' then 0 else 1 end")
                ->orderBy('due_date')
                ->orderBy('created_at')
                ->orderBy('id'))
            ->columns([
                TextColumn::make('title')
                    ->label(__('knowledge.incident_entries.fields.title'))
                    ->weight(FontWeight::SemiBold)
                    ->wrap(),
                TextColumn::make('details')
                    ->label(__('knowledge.incident_entries.fields.details'))
                    ->lineClamp(1)
                    ->tooltip(static fn (?string $state): ?string => $state),
                TextColumn::make('due_date')
                    ->label(__('knowledge.incident_entries.fields.due_date'))
                    ->date(LocalisationServiceProvider::DATE_FORMAT)
                    ->extraAttributes(['style' => 'white-space: nowrap;']),
                TextColumn::make('status')
                    ->label(__('knowledge.incident_entries.fields.status'))
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('knowledge.incident_entries.fields.status'))
                    ->options(FollowUpStatus::class),
                Filter::make('overdue')
                    ->label(__('knowledge.incident_entries.filters.overdue'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query
                        ->where('status', FollowUpStatus::Open->value)
                        ->where('due_date', '<', CarbonImmutable::now($this->incidentZone())->format('Y-m-d'))),
            ])
            ->paginated(false)
            ->headerActions([$this->createAction()])
            ->recordActions([$this->editAction(), $this->deleteAction()])
            ->emptyStateHeading(__('knowledge.incident_entries.empty.follow_ups'));
    }

    private function createAction(): Action
    {
        return Action::make('create')
            ->label(__('knowledge.incident_entries.actions.add_follow_up'))
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading(__('knowledge.incident_entries.actions.add_follow_up'))
            ->modalWidth(Width::TwoExtraLarge)
            ->hidden(fn (): bool => $this->incidentArchived())
            ->fillForm(function (): null {
                $this->clearEntryGuard();

                return null;
            })
            ->schema($this->formComponents())
            ->action(function (array $data, Action $action): void {
                $title = $data['title'] ?? null;
                $details = $data['details'] ?? null;
                $dueDate = $data['due_date'] ?? null;
                $status = $data['status'] ?? null;

                $this->changeEntry(
                    $action,
                    $data,
                    ['title' => is_string($title) ? $title : null, 'details' => is_string($details) ? $details : null],
                    'added',
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentFollowUps::class)->add($actor, $hub, $title, $details, $dueDate, $status, $acknowledge),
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
                assert($record instanceof IncidentFollowUp);

                $this->clearEntryGuard();

                return [
                    'title' => $record->title,
                    'details' => $record->details,
                    'due_date' => $record->due_date?->format('Y-m-d'),
                    'status' => $record->status->value,
                ];
            })
            ->schema($this->formComponents())
            ->action(function (array $data, Action $action, Model $record): void {
                $title = $data['title'] ?? null;
                $details = $data['details'] ?? null;
                $dueDate = $data['due_date'] ?? null;
                $status = $data['status'] ?? null;
                $id = $record->getKey();

                $this->changeEntry(
                    $action,
                    $data,
                    ['title' => is_string($title) ? $title : null, 'details' => is_string($details) ? $details : null],
                    'saved',
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentFollowUps::class)->update($actor, $hub, $id, $title, $details, $dueDate, $status, $acknowledge),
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
                    static fn (User $actor, KnowledgeArticle $hub, bool $acknowledge) => app(ChangeIncidentFollowUps::class)->remove($actor, $hub, $id),
                );
            });
    }

    /**
     * The dialog of an add and of an edit: the title, the details, the due date, the status and the guard callouts.
     *
     * @return array<Component>
     */
    private function formComponents(): array
    {
        return [
            ...$this->entryGuardComponents(),
            TextInput::make('title')
                ->label(__('knowledge.incident_entries.fields.title'))
                ->required()
                ->maxLength(IncidentFollowUp::MAX_TITLE_LENGTH)
                ->autofocus()
                ->validationMessages([
                    'required' => __('knowledge.incident_entries.errors.title_required'),
                    'max' => __('knowledge.incident_entries.errors.title_too_long', ['max' => IncidentFollowUp::MAX_TITLE_LENGTH]),
                ]),
            Textarea::make('details')
                ->label(__('knowledge.incident_entries.fields.details'))
                ->rows(3)
                ->maxLength(IncidentFollowUp::MAX_DETAILS_LENGTH)
                ->validationMessages([
                    'max' => __('knowledge.incident_entries.errors.details_too_long', ['max' => IncidentFollowUp::MAX_DETAILS_LENGTH]),
                ]),
            DatePicker::make('due_date')
                ->label(__('knowledge.incident_entries.fields.due_date')),
            Select::make('status')
                ->label(__('knowledge.incident_entries.fields.status'))
                ->options(FollowUpStatus::class)
                ->default(FollowUpStatus::Open->value)
                ->native(false)
                ->required()
                ->validationMessages(['required' => __('knowledge.incident_entries.errors.state_invalid')]),
        ];
    }
}
