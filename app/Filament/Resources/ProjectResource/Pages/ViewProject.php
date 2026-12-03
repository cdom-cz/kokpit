<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\CreateRetrospective;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Actions\UpdateProject;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Projects\Models\Project;
use App\Filament\Concerns\ShowsCodeBreadcrumbs;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Widgets\ProjectTimeStats;
use App\Filament\Resources\RetrospectiveResource;
use App\Filament\Resources\TaskResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

final class ViewProject extends ViewRecord
{
    use ShowsCodeBreadcrumbs;

    protected static string $resource = ProjectResource::class;

    protected function breadcrumbCode(): string
    {
        $project = $this->getRecord();

        return $project instanceof Project ? $project->key : __('kokpit.projects.model_label');
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('board')
                ->label(__('kokpit.task_board.project_action'))
                ->icon(Heroicon::OutlinedViewColumns)
                ->color('gray')
                ->url(fn (): string => ProjectResource::getUrl('board', ['record' => $this->getRecord()])),
            $this->newTaskAction(),
            $this->changeStatusAction(),
            $this->retrospectiveAction(),
            EditAction::make(),
            ProjectResource::archiveAction(DeleteAction::make()),
            ProjectResource::restoreAction(RestoreAction::make()),
        ];
    }

    /**
     * "Nový úkol" (D-07): the quick create modal of the task list with this project locked.
     * Hidden, not disabled, for a Done project, an archived project and a project of an
     * archived client; the project is read from the page record, never from the modal.
     */
    private function newTaskAction(): Action
    {
        $project = $this->getRecord();
        assert($project instanceof Project);

        return TaskResource::quickCreateAction($project, lockProject: true)
            ->color('gray')
            ->visible(fn (): bool => TaskResource::canAccess()
                && Project::query()->selectable()->open()->whereKey($project->getKey())->exists());
    }

    /**
     * "Změnit stav" (D-12): the status is changed from the project page with the same effect as
     * saving the edit form. The write is {@see UpdateProject} with the status only (every other
     * column, the tags and the billing row keep their values, one history row is written). The
     * action is shown only while {@see ProjectResource::canEdit()} holds and the project is not
     * archived; the body checks it again, because /livewire/update is public and UpdateProject has
     * no Gate of its own.
     */
    private function changeStatusAction(): Action
    {
        return Action::make('changeStatus')
            ->label(__('kokpit.tasks.actions.change_status'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->modalHeading(__('kokpit.projects.actions.change_status_heading'))
            ->modalSubmitActionLabel(__('kokpit.tasks.actions.change_status_submit'))
            ->successNotificationTitle(__('kokpit.projects.notifications.status_changed'))
            ->visible(function (): bool {
                $project = $this->getRecord();

                return $project instanceof Project && ProjectResource::canEdit($project) && ! $project->trashed();
            })
            ->fillForm(function (): array {
                $project = $this->getRecord();
                assert($project instanceof Project);

                return ['status' => ProjectResource::enumValue($project->status)];
            })
            ->schema([
                Select::make('status')
                    ->label(__('kokpit.projects.fields.status'))
                    ->options(ProjectStatus::class)
                    ->required()
                    ->native(false),
            ])
            ->action(function (array $data, Action $action): void {
                $project = $this->getRecord();
                assert($project instanceof Project);

                abort_unless(ProjectResource::canAccess() && ProjectResource::canEdit($project) && ! $project->trashed(), 403);

                $status = ProjectStatus::tryFrom((string) ProjectResource::enumValue($data['status'] ?? null));

                if (! $status instanceof ProjectStatus) {
                    throw ValidationException::withMessages(['mountedActions.0.data.status' => __('kokpit.projects.errors.status_invalid')]);
                }

                try {
                    app(UpdateProject::class)->handle($project, ['status' => $status->value]);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages([
                        'mountedActions.0.data.status' => $e->errors()['status'] ?? [(string) collect($e->errors())->flatten()->first()],
                    ]);
                }

                // The disabled form of the view page shows the new status in the same response.
                $project->refresh();
                $this->refreshFormData(['status']);

                $action->success();
            });
    }

    /**
     * "Vytvořit retrospektivu" / "Otevřít retrospektivu" (RETRO-01; D-15, D-16): creates the one live retrospective of
     * the project and opens it, or opens the live one that already exists. The label follows the state. The action is
     * shown only to who may use the Retrospectives section, and only while a live retrospective exists or the project
     * is selectable (not archived, client not archived; a finished project is allowed). The body checks the access
     * again, because /livewire/update is public; {@see CreateRetrospective} authorises and is race-safe, so a second tab
     * that pressed the button too opens the same retrospective.
     */
    private function retrospectiveAction(): Action
    {
        return Action::make('retrospective')
            ->label(fn (): string => $this->hasLiveRetrospective()
                ? trans()->string('knowledge.retrospectives.actions.open')
                : trans()->string('knowledge.retrospectives.actions.create'))
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('gray')
            ->visible(function (): bool {
                $project = $this->getRecord();

                return $project instanceof Project
                    && RetrospectiveResource::canAccess()
                    && ($this->hasLiveRetrospective() || Project::query()->selectable()->whereKey($project->getKey())->exists());
            })
            ->action(function (): void {
                abort_unless(RetrospectiveResource::canAccess(), 403);

                $project = $this->getRecord();
                assert($project instanceof Project);

                $actor = auth()->user();
                assert($actor instanceof User);

                try {
                    $result = app(CreateRetrospective::class)->handle($actor, $project);
                } catch (ValidationException $e) {
                    // An archived project or client: nothing is created, and the Admin is told why.
                    Notification::make()
                        ->danger()
                        ->title((string) collect($e->errors())->flatten()->first())
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title(trans()->string($result->created ? 'knowledge.retrospectives.notifications.created' : 'knowledge.retrospectives.notifications.opened'))
                    ->send();

                $this->redirect(RetrospectiveResource::getUrl('view', ['record' => $result->article]));
            });
    }

    /**
     * Whether the project has a live (not archived) retrospective.
     */
    private function hasLiveRetrospective(): bool
    {
        $project = $this->getRecord();

        return $project instanceof Project
            && KnowledgeArticle::query()
                ->where('kind', ArticleKind::Retrospective->value)
                ->where('project_id', $project->getKey())
                ->exists();
    }

    /**
     * The time row of the project (PR-05); the widget refuses everybody but the Admin.
     *
     * @return array<class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [ProjectTimeStats::class];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $project = $this->getRecord();

        return $project instanceof Project ? ProjectResource::fillBillingState($project, $data) : $data;
    }
}
