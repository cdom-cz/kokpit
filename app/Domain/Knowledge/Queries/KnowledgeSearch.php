<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Queries;

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\SearchSnippet;
use App\Domain\Shared\Database\AccentInsensitiveSearch;
use App\Domain\Shared\Tags\TagType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The full-text search over knowledge (SRCH-02, SRCH-04; D-02, D-04, D-05, D-08, D-11, D-17).
 *
 * It only adds predicates to a scoped Eloquent builder. It never builds its own base, never removes a global scope,
 * never widens the soft-delete scope and never queries the table by name, so the visibility of the model (the Partner
 * denial, the archive) stays exactly what every other knowledge screen sees (D-17). Archived knowledge is therefore
 * never found (D-02), and nothing in the query hides a sub-page or a retrospective (D-04); the only extra rule is that
 * a sub-page of an archived hub is not found either (PD-22-2), checked through the scoped `parent` relation.
 *
 * The words are ANDed. Each word matches in one of two ways, united inside its own group (D-06): as a word prefix in the
 * weighted `search_vector`, and, from 3 characters on, as a substring of any of the searched text columns through
 * `AccentInsensitiveSearch` (the trigram indexes of the knowledge search migration). The substring leg is what finds a
 * fragment of a path, a config include or a flag, which the full-text parser keeps as one token; it always runs, with no
 * similarity threshold (PD-22-5). A word under 3 characters has only the prefix leg (D-07).
 *
 * An incident number the typed text names (`INC-0042`, or a bare number under the incident kind filter) is one more way
 * to match, and its incident is listed above every text hit (D-03, D-08). Every value is bound and every identifier is a
 * constant.
 *
 * The snippet of each hit of the page comes from SearchHeadlines, computed for the ids of the page only on this same
 * scoped builder (D-10, D-17).
 */
final class KnowledgeSearch
{
    public const int PER_PAGE = 20;

    public const string CONFIG = 'public.kokpit_cs';

    /**
     * The text columns of the substring leg: the title, the body and the four row sections of an incident hub. Equals
     * SEARCH_COLUMNS of the migration 2026_11_29_000200, so every LIKE expression has its trigram index.
     *
     * @var list<string>
     */
    public const array TEXT_COLUMNS = ['title', 'body_md', 'search_causes', 'search_timeline', 'search_actions', 'search_follow_ups'];

    /**
     * The columns a result row needs. Never the body, the search vector or a row-section text.
     *
     * @var list<string>
     */
    public const array DISPLAY_COLUMNS = [
        'id',
        'kind',
        'parent_id',
        'title',
        'folder_id',
        'client_id',
        'project_id',
        'incident_number',
        'incident_status',
        'page_type',
        'edited_at',
    ];

    /**
     * The highest page a request may ask for, so a forged page number never becomes an overflowing offset.
     */
    private const int MAX_PAGE = 100000;

    /**
     * How many characters of the body the lists of an empty query read for their opening words (PD-22-7).
     */
    private const int OPENING_LENGTH = 400;

    /**
     * @param  Builder<KnowledgeArticle>  $scoped
     */
    private function __construct(private readonly Builder $scoped) {}

    /**
     * The search over what the signed-in viewer may read: the scoped model builder.
     */
    public static function forViewer(): self
    {
        return new self(KnowledgeArticle::query());
    }

    /**
     * The search over a builder the caller already scoped. It only adds predicates to it (D-17).
     *
     * @param  Builder<KnowledgeArticle>  $scoped
     */
    public static function within(Builder $scoped): self
    {
        return new self($scoped);
    }

    /**
     * One page of hits, 20 to a page, narrowed by the filters; an empty query gives an empty paginator without a query.
     *
     * @return LengthAwarePaginator<int, SearchHit>
     */
    public function search(SearchQuery $query, SearchFilters $filters, int $page = 1): LengthAwarePaginator
    {
        if ($query->isEmpty()) {
            return new LengthAwarePaginator([], 0, self::PER_PAGE, 1, ['pageName' => 'page']);
        }

        $page = max(1, min($page, self::MAX_PAGE));

        $builder = clone $this->scoped;
        $builder->select(self::displayColumns());

        // The words AND each other; the incident number, when the text names one, is an alternative to all of them.
        $builder->where(static function (Builder $match) use ($query): void {
            $match->where(static function (Builder $words) use ($query): void {
                foreach ($query->words as $word) {
                    $words->where(static function (Builder $group) use ($query, $word): void {
                        self::addWord($group, $query, $word);
                    });
                }
            });

            if ($query->incidentNumber !== null) {
                $match->orWhere(static function (Builder $number) use ($query): void {
                    $number->where('knowledge_articles.kind', ArticleKind::Incident->value)
                        ->where('knowledge_articles.incident_number', $query->incidentNumber);
                });
            }
        });

        $this->applyFilters($builder, $filters);

        // A sub-page of an archived hub is not found: the scoped parent relation drops an archived hub (PD-22-2).
        $this->restrictSubPages($builder, true);

        $this->orderHits($builder, $query);
        $builder->with('parent:id,kind,title,incident_number,client_id,project_id');

        /** @var LengthAwarePaginator<int, KnowledgeArticle> $articles */
        $articles = $builder->paginate(self::PER_PAGE, ['*'], 'page', $page);

        // The snippets are computed for the ids of this page only, on the same scoped builder (D-10, D-17).
        $snippets = SearchHeadlines::for(
            $this->scoped,
            array_values(array_map(static fn (KnowledgeArticle $article): string => (string) $article->getKey(), $articles->items())),
            $query,
        );

        return $articles->through(static function (KnowledgeArticle $article) use ($snippets): SearchHit {
            $snippet = $snippets[(string) $article->getKey()] ?? null;

            return $snippet === null
                ? new SearchHit($article)
                : new SearchHit($article, $snippet['snippet'], $snippet['section'], $snippet['cutStart'], $snippet['cutEnd']);
        });
    }

