<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\RelationManagers;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ChangeIncidentFollowUps;
use App\Domain\Knowledge\Actions\CreateTaskFromFollowUp;
use App\Domain\Knowledge\Actions\FollowUpTaskResult;
use App\Domain\Knowledge\Enums\FollowUpStatus;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\Audience;
use App\Domain\Shared\Database\CzechCollation;
use App\Filament\Concerns\EnforcesRelationManagerAccessRule;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\IncidentResource\Concerns\GuardsEntrySecrets;
use App\Filament\Resources\TaskResource;
use App\Providers\LocalisationServiceProvider;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The follow-ups of an incident on its hub (INC-02, INC-05; D-01, D-02, D-03, D-06): a title, optional details, an
 * optional due date and a status (open, done, cancelled), listed open first and by due date. They can be narrowed by
 * status and to the overdue ones: open and due before today in the incident's own zone. Every write is a call of
 * {@see ChangeIncidentFollowUps} through the guarded path of {@see GuardsEntrySecrets}.
 *
 * A follow-up becomes a Kokpit task through a dialog (INC-05; D-12, D-13, D-14): its title, details and due date are the
 * only defaults (planning decision PD-3: nothing of the incident is copied), the dialog warns while the chosen project is
 * visible to the client, and the task column then shows the link, the archived state or the deleted state. The typed
 * title and description pass the entry secret guard before a task exists (21 WR-03). Admin only,
 * and read-only while the incident is archived (PD-4).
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
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('task'))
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
                $this->taskColumn(),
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
            ->recordActions([$this->createTaskAction(), $this->openTaskAction(), $this->editAction(), $this->deleteAction()])
            ->emptyStateHeading(__('knowledge.incident_entries.empty.follow_ups'));
    }

    /**
     * The task of the follow-up (R-21-13-1): the link to an active task, the archived task in gray with the same link, or
     * a gray note that the task no longer exists (the row was deleted for good; D-14). Empty while no task was ever made.
     */
    private function taskColumn(): TextColumn
    {
        return TextColumn::make('task_state')
            ->label(__('knowledge.incident_entries.fields.task'))
            ->state(static function (Model $record): ?string {
                assert($record instanceof IncidentFollowUp);

                $task = $record->task;

                if ($record->task_id !== null && $task !== null) {
                    return trans()->string($task->trashed() ? 'knowledge.follow_up_task.task_archived' : 'knowledge.follow_up_task.open_task', ['reference' => $task->reference]);
                }

                return $record->task_linked_at !== null ? trans()->string('knowledge.follow_up_task.task_missing') : null;
            })
            ->color(static function (Model $record): ?string {
                assert($record instanceof IncidentFollowUp);

                return $record->task === null || $record->task->trashed() ? 'gray' : null;
            })
            ->url(static function (Model $record): ?string {
                assert($record instanceof IncidentFollowUp);

                return $record->task === null ? null : TaskResource::getUrl('view', ['record' => $record->task]);
            });
    }

    /**
     * The dialog that turns a follow-up into a task (R-21-13-2; D-12, PD-3). Shown while the follow-up has no task and the
     * incident is active. A press from a tab that was opened before the task existed still reaches the Action, which
     * answers with the existing task (D-13).
     */
    private function createTaskAction(): Action
    {
        return Action::make('createTask')
            ->label(__('knowledge.follow_up_task.action'))
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->modalHeading(__('knowledge.follow_up_task.heading'))
            ->modalDescription(__('knowledge.follow_up_task.description'))
            ->modalSubmitActionLabel(__('knowledge.follow_up_task.submit'))
            ->modalWidth(Width::TwoExtraLarge)
            ->visible(function (Model $record): bool {
                assert($record instanceof IncidentFollowUp);

                return ! $this->incidentArchived()
                    && ($record->task_id === null || $this->createTaskMountedFor($record));
            })
            ->fillForm(function (Model $record): array {
                assert($record instanceof IncidentFollowUp);

                $this->clearEntryGuard();

                // Only the follow-up's own texts; nothing of the incident (PD-3).
                return [
                    'project_id' => $this->incidentProjectId(),
                    'title' => $record->title,
                    'description' => $record->details,
                    'due_date' => $record->due_date?->format('Y-m-d'),
                ];
            })
            ->schema([
                Select::make('project_id')
                    ->label(__('knowledge.follow_up_task.fields.project'))
                    ->options(fn (): array => $this->taskProjectOptions())
                    ->searchable()
                    ->native(false)
                    ->required()
                    ->live()
                    ->helperText(fn (): ?string => $this->incidentProjectMissing() ? trans()->string('knowledge.follow_up_task.project_missing') : null),
                Callout::make(__('knowledge.follow_up_task.client_visible_warning'))
                    ->color('warning')
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->extraAttributes(['role' => 'alert', 'data-kokpit-client-visible-warning' => 'true'])
                    ->visible(fn (Get $get): bool => $this->projectIsClientVisible($get('project_id'))),
                TextInput::make('title')
                    ->label(__('knowledge.follow_up_task.fields.title'))
                    ->required()
                    ->maxLength(IncidentFollowUp::MAX_TITLE_LENGTH),
                Textarea::make('description')
                    ->label(__('knowledge.follow_up_task.fields.description'))
                    ->rows(4)
                    ->maxLength(IncidentFollowUp::MAX_DETAILS_LENGTH),
                DatePicker::make('due_date')
                    ->label(__('knowledge.follow_up_task.fields.due_date')),
                ...$this->entryGuardComponents(),
            ])
            ->action(function (array $data, Action $action, Model $record): void {
                abort_unless(IncidentResource::canAccess(), 403);

                $actor = auth()->user();
                assert($actor instanceof User);

                $hub = $this->incident();
                $title = $data['title'] ?? null;
                $description = $data['description'] ?? null;
                $acknowledged = false;

                try {
                    $result = $this->runEntryGuarded(
                        static function (bool $acknowledge) use ($actor, $hub, $record, $data, $title, $description, &$acknowledged): FollowUpTaskResult {
                            $acknowledged = $acknowledge;

                            return app(CreateTaskFromFollowUp::class)->handle(
                                $actor,
                                $hub,
                                $record->getKey(),
                                $data['project_id'] ?? null,
                                $title,
                                $description,
                                $data['due_date'] ?? null,
                                acknowledge: $acknowledge,
                            );
                        },
                        ['title' => is_string($title) ? $title : null, 'description' => is_string($description) ? $description : null],
                        $action,
                        (bool) ($data['acknowledge_secret'] ?? false),
                    );
                } catch (ValidationException $invalid) {
                    $this->refuseEntry($action, $invalid);

                    return;
                } catch (ModelNotFoundException) {
                    $this->failEntry($action, trans()->string('knowledge.incidents.errors.archived'));

                    return;
                }

                // Refused by the guard: the dialog stays open with the callouts.
                if (! $result instanceof FollowUpTaskResult) {
                    return;
                }

                if ($acknowledged && $result->created) {
                    // The hub is marked sensitive by an acknowledged finding; the page above re-reads its metadata block.
                    $this->dispatch('incident-hub-changed');
                }

                $notification = Notification::make()
                    ->title(trans()->string('knowledge.follow_up_task.notifications.'.($result->created ? 'created' : 'already_linked'), ['reference' => $result->task->reference]));

                ($result->created ? $notification->success() : $notification->info())->send();
            });
    }

    /**
     * The link to the task that replaces the button once the task exists (R-21-13-3; D-13).
     */
    private function openTaskAction(): Action
    {
        return Action::make('openTask')
            ->label(static function (Model $record): string {
                assert($record instanceof IncidentFollowUp);

                return __('knowledge.follow_up_task.open_task', ['reference' => $record->task->reference ?? '']);
            })
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->url(static function (Model $record): ?string {
                assert($record instanceof IncidentFollowUp);

                return $record->task === null ? null : TaskResource::getUrl('view', ['record' => $record->task]);
            })
            ->visible(static function (Model $record): bool {
                assert($record instanceof IncidentFollowUp);

                return $record->task_id !== null && $record->task !== null;
            });
    }

    /**
     * Whether the createTask dialog is open for this very row. The row may have got its task since the page was drawn;
     * the press then still reaches the Action, which reports the existing task instead of doing nothing.
     */
    private function createTaskMountedFor(IncidentFollowUp $record): bool
    {
        foreach ($this->mountedActions ?? [] as $mounted) {
            $context = $mounted['context'] ?? [];

            if (($mounted['name'] ?? null) === 'createTask' && (string) ($context['recordKey'] ?? '') === (string) $record->getKey()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The open, selectable projects a task may be created in, `KEY · name`, in Czech order of the key.
     *
     * @return array<string, string>
     */
    private function taskProjectOptions(): array
    {
        $options = [];

        $query = Project::query()->selectable()->open();
        CzechCollation::orderBy($query, 'key');

        foreach ($query->orderBy('id')->get(['id', 'key', 'name']) as $project) {
            $options[$project->id] = $project->key.' · '.$project->name;
        }

        return $options;
    }

    /**
     * The incident's project when it can take tasks, otherwise null (the Admin must choose one).
     */
    private function incidentProjectId(): ?string
    {
        $projectId = $this->incident()->project_id;

        if ($projectId === null || ! Str::isUuid($projectId)) {
            return null;
        }

        return Project::query()->selectable()->open()->whereKey($projectId)->exists() ? $projectId : null;
    }

    /**
     * Whether the incident has a project that cannot take tasks (done or archived).
     */
    private function incidentProjectMissing(): bool
    {
        return $this->incident()->project_id !== null && $this->incidentProjectId() === null;
    }

    /**
     * Whether the chosen project is visible to the client (PD-3).
     */
    private function projectIsClientVisible(mixed $projectId): bool
    {
        if (! is_string($projectId) || ! Str::isUuid($projectId)) {
            return false;
        }

        return Project::query()->whereKey($projectId)->where('client_visible', true)->exists();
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
