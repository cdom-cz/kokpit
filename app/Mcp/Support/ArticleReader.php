<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The one visibility base of every MCP knowledge read and write target (Phase 24, D-13, D-14, D-16, PD-24-15).
 *
 * What the MCP server may see of the knowledge base is what the panel's article list shows an Admin, minus the
 * sensitive articles: the scope is the model's own (PartnerScope lets the Admin through, SoftDeletes hides an archived
 * article), a sensitive article is filtered out here, and a sub-page of an incident is visible only under a hub that is
 * live and not sensitive, even when the sub-page itself is not sensitive. So neither a sensitive hub's id nor its
 * incident reference ever leaves the server through one of its sub-pages.
 *
 * Every tool resolves its article through this class and never queries the table itself. The canonical export reads
 * archived rows too (it is the Phase 23 export), so a tool checks {@see self::visible()} before and after calling it.
 */
final class ArticleReader
{
    /**
     * The builder of the articles the MCP server may see.
     *
     * @return Builder<KnowledgeArticle>
     */
    public static function base(): Builder
    {
        return KnowledgeArticle::query()
            ->where('knowledge_articles.sensitive', false)
            ->where(static function (Builder $query): void {
                $query->where('knowledge_articles.kind', '!=', ArticleKind::IncidentPage->value)
                    // The parent is a self-relation, so Laravel aliases the hub table inside the existence query:
                    // the hub column is qualified through the hub builder, never with the literal table name (that
                    // would point at the outer row). The hub's soft delete scope hides an archived hub.
                    ->orWhereHas('parent', static fn (Builder $hub): Builder => $hub->where($hub->qualifyColumn('sensitive'), false));
            });
    }

    /**
     * The visible article with the id, or null for a value that is not a UUID, an unknown, archived, sensitive or
     * otherwise hidden article. A malformed value never reaches the database.
     */
    public function visible(mixed $id): ?KnowledgeArticle
    {
        if (! is_string($id) || ! Str::isUuid($id)) {
            return null;
        }

        return self::base()->whereKey(strtolower($id))->first();
    }
}
