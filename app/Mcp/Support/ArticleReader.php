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
 * A refused id is classified by {@see self::sensitive()} (owner decision of 2026-12-03): live sensitive content, which
 * is a live article that is sensitive itself or a sub-page under a live sensitive hub, is answered with the fixed
 * sensitive text; everything else with not found. This differs deliberately from the panel predicate
 * (ArticleMarkdownExport::isSensitiveContent()): this server treats an archived hub as the archive case, so every
 * sub-page of it is not found, while the panel, which exports archived content, treats such a sub-page as sensitive.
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

    /**
     * Whether the id names live sensitive content: a live article that is sensitive itself, or a sub-page of a live
     * sensitive hub. An archived article, a sub-page of an archived hub (sensitive or not), an unknown id and a value
     * that is not a UUID are not; a malformed value never reaches the database. The answer only picks the refusal text
     * and never makes anything visible.
     */
    public function sensitive(mixed $id): bool
    {
        if (! is_string($id) || ! Str::isUuid($id)) {
            return false;
        }

        // The soft delete scope stays on, for the article and, inside the existence queries, for its hub.
        return KnowledgeArticle::query()
            ->whereKey(strtolower($id))
            ->where(static function (Builder $query): void {
                $query
                    ->where(static function (Builder $article): void {
                        $article->where('knowledge_articles.kind', '!=', ArticleKind::IncidentPage->value)
                            ->where('knowledge_articles.sensitive', true);
                    })
                    ->orWhere(static function (Builder $page): void {
                        $page->where('knowledge_articles.kind', ArticleKind::IncidentPage->value)
                            ->whereHas('parent')
                            ->where(static function (Builder $either): void {
                                $either->where('knowledge_articles.sensitive', true)
                                    ->orWhereHas('parent', static fn (Builder $hub): Builder => $hub->where($hub->qualifyColumn('sensitive'), true));
                            });
                    });
            })
            ->exists();
    }
}
