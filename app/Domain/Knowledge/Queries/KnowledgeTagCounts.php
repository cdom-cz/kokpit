<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Queries;

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Database\CzechCollation;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * The knowledge tags with the number of articles that carry them (Phase 24, D-27, R-24-03-5).
 *
 * The counts come from a builder the caller already scoped: the MCP server passes its visibility base, so a sensitive
 * or archived article is not counted and a count never reveals a hidden article. The builder is cloned and only a join
 * to the morph pivot and a grouping are added; the scopes of the model stay applied. Only tags of the knowledge type
 * are listed, never a client, project or task tag, and a tag without a counted article is listed with a count of 0.
 */
final class KnowledgeTagCounts
{
    /**
     * Every knowledge tag in Czech order of its name, with the number of distinct articles of the builder that carry it.
     *
     * @param  Builder<KnowledgeArticle>  $articles
     * @return list<array{id: string, name: string, count: int}>
     */
    public static function for(Builder $articles): array
    {
        $counts = (clone $articles)
            ->join('taggables as kt', static function (JoinClause $join): void {
                $join->on('kt.taggable_id', '=', 'knowledge_articles.id')
                    ->where('kt.taggable_type', (new KnowledgeArticle)->getMorphClass());
            })
            ->selectRaw('kt.tag_id as tag_id, count(distinct knowledge_articles.id) as article_count')
            ->groupBy('kt.tag_id')
            ->pluck('article_count', 'tag_id');

        $tags = Tag::query()
            ->where('type', TagType::Knowledge->value)
            ->orderByRaw('(tags.name ->> ?::text) COLLATE "'.CzechCollation::NAME.'"', [app()->getLocale()])
            ->orderBy('tags.id')
            ->get();

        $list = [];

        foreach ($tags as $tag) {
            $id = (string) $tag->getKey();

            $list[] = [
                'id' => $id,
                'name' => (string) $tag->name,
                'count' => (int) $counts->get($id, 0),
            ];
        }

        return $list;
    }
}
