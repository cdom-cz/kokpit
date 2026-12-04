<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Pages;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\AddIncidentPage;
use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Actions\UpdateIncidentDetails;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\IncidentResource\Concerns\EntryGuardCallouts;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentActionsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentCausesRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentFollowUpsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentTimelineRelationManager;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

/**
 * The hub of one incident, the post-mortem screen (INC-02, INC-03; D-06, D-08 to D-10): the metadata block on top, then
 * one section for each of the causes, the timeline, the actions taken and the follow-ups, each embedding its own table
 * component with an inline add, edit and delete, then the Markdown description, then the sub-pages grouped by type with
 * the add dialog, and below it the history and the images as tabs. The sections are never tabs. The edit, archive and restore buttons and the Partner refusal are those of the reused article
 * page; the heading leads with the number.
 */
final class ViewIncident extends ViewKnowledgeArticle
{
    use EntryGuardCallouts;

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
                $this->pagesSection(),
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
     * as the wall-clock time of the chosen zone, as on the create screen. The affected system is guarded like the text
     * of an incident row (21 WR-02): a refusal keeps the dialog open with the callouts, and only the toggle for exactly
     * the refused text passes an Ambiguous finding.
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
                $this->clearEntryGuard();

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
            ->schema([...IncidentResource::metadataFields(), ...$this->entryGuardComponents()])
            ->action(function (array $data, Action $action): void {
                // The Livewire endpoint is public: the Admin check is repeated in the body.
                abort_unless(IncidentResource::canAccess(), 403);

                $actor = auth()->user();
                assert($actor instanceof User);

                $record = $this->getRecord();
                assert($record instanceof KnowledgeArticle);

                try {
                    $details = IncidentDetails::from(
                        $data['occurred_at'] ?? null,
                        $data['occurred_timezone'] ?? null,
                        $data['severity'] ?? null,
                        $data['incident_status'] ?? null,
                        $data['affected_system'] ?? null,
                    );

                    $changed = $this->runEntryGuarded(
                        static fn (bool $acknowledge): bool => app(UpdateIncidentDetails::class)->handle($actor, $record, $details, acknowledge: $acknowledge),
                        ['affected_system' => is_string($data['affected_system'] ?? null) ? $data['affected_system'] : null],
                        $action,
                        (bool) ($data['acknowledge_secret'] ?? false),
                    );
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

                // Refused by the guard: the dialog stays open with the callouts.
                if ($changed === null) {
                    return;
                }

                Notification::make()
                    ->success()
                    ->title(trans()->string($changed ? 'knowledge.incidents.notifications.details_saved' : 'knowledge.incidents.notifications.details_unchanged'))
                    ->send();
            });
    }

    /**
     * The sub-pages of the incident (R-21-14-4, D-10): a section after the description with the add dialog in its header
     * and the pages grouped by type below it. The section stays on an archived hub, which shows its pages read-only; only
     * the add action is hidden there (PD-4).
     */
    private function pagesSection(): Section
    {
        return Section::make(__('knowledge.incidents.sections.pages'))
            ->key('pages')
            ->columnSpanFull()
            ->headerActions([$this->addPageAction()])
            ->schema([
                View::make('filament.knowledge.incident-pages')
                    ->viewData(fn (KnowledgeArticle $record): array => ['groups' => $this->pageGroups($record)]),
            ]);
    }

