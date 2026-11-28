<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Pages;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Actions\UpdateIncidentDetails;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentActionsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentCausesRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentFollowUpsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentTimelineRelationManager;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

/**
 * The hub of one incident, the post-mortem screen (INC-02; D-06): the metadata block on top, then one section for each
 * of the causes, the timeline, the actions taken and the follow-ups, each embedding its own table component with an
 * inline add, edit and delete, then the Markdown description, and below it the history and the images as tabs. The
 * sections are never tabs. The edit, archive and restore buttons and the Partner refusal are those of the reused article
 * page; the heading leads with the number.
 */
final class ViewIncident extends ViewKnowledgeArticle
{
    protected static string $resource = IncidentResource::class;

    /**
     * The post-mortem sections in the order of the hub: the key of the heading in `knowledge.incidents.sections.*` and
     * the manager embedded in it.
     *
     * @var array<string, class-string<RelationManager>>
     */
    private const array SECTIONS = [
        'causes' => IncidentCausesRelationManager::class,
        'timeline' => IncidentTimelineRelationManager::class,
        'actions' => IncidentActionsRelationManager::class,
        'follow_ups' => IncidentFollowUpsRelationManager::class,
    ];

    public function getTitle(): string
    {
        $record = $this->getRecord();
        assert($record instanceof KnowledgeArticle);

        return $record->incidentReference().' · '.$record->title;
    }

    /**
     * The layout of the hub (R-21-11-4, D-06): metadata, the four sections, the description, then the tabs of the
     * remaining relation managers.
     */
    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        $sections = [];

        foreach (self::SECTIONS as $key => $manager) {
            $sections[] = $this->sectionComponent($key, $manager);
        }

        return $schema
            ->record($this->getRecord())
            ->components([
                ...IncidentResource::metadataComponents(),
                ...$sections,
                ...IncidentResource::descriptionComponents(),
                $this->getRelationManagersContentComponent(),
            ]);
    }

    /**
     * Only the history and the images are tabs: the section managers are embedded in the hub itself, so they must not
     * render a second time below it.
     *
     * @return array<int|string, mixed>
     */
    #[Unexposed]
    public function getRelationManagers(): array
    {
        return array_filter(
            parent::getRelationManagers(),
            static fn (mixed $manager): bool => ! in_array($manager, self::SECTIONS, true),
        );
    }

    /**
     * The edit button first, then the details dialog, then archive and restore of the reused page.
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $actions = parent::getHeaderActions();

        array_splice($actions, 1, 0, [$this->editDetailsAction()]);

        return $actions;
    }

    /**
     * The metadata of the incident corrected in a dialog on the hub (R-21-11-6; D-02, D-03, planning decision PD-4). It
     * writes no version and leaves the description alone; an archived incident has no such action. The time is entered
     * as the wall-clock time of the chosen zone, as on the create screen.
     */
    private function editDetailsAction(): Action
    {
        return Action::make('editDetails')
            ->label(__('knowledge.incidents.actions.edit_details'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->modalHeading(__('knowledge.incidents.actions.details_heading'))
            ->modalSubmitActionLabel(__('knowledge.incidents.actions.details_submit'))
            ->modalWidth(Width::TwoExtraLarge)
            ->hidden(function (): bool {
                $record = $this->getRecord();

                return $record instanceof KnowledgeArticle && $record->trashed();
            })
            ->fillForm(function (): array {
                $record = $this->getRecord();
                assert($record instanceof KnowledgeArticle);

                // The time is the instant in the application zone (UTC); the picker shows it in the incident's zone.
                return [
                    'occurred_timezone' => $record->occurred_timezone,
                    'occurred_at' => $record->occurred_at,
                    'severity' => $record->severity?->value,
                    'incident_status' => $record->incident_status?->value,
                    'affected_system' => $record->affected_system,
                ];
            })
            ->schema(IncidentResource::metadataFields())
            ->action(function (array $data, Action $action): void {
                // The Livewire endpoint is public: the Admin check is repeated in the body.
                abort_unless(IncidentResource::canAccess(), 403);

                $actor = auth()->user();
                assert($actor instanceof User);

                $record = $this->getRecord();
                assert($record instanceof KnowledgeArticle);

                try {
                    $changed = app(UpdateIncidentDetails::class)->handle($actor, $record, IncidentDetails::from(
                        $data['occurred_at'] ?? null,
                        $data['occurred_timezone'] ?? null,
                        $data['severity'] ?? null,
                        $data['incident_status'] ?? null,
                        $data['affected_system'] ?? null,
                    ));
                } catch (ValidationException $invalid) {
                    $messages = [];

                    foreach ($invalid->errors() as $field => $errors) {
                        $messages['mountedActions.0.data.'.$field] = $errors;
                    }

                    throw ValidationException::withMessages($messages);
                } catch (ModelNotFoundException) {
                    Notification::make()->danger()->title(trans()->string('knowledge.incidents.errors.archived'))->send();

                    $action->halt();

                    return;
                } catch (ArticleWriteFailed $failed) {
                    report($failed);

                    Notification::make()->danger()->title(trans()->string('knowledge.incident_entries.notifications.failed'))->send();

                    $action->halt();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title(trans()->string($changed ? 'knowledge.incidents.notifications.details_saved' : 'knowledge.incidents.notifications.details_unchanged'))
                    ->send();
            });
    }

    /**
     * A section manager marked the incident sensitive by an acknowledged finding: the metadata block shows it.
     */
    #[On('incident-hub-changed')]
    public function refreshIncident(): void
    {
        $this->getRecord()->refresh();
    }

    /**
     * One section of the hub holding its manager as its own Livewire component, built as the vendor tab builder builds
     * the component of a relation manager tab.
     *
     * @param  class-string<RelationManager>  $manager
     */
    private function sectionComponent(string $key, string $manager): Section
    {
        return Section::make(__('knowledge.incidents.sections.'.$key))
            ->columnSpanFull()
            ->schema(fn (): array => [
                Livewire::make($manager, [...$this->getRelationManagerLivewireData(), ...$manager::getDefaultProperties()])
                    ->key($manager),
            ]);
    }
}
