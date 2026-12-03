<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Exceptions\KnowledgeSearchFailed;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\FolderTree;
use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchFilters;
use App\Domain\Knowledge\Queries\SearchHit;
use App\Domain\Knowledge\Queries\SearchQuery;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\AccessRule;
use App\Domain\Shared\Auth\Audience;
use App\Domain\Shared\Database\CzechCollation;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use App\Filament\Concerns\EnforcesPageAccessRule;
use App\Filament\Concerns\InKnowledgeGroup;
use App\Filament\Resources\IncidentPageResource;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\RetrospectiveResource;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Throwable;

/**
 * The knowledge search "Hledání" (SRCH-01 to SRCH-04; D-11 to D-17): the last item of the Knowledge menu group,
 * a page of its own that is not part of the panel header search.
 *
 * Admin only: a Partner is refused at boot, before anything is read, and on every Livewire update, and the page is
 * declared in the Partner matrix. The search runs on submit only; the applied text lives in the URL as `q` and the page
 * number as `page`, so a reload or a second tab shows the same results. `q` is untyped on purpose, like the filters of
 * the time report: a forged array reaches the parser, which treats it as the empty query, instead of a type error. The
 * text box edits a draft in `$data` and the five filters (D-14) a draft in `$filterData`; the submit drops every forged
 * filter value, validates the rest, parses the text and only then moves both to the URL properties. Every request
 * validates the URL properties again through SearchFilters (D-17).
 *
 * Without a query the page lists knowledge instead of hits (D-15): the help and the recently changed knowledge, or, with
 * filters, the matching knowledge by change date.
 *
 * The results are recomputed on every render and never kept in a public property: everything public travels to the
 * browser and can be tampered with.
 *
 * @property-read Schema $form
 * @property-read Schema $filtersForm
 */
#[AccessRule(Audience::AdminOnly, reason: 'Knowledge search reads internal articles, incidents, sub-pages and retrospectives, which are closed to Partners.')]
final class KnowledgeSearchPage extends Page
{
    use EnforcesPageAccessRule;
    use InKnowledgeGroup;
    use WithPagination;

    protected static ?string $slug = 'knowledge-search';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.knowledge-search';

    /**
     * The applied query text: what the results are for.
     */
    #[Url]
    public mixed $q = '';

    /**
     * The applied filters of D-14: kinds (ArticleKind values), knowledge tag ids, a folder, a client and a project.
     * Untyped like `q`: a forged value of the URL or of the Livewire payload reaches SearchFilters, which drops what is
     * not valid, instead of a type error (D-17).
     */
    #[Url]
    public mixed $kind = [];

    #[Url]
    public mixed $tag = [];

    #[Url]
    public mixed $folder = null;

    #[Url]
    public mixed $client = null;

    #[Url]
    public mixed $project = null;

    /**
     * The draft of the query box.
     *
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * The draft of the filters: kind, tag, folder, client and project, as the Selects hold them.
     *
     * @var array<string, mixed>|null
     */
    public ?array $filterData = [];

    public static function getNavigationLabel(): string
    {
        return __('knowledge.search.navigation');
    }

    public static function getNavigationIcon(): Heroicon
    {
        return Heroicon::OutlinedMagnifyingGlass;
    }

    public function getTitle(): string
    {
        return __('knowledge.search.title');
    }

    /**
     * Where a result opens: the view screen of its own resource (D-12). A sub-page opens its own view screen, not the
     * one of its hub.
     */
    public static function resultUrl(KnowledgeArticle $article): string
    {
        $parameters = ['record' => $article];

        return match ($article->kind) {
            ArticleKind::General => KnowledgeArticleResource::getUrl('view', $parameters),
            ArticleKind::Incident => IncidentResource::getUrl('view', $parameters),
            ArticleKind::IncidentPage => IncidentPageResource::getUrl('view', $parameters),
            ArticleKind::Retrospective => RetrospectiveResource::getUrl('view', $parameters),
        };
    }

    /**
     * The URL values are validated again here, so a forged value is cleaned before the forms show it. The text is
     * parsed with the kinds of the filter, because a bare number names an incident only under the incident kind (D-03).
     */
    public function mount(): void
    {
        // Livewire reads `?q=42` of an untyped URL property as the integer 42, which the parser would take for no text.
        if (is_int($this->q)) {
            $this->q = (string) $this->q;
        }

        $filters = $this->filters();
        $this->writeFilters($filters);

        $text = SearchQuery::parse($this->q, $filters->kinds)->text;

        $this->q = $text;
        $this->form->fill(['q' => $text]);
        $this->filtersForm->fill($filters->toUrl());
    }