    /**
     * The sub-pages of the hub, archived ones included, in the fixed order of the page types (D-10), then by creation
     * time within a type and then by id, grouped under the label of their type. The order is computed here from the
     * enum, never from a request value, and every type without a page is left out.
     *
     * @return list<array{type: string, label: string, pages: list<array{title: string, url: string, archived: bool}>}>
     */
    private function pageGroups(KnowledgeArticle $hub): array
    {
        $pages = $hub->pages()->withTrashed()->get(['id', 'kind', 'title', 'page_type', 'created_at', 'deleted_at'])->all();

        usort($pages, static fn (KnowledgeArticle $first, KnowledgeArticle $second): int => [
            $first->page_type?->sortOrder() ?? PHP_INT_MAX,
            $first->created_at?->format('Y-m-d H:i:s.u') ?? '',
            (string) $first->getKey(),
        ] <=> [
            $second->page_type?->sortOrder() ?? PHP_INT_MAX,
            $second->created_at?->format('Y-m-d H:i:s.u') ?? '',
            (string) $second->getKey(),
        ]);

        $groups = [];

        foreach ($pages as $page) {
            if ($page->page_type === null) {
                continue;
            }

            $key = $page->page_type->value;

            $groups[$key] ??= ['type' => $key, 'label' => $page->page_type->getLabel(), 'pages' => []];
            $groups[$key]['pages'][] = [
                'title' => $page->title,
                'url' => IncidentPageResource::getUrl('view', ['record' => $page]),
                'archived' => $page->trashed(),
            ];
        }

        return array_values($groups);
    }

    /**
     * "Přidat podstránku" in the header of the section (R-21-14-5; D-08, D-09): the type and the title in a dialog, the
     * title filled from the type until the Admin types one. It creates an empty sub-page through {@see AddIncidentPage}
     * and opens its edit screen. An archived hub offers no new page (PD-4). The Livewire endpoint is public: the Admin
     * check is repeated in the body, and the Action authorises again.
     */
    private function addPageAction(): Action
    {
        return Action::make('addPage')
            ->label(__('knowledge.incident_pages.actions.create'))
            ->icon(Heroicon::OutlinedPlus)
            ->color('gray')
            ->modalHeading(__('knowledge.incident_pages.actions.create_heading'))
            ->modalSubmitActionLabel(__('knowledge.incident_pages.actions.create_submit'))
            ->modalWidth(Width::Large)
            ->hidden(function (): bool {
                $record = $this->getRecord();

                return $record instanceof KnowledgeArticle && $record->trashed();
            })
            ->fillForm([
                'type' => IncidentPageType::Overview->value,
                'title' => IncidentPageType::Overview->getLabel(),
            ])
            ->schema([
                Select::make('type')
                    ->label(__('knowledge.incident_pages.fields.type'))
                    ->options(IncidentPageType::class)
                    ->native(false)
                    ->required()
                    ->live()
                    // The title follows the type while it is empty or still the label of the type chosen before; a title
                    // the Admin typed stays (D-09).
                    ->afterStateUpdated(static function (mixed $old, mixed $state, Get $get, Set $set): void {
                        $next = $state instanceof IncidentPageType ? $state : (is_string($state) ? IncidentPageType::tryFrom($state) : null);

                        if ($next === null) {
                            return;
                        }

                        $previous = $old instanceof IncidentPageType ? $old : (is_string($old) ? IncidentPageType::tryFrom($old) : null);
                        $title = $get('title');

                        if (! is_string($title) || trim($title) === '' || ($previous !== null && $title === $previous->getLabel())) {
                            $set('title', $next->getLabel());
                        }
                    }),
                TextInput::make('title')
                    ->label(__('knowledge.incident_pages.fields.title'))
                    ->required()
                    ->maxLength(KnowledgeArticle::MAX_TITLE_LENGTH)
                    ->validationMessages(['required' => __('knowledge.errors.title_required')]),
            ])
            ->action(function (array $data, Action $action): void {
                abort_unless(IncidentResource::canAccess(), 403);

                $actor = auth()->user();
                assert($actor instanceof User);

                $record = $this->getRecord();
                assert($record instanceof KnowledgeArticle);

                try {
                    $page = app(AddIncidentPage::class)->handle($actor, $record, $data['type'] ?? null, $data['title'] ?? null);
                } catch (ValidationException $invalid) {
                    $messages = [];

                    foreach ($invalid->errors() as $field => $errors) {
                        $messages['mountedActions.0.data.'.$field] = $errors;
                    }

                    throw ValidationException::withMessages($messages);
                } catch (ArticleWriteFailed $failed) {
                    report($failed);

                    Notification::make()->danger()->title(trans()->string('knowledge.incident_entries.notifications.failed'))->send();

                    $action->halt();

                    return;
                }

                $action->redirect(IncidentPageResource::getUrl('edit', ['record' => $page]));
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