    /**
     * One page of the knowledge by change date, newest first, 20 to a page, narrowed by the filters (D-15): the list of
     * an empty query. A sub-page is listed only when `$filters` asks for the sub-page kind (PD-22-1): the lists are an
     * overview of articles, hubs and retrospectives, and a sub-page is reached through its hub. Each hit carries the
     * opening words of the body as its snippet, escaped and without a highlight (PD-22-7); no `ts_headline` runs.
     *
     * @return LengthAwarePaginator<int, SearchHit>
     */
    public function recent(SearchFilters $filters, int $page = 1): LengthAwarePaginator
    {
        $page = max(1, min($page, self::MAX_PAGE));

        $builder = clone $this->scoped;
        $builder->select(self::displayColumns())
            ->selectRaw('left(knowledge_articles.body_md, '.self::OPENING_LENGTH.') as body_opening');

        $this->applyFilters($builder, $filters);
        $this->restrictSubPages($builder, $filters->listsSubPages());

        $builder->orderByDesc('knowledge_articles.edited_at')->orderByDesc('knowledge_articles.id');
        $builder->with('parent:id,kind,title,incident_number,client_id,project_id');

        /** @var LengthAwarePaginator<int, KnowledgeArticle> $articles */
        $articles = $builder->paginate(self::PER_PAGE, ['*'], 'page', $page);

        return $articles->through(static function (KnowledgeArticle $article): SearchHit {
            $opening = SearchSnippet::leading((string) $article->getAttribute('body_opening'));

            return new SearchHit($article, $opening['snippet'], null, false, $opening['cutEnd']);
        });
    }

    /**
     * The display columns, qualified by the table.
     *
     * @return list<string>
     */
    private static function displayColumns(): array
    {
        return array_map(
            static fn (string $column): string => 'knowledge_articles.'.$column,
            self::DISPLAY_COLUMNS,
        );
    }

    /**
     * What a list may hold of the sub-pages of incidents. A sub-page of an archived hub is never listed: the scoped
     * parent relation drops an archived hub (PD-22-2). When sub-pages are not wanted none is listed at all (PD-22-1).
     *
     * @param  Builder<KnowledgeArticle>  $builder
     */
    private function restrictSubPages(Builder $builder, bool $subPagesWanted): void
    {
        $builder->where(static function (Builder $scope) use ($subPagesWanted): void {
            $scope->where('knowledge_articles.kind', '<>', ArticleKind::IncidentPage->value);

            if ($subPagesWanted) {
                $scope->orWhere(static fn (Builder $pages): Builder => $pages->whereHas('parent'));
            }
        });
    }