    /**
     * The filters of this request, validated again from the client-controlled properties (D-17).
     */
    private function filters(): SearchFilters
    {
        return SearchFilters::fromInput([
            'kind' => $this->kind,
            'tag' => $this->tag,
            'folder' => $this->folder,
            'client' => $this->client,
            'project' => $this->project,
        ]);
    }

    /**
     * Writes the filters to the URL properties.
     */
    private function writeFilters(SearchFilters $filters): void
    {
        $url = $filters->toUrl();

        $this->kind = $url['kind'];
        $this->tag = $url['tag'];
        $this->folder = $url['folder'];
        $this->client = $url['client'];
        $this->project = $url['project'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                TextInput::make('q')
                    ->label(__('knowledge.search.query_label'))
                    ->placeholder(__('knowledge.search.query_placeholder'))
                    ->type('search')
                    ->prefixIcon(Heroicon::OutlinedMagnifyingGlass)
                    ->maxLength(SearchQuery::MAX_LENGTH)
                    ->validationMessages(['max' => __('knowledge.search.errors.too_long')]),
            ]);
    }

    /**
     * The five filters of D-14 in a grid of 1, 2, 3 and 5 columns. They take effect only on submit.
     */
    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('filterData')
            ->components([
                Grid::make(['default' => 1, 'md' => 2, 'lg' => 3, '2xl' => 5])
                    ->schema([
                        Select::make('kind')
                            ->label(__('knowledge.search.filters.kind'))
                            ->placeholder(__('knowledge.search.placeholders.kind'))
                            ->multiple()
                            ->native(false)
                            ->options(ArticleKind::class),
                        Select::make('tag')
                            ->label(__('knowledge.search.filters.tags'))
                            ->placeholder(__('knowledge.search.placeholders.tags'))
                            ->multiple()
                            ->searchable()
                            ->native(false)
                            ->options(fn (): array => self::tagOptions()),
                        Select::make('folder')
                            ->label(__('knowledge.search.filters.folder'))
                            ->placeholder(__('knowledge.search.placeholders.folder'))
                            ->helperText(__('knowledge.search.folder_helper'))
                            ->searchable()
                            ->native(false)
                            ->options(fn (): array => self::folderOptions()),
                        // The one live field: choosing a client narrows the projects. It never searches (D-13, D-14).
                        Select::make('client')
                            ->label(__('knowledge.search.filters.client'))
                            ->placeholder(__('knowledge.search.placeholders.client'))
                            ->searchable()
                            ->native(false)
                            ->options(fn (): array => self::clientOptions())
                            ->live()
                            ->afterStateUpdated(static function (Get $get, Set $set): void {
                                $client = self::idOf($get('client'));
                                $project = self::idOf($get('project'));

                                if ($client !== null && $project !== null && ! self::projectBelongsTo($client, $project)) {
                                    $set('project', null);
                                }
                            }),
                        Select::make('project')
                            ->label(__('knowledge.search.filters.project'))
                            ->placeholder(__('knowledge.search.placeholders.project'))
                            ->searchable()
                            ->native(false)
                            ->options(static fn (Get $get): array => self::projectOptions(self::idOf($get('client')))),
                    ]),
            ]);
    }

    /**
     * The names of the knowledge tags by id, in alphabetical order (the tag type of the knowledge, never a client tag).
     *
     * @return array<string, string>
     */
    private static function tagOptions(): array
    {
        $options = [];

        foreach (Tag::getWithType(TagType::Knowledge->value)->pluck('name', 'id') as $id => $name) {
            $options[(string) $id] = (string) $name;
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    /**
     * Every folder, the full path indented by its level, so the tree shows in the list (D-14).
     *
     * @return array<string, string>
     */
    private static function folderOptions(): array
    {
        $options = [];

        foreach (FolderTree::load()->nodes() as $node) {
            $options[$node['id']] = str_repeat("\u{00A0}\u{00A0}", $node['depth'] - 1).implode(' / ', $node['path']);
        }

        return $options;
    }

    /**
     * Every client, archived ones included (knowledge of past work stays findable), in Czech order, the archived ones
     * marked.
     *
     * @return array<string, string>
     */
    private static function clientOptions(): array
    {
        $query = Client::query()->withTrashed();
        CzechCollation::orderBy($query, 'name');

        $options = [];

        foreach ($query->orderBy('id')->get(['id', 'name', 'deleted_at']) as $client) {
            $options[(string) $client->id] = $client->trashed() ? $client->name.' '.__('kokpit.report.filters.archived') : $client->name;
        }

        return $options;
    }

    /**
     * The projects of the chosen client, or all of them when there is none, archived ones included, in Czech order, the
     * archived ones marked.
     *
     * @return array<string, string>
     */
    private static function projectOptions(?string $clientId): array
    {
        $query = Project::query()->withTrashed();

        if ($clientId !== null) {
            $query->where('client_id', $clientId);
        }

        CzechCollation::orderBy($query, 'name');

        $options = [];

        foreach ($query->orderBy('id')->get(['id', 'name', 'deleted_at']) as $project) {
            $options[(string) $project->id] = $project->trashed() ? $project->name.' '.__('kokpit.report.filters.archived') : $project->name;
        }

        return $options;
    }

    /**
     * The value when it is a UUID string, else null.
     */
    private static function idOf(mixed $value): ?string
    {
        return is_string($value) && Str::isUuid($value) ? strtolower($value) : null;
    }

    /**
     * Whether the project (archived ones included) belongs to the client.
     */
    private static function projectBelongsTo(string $clientId, string $projectId): bool
    {
        return Project::query()->withTrashed()->where('client_id', $clientId)->whereKey($projectId)->exists();
    }

    /**
     * Applies the draft: drops every forged filter value, validates the rest, moves the parsed text and the filters to
     * the URL state and goes back to the first page. Nothing else searches (D-13).
     */
    public function search(): void
    {
        // A forged value of the Livewire payload is dropped before the Selects validate it, so it never produces a
        // message that tells a valid id from an invalid one (D-17).
        $this->filterData = SearchFilters::fromInput($this->filterData ?? [])->toUrl();

        $state = $this->form->getState();
        // The draft was sanitised above, so it is read directly: the Select state of the form drops a multiple
        // Select on its first read after the draft was replaced.
        $filters = SearchFilters::fromInput($this->filterData);

        $this->writeFilters($filters);
        $this->q = SearchQuery::parse($state['q'] ?? '', $filters->kinds)->text;
        $this->data['q'] = $this->q;

        $this->resetPage();
    }

    /**
     * Clears the query and every filter, and goes back to the first page: the one way to start over (UI-SPEC empty
     * states).
     */
    public function resetSearch(): void
    {
        $this->q = '';
        $this->writeFilters(SearchFilters::none());

        $this->form->fill(['q' => '']);
        $this->filtersForm->fill(SearchFilters::none()->toUrl());

        $this->resetPage();
    }

    /**
     * The state of the page and its list (D-15): `initial` (no query, no filter: the help and the recently changed
     * knowledge), `filtered` (no query, filters: the knowledge by change date), `results` (a query) or `unusable` (the
     * query holds only punctuation: the notice and no list).
     *
     * The list is read inside a transaction of its own, so a statement that fails rolls back to its savepoint and the
     * rest of the request still works. A failure is reported as KnowledgeSearchFailed, which carries the class and the
     * SQLSTATE only, never the typed text, and is answered with a danger notification and an empty list area (PD-22-10).
     * The results and the paginator never live in a public property.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $filters = $this->filters();
        $query = SearchQuery::parse($this->q, $filters->kinds);
        $page = $this->getPage();
        $page = is_numeric($page) ? (int) $page : 1;

        $state = match (true) {
            ! $query->isEmpty() => 'results',
            $query->isUnusable() => 'unusable',
            $filters->isEmpty() => 'initial',
            default => 'filtered',
        };

        $results = null;
        $failed = false;

        if ($state !== 'unusable') {
            try {
                $results = DB::transaction(static fn (): LengthAwarePaginator => $state === 'results'
                    ? KnowledgeSearch::forViewer()->search($query, $filters, $page)
                    : KnowledgeSearch::forViewer()->recent($filters, $page));
            } catch (Throwable $failure) {
                report(KnowledgeSearchFailed::from($failure));

                Notification::make()
                    ->danger()
                    ->title(__('knowledge.search.error'))
                    ->send();

                $failed = true;
            }
        }

        return [
            'query' => $query,
            'filters' => $filters,
            'state' => $state,
            'notice' => $this->notice($query),
            'results' => $results,
            'rows' => $results === null ? [] : $this->rows($results),
            'failed' => $failed,
            'libraryEmpty' => $state === 'initial' && $results !== null && $results->total() === 0,
            'hasCriteria' => $query->hadInput || ! $filters->isEmpty(),
        ];
    }

    /**
     * The view model of the result rows (D-09, D-12): everything a row shows besides the snippet, resolved for the
     * whole page at once, so a page costs one folder read, one client query and one project query however many rows it
     * has. The names come from the Admin-only models here and not from the search class, whose scope on the articles is
     * never widened; an archived client or project keeps its name (as in the time report).
     *
     * `location` is `folder` (a general article or a retrospective: the folder path, or none), `incident` (a hub: its
     * number and status) or `page` (a sub-page: the number of its hub, then its page type). A sub-page shows the client
     * and the project of its hub.
     *
     * @param  LengthAwarePaginator<int, SearchHit>  $results
     * @return list<array<string, mixed>>
     */
    private function rows(LengthAwarePaginator $results): array
    {
        $hits = array_values($results->items());

        $clientIds = [];
        $projectIds = [];
        $needsFolders = false;

        foreach ($hits as $hit) {
            $source = $hit->article->kind === ArticleKind::IncidentPage ? $hit->article->parent : $hit->article;

            if ($source?->client_id !== null) {
                $clientIds[] = (string) $source->client_id;
            }

            if ($source?->project_id !== null) {
                $projectIds[] = (string) $source->project_id;
            }

            if ($hit->article->folder_id !== null && in_array($hit->article->kind, [ArticleKind::General, ArticleKind::Retrospective], true)) {
                $needsFolders = true;
            }
        }

        $clients = $clientIds === [] ? [] : Client::query()->withTrashed()->whereKey(array_values(array_unique($clientIds)))->pluck('name', 'id')->all();
        $projects = $projectIds === [] ? [] : Project::query()->withTrashed()->whereKey(array_values(array_unique($projectIds)))->pluck('name', 'id')->all();
        $folders = $needsFolders ? FolderTree::load() : null;

        $rows = [];

        foreach ($hits as $hit) {
            $article = $hit->article;
            $isPage = $article->kind === ArticleKind::IncidentPage;
            $source = $isPage ? $article->parent : $article;

            $rows[] = [
                'hit' => $hit,
                'url' => self::resultUrl($article),
                'kindLabel' => $article->kind->getLabel(),
                'kindColor' => match ($article->kind) {
                    ArticleKind::General => 'gray',
                    ArticleKind::Retrospective => 'info',
                    ArticleKind::Incident, ArticleKind::IncidentPage => 'warning',
                },
                'location' => match ($article->kind) {
                    ArticleKind::Incident => 'incident',
                    ArticleKind::IncidentPage => 'page',
                    ArticleKind::General, ArticleKind::Retrospective => 'folder',
                },
                'folderPath' => $article->folder_id === null ? null : ($folders?->node((string) $article->folder_id)['path'] ?? null),
                'incident' => $article->kind === ArticleKind::Incident ? [
                    'reference' => (string) $article->incidentReference(),
                    'statusLabel' => $article->incident_status?->getLabel(),
                    'statusColor' => $article->incident_status?->getColor() ?? 'gray',
                ] : null,
                'breadcrumb' => $isPage ? [
                    'reference' => (string) $article->parent?->incidentReference(),
                    'pageType' => $article->page_type?->getLabel(),
                ] : null,
                'clientName' => $source?->client_id === null ? null : ($clients[(string) $source->client_id] ?? null),
                'projectName' => $source?->project_id === null ? null : ($projects[(string) $source->project_id] ?? null),
                'sectionLabel' => $hit->matchedSection === null ? null : __('knowledge.incidents.sections.'.$hit->matchedSection),
            ];
        }

        return $rows;
    }

    /**
     * The notice under the search card: `short` when every word is under 3 characters (only word prefixes are
     * searched, the results still list, D-07), `no_words` when only punctuation was typed (no result list), else none.
     */
    private function notice(SearchQuery $query): ?string
    {
        return match (true) {
            $query->isShort() => 'short',
            $query->isUnusable() => 'no_words',
            default => null,
        };
    }
}
