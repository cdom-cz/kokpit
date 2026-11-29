<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Queries;

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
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
 * The words are ANDed; each word matches as a word prefix in the weighted `search_vector`. Every value is bound and
 * every identifier is a constant.
 */
final class KnowledgeSearch
{
    public const int PER_PAGE = 20;

    public const string CONFIG = 'public.kokpit_cs';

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
     * One page of hits, 20 to a page; an empty query gives an empty paginator without a query.
     *
     * @return LengthAwarePaginator<int, SearchHit>
     */
    public function search(SearchQuery $query, int $page = 1): LengthAwarePaginator
    {
        if ($query->isEmpty()) {
            return new LengthAwarePaginator([], 0, self::PER_PAGE, 1, ['pageName' => 'page']);
        }

        $page = max(1, min($page, self::MAX_PAGE));

        $builder = clone $this->scoped;
        $builder->select(array_map(
            static fn (string $column): string => 'knowledge_articles.'.$column,
            self::DISPLAY_COLUMNS,
        ));

        foreach ($query->words as $word) {
            $fts = $query->wordFts($word);

            $builder->where(static function (Builder $group) use ($fts): void {
                // A word without a token has no full-text leg; the substring leg of a later plan decides it.
                if ($fts === null) {
                    $group->whereRaw('false');

                    return;
                }

                $group->whereRaw("knowledge_articles.search_vector @@ to_tsquery('public.kokpit_cs', ?)", [$fts]);
            });
        }

        // A sub-page of an archived hub is not found: the scoped parent relation drops an archived hub (PD-22-2).
        $builder->where(static function (Builder $scope): void {
            $scope->where('knowledge_articles.kind', '<>', ArticleKind::IncidentPage->value)
                ->orWhere(static fn (Builder $pages): Builder => $pages->whereHas('parent'));
        });

        $this->orderHits($builder, $query);
        $builder->with('parent:id,kind,title,incident_number');

        /** @var LengthAwarePaginator<int, KnowledgeArticle> $articles */
        $articles = $builder->paginate(self::PER_PAGE, ['*'], 'page', $page);

        return $articles->through(static fn (KnowledgeArticle $article): SearchHit => new SearchHit($article));
    }

    /**
     * The order of the hits, a lexicographic one because a single score is not enough (D-08): first the title tier (a
     * title that matches every word, whatever the body holds), then `ts_rank_cd`, then the newest change, then the
     * higher id so the pages stay stable. `ts_rank_cd` alone would put a body that repeats the word 50 times above a
     * title that holds it once.
     *
     * @param  Builder<KnowledgeArticle>  $builder
     */
    private function orderHits(Builder $builder, SearchQuery $query): void
    {
        $titleTests = [];
        $titleBindings = [];

        foreach ($query->words as $word) {
            $title = $query->wordTitleFts($word);

            if ($title === null) {
                continue;
            }

            $titleTests[] = "knowledge_articles.search_vector @@ to_tsquery('public.kokpit_cs', ?)";
            $titleBindings[] = $title;
        }

        if ($titleTests !== []) {
            $builder->orderByRaw('('.implode(' AND ', $titleTests).') DESC', $titleBindings);
        }

        $rank = $query->rankFts();

        if ($rank !== null) {
            $builder->orderByRaw("ts_rank_cd(knowledge_articles.search_vector, to_tsquery('public.kokpit_cs', ?)) DESC", [$rank]);
        }

        $builder->orderByDesc('knowledge_articles.edited_at')->orderByDesc('knowledge_articles.id');
    }
}