    /**
     * The filters of the page, ANDed with each other and with the query (D-14). Every relation goes through the scoped
     * `parent` and `tags` relations of the model, so the visibility of the model stays what it is (D-17).
     *
     * A sub-page has no tag, client or project of its own (the database keeps those columns null), so the tag, client
     * and project filters match it through its incident hub (PD-22-8). A folder holds general articles only, so the
     * folder filter never returns an incident, a sub-page or a retrospective. The folder ids come from the folder tree
     * through SearchFilters, never from the URL. Inside a `parent` callback the hub is a self-relation with its own table
     * alias, so its columns are qualified through the callback's builder, never by the table name.
     *
     * @param  Builder<KnowledgeArticle>  $builder
     */
    private function applyFilters(Builder $builder, SearchFilters $filters): void
    {
        if ($filters->kinds !== []) {
            $builder->whereIn(
                'knowledge_articles.kind',
                array_map(static fn (ArticleKind $kind): string => $kind->value, $filters->kinds),
            );
        }

        // Every selected tag is required: one group per tag, "the knowledge has it, or it is a sub-page whose hub has it".
        foreach ($filters->tagIds as $tagId) {
            $hasTag = static fn (Builder $tags): Builder => $tags
                ->where('tags.id', $tagId)
                ->where('tags.type', TagType::Knowledge->value);

            $builder->where(static function (Builder $group) use ($hasTag): void {
                $group->whereHas('tags', $hasTag)
                    ->orWhere(static function (Builder $page) use ($hasTag): void {
                        $page->where('knowledge_articles.kind', ArticleKind::IncidentPage->value)
                            ->whereHas('parent', static fn (Builder $hub): Builder => $hub->whereHas('tags', $hasTag));
                    });
            });
        }

        if ($filters->folderId !== null) {
            $builder->whereIn('knowledge_articles.folder_id', $filters->folderIds);
        }

        foreach (['client_id' => $filters->clientId, 'project_id' => $filters->projectId] as $column => $id) {
            if ($id === null) {
                continue;
            }

            $builder->where(static function (Builder $group) use ($column, $id): void {
                $group->where('knowledge_articles.'.$column, $id)
                    ->orWhere(static function (Builder $page) use ($column, $id): void {
                        $page->where('knowledge_articles.kind', ArticleKind::IncidentPage->value)
                            ->whereHas('parent', static fn (Builder $hub): Builder => $hub->where($hub->qualifyColumn($column), $id));
                    });
            });
        }
    }

    /**
     * The two legs of one word, united: the prefix full-text leg and, from 3 characters, the substring leg over every
     * text column (D-06, D-07, PD-22-5).
     *
     * @param  Builder<KnowledgeArticle>  $group
     */
    private static function addWord(Builder $group, SearchQuery $query, string $word): void
    {
        $fts = $query->wordFts($word);
        $hasLeg = false;

        if ($fts !== null) {
            $group->whereRaw("knowledge_articles.search_vector @@ to_tsquery('public.kokpit_cs', ?)", [$fts]);
            $hasLeg = true;
        }

        if ($query->usesTrigram($word)) {
            foreach (self::TEXT_COLUMNS as $column) {
                AccentInsensitiveSearch::where($group, 'knowledge_articles.'.$column, $word, 'or');
            }

            $hasLeg = true;
        }

        // A word without any leg cannot match anything; the parser never keeps one, so this is only a safe default.
        if (! $hasLeg) {
            $group->whereRaw('false');
        }
    }

    /**
     * The order of the hits, a lexicographic one because a single score is not enough (D-08): first the incident the
     * typed number names (D-03), then the title tier (a title that matches every word, by prefix or as a substring,
     * whatever the body holds), then `ts_rank_cd`, then the newest change, then the higher id so the pages stay stable.
     * `ts_rank_cd` alone would put a body that repeats the word 50 times above a title that holds it once.
     *
     * @param  Builder<KnowledgeArticle>  $builder
     */
    private function orderHits(Builder $builder, SearchQuery $query): void
    {
        if ($query->incidentNumber !== null) {
            $builder->orderByRaw(
                '(knowledge_articles.kind = ? and knowledge_articles.incident_number = ?) desc',
                [ArticleKind::Incident->value, $query->incidentNumber],
            );
        }

        $titleTests = [];
        $titleBindings = [];
        $titleColumn = $builder->getQuery()->getGrammar()->wrap('knowledge_articles.title');

        foreach ($query->words as $word) {
            $legs = [];

            $title = $query->wordTitleFts($word);

            if ($title !== null) {
                $legs[] = "knowledge_articles.search_vector @@ to_tsquery('public.kokpit_cs', ?)";
                $titleBindings[] = $title;
            }

            if ($query->usesTrigram($word)) {
                $legs[] = AccentInsensitiveSearch::FUNCTION.'('.$titleColumn.') like '.AccentInsensitiveSearch::FUNCTION."(?) escape '".AccentInsensitiveSearch::ESCAPE."'";
                $titleBindings[] = AccentInsensitiveSearch::pattern($word);
            }

            if ($legs !== []) {
                $titleTests[] = '('.implode(' OR ', $legs).')';
            }
        }

        if ($titleTests !== []) {
            // @phpstan-ignore argument.type (columns qualified by the model, the words are bound)
            $builder->orderByRaw('('.implode(' AND ', $titleTests).') DESC', $titleBindings);
        }

        $rank = $query->rankFts();

        if ($rank !== null) {
            $builder->orderByRaw("ts_rank_cd(knowledge_articles.search_vector, to_tsquery('public.kokpit_cs', ?)) DESC", [$rank]);
        }

        $builder->orderByDesc('knowledge_articles.edited_at')->orderByDesc('knowledge_articles.id');
    }
}
