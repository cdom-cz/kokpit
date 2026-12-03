<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Queries\KnowledgeSearch;
use App\Domain\Knowledge\Queries\SearchHit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\HtmlString;

/**
 * The one mapping of a page of knowledge search hits to MCP data (Phase 24, D-06, D-18, R-24-03-1), shared by
 * search_knowledge and list_recent, together with the filter schema and rules the two tools have in common.
 *
 * A hit is mapped from the display columns of {@see KnowledgeSearch::DISPLAY_COLUMNS} only: never the body, the search
 * vector or a section text beyond the snippet. The snippet is plain text, because an AI client reads it as text and has
 * no use for the highlight markup of the panel. A `hub_id` only ever names a visible hub, because a sub-page of a
 * hidden hub is not in the visibility base of {@see ArticleReader::base()} (PD-24-15).
 */
final class KnowledgeHits
{
    /**
     * One page of hits: the items and the paging numbers.
     *
     * @param  LengthAwarePaginator<int, SearchHit>  $hits
     * @return array{items: list<array<string, mixed>>, page: int, per_page: int, total: int, last_page: int}
     */
    public static function page(LengthAwarePaginator $hits): array
    {
        $items = [];

        foreach ($hits->items() as $hit) {
            $article = $hit->article;

            $items[] = [
                'article_id' => (string) $article->getKey(),
                'kind' => $article->kind->value,
                'title' => $article->title,
                'snippet' => self::plain($hit->snippet),
                'matched_section' => $hit->matchedSection,
                'incident' => $article->kind === ArticleKind::Incident ? $article->incidentReference() : null,
                'page_type' => $article->page_type?->value,
                'hub_id' => $article->kind === ArticleKind::IncidentPage ? $article->parent_id : null,
                'folder_id' => $article->folder_id,
                'client_id' => $article->client_id,
                'project_id' => $article->project_id,
                'edited_at' => $article->edited_at->utc()->toIso8601String(),
            ];
        }

        return [
            'items' => $items,
            'page' => $hits->currentPage(),
            'per_page' => $hits->perPage(),
            'total' => $hits->total(),
            'last_page' => $hits->lastPage(),
        ];
    }

    /**
     * The snippet as plain text: tags and highlight markers removed, entities decoded.
     */
    public static function plain(HtmlString $snippet): string
    {
        return html_entity_decode(strip_tags($snippet->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * The filter and page arguments of search_knowledge and list_recent (D-06).
     *
     * @return array<string, mixed>
     */
    public static function filterSchema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->array()
                ->items($schema->string()->enum(array_map(static fn (ArticleKind $kind): string => $kind->value, ArticleKind::cases())))
                ->description('Only these kinds of knowledge. Sub-pages of incidents (incident_page) are listed only when asked for here.'),
            'tag' => $schema->array()
                ->items($schema->string())
                ->description('UUIDs of knowledge tags, as returned by list_folders_and_tags. An article must carry all of them.'),
            'folder' => $schema->string()
                ->description('UUID of a folder, as returned by list_folders_and_tags. Articles of its subfolders are included.'),
            'client' => $schema->string()
                ->description('UUID of a client.'),
            'project' => $schema->string()
                ->description('UUID of a project.'),
            'page' => $schema->integer()
                ->min(1)
                ->description('The page to return, from 1. A page holds 20 results.'),
        ];
    }

    /**
     * The validation rules of the filter and page arguments. A filter value that is no known id is not an error: the
     * filter parser drops it, as the panel does.
     *
     * @return array<string, list<string>>
     */
    public static function filterRules(): array
    {
        return [
            'kind' => ['nullable', 'array'],
            'kind.*' => ['string'],
            'tag' => ['nullable', 'array'],
            'tag.*' => ['string'],
            'folder' => ['nullable', 'string'],
            'client' => ['nullable', 'string'],
            'project' => ['nullable', 'string'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
