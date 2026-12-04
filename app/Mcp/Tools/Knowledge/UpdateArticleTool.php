<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Actions\SaveResult;
use App\Domain\Knowledge\Actions\UpdateIncidentDetails;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Mcp\Support\ArticleReader;
use App\Mcp\Support\ArticleWriteInput;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\ToolErrors;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * update_article (Phase 24, MCP-03, D-09, D-10, D-11, D-14, D-15): changes a knowledge article through
 * {@see SaveArticle::update()}, the one write path, so the stale check, the secret guard, the version row, the sharing
 * withdrawal and the activity log apply unchanged.
 *
 * The client sends the version and the redaction number it read; a newer stored version or a redaction since then
 * refuses the change and writes nothing (D-10, KB-08). No idempotency key is needed: a retried call carries the same
 * base version, so it is stale after the first one succeeded.
 *
 * Every kind is served by its stored kind (D-09, PD-24-9, PD-24-10): a general article changes folder, links and tags, an
 * incident hub its links, tags and incident metadata (stored by {@see UpdateIncidentDetails} in the same transaction as
 * the versioned save), a sub-page its title and body, a retrospective its title and sections. See {@see ArticleWriteInput}.
 *
 * The article is resolved through {@see ArticleReader}. An id that does not resolve changes nothing and is answered by
 * {@see ToolErrors::hiddenArticle()}: the fixed sensitive text for live sensitive content, the one not-found text for an
 * archived, unknown or malformed id (D-14 as amended 2026-12-03). The secret-guard acknowledgment is a constant false and no argument maps to it (D-15); the
 * manual clear of the sensitive flag is never offered and the share flag is never named or returned (D-11).
 *
 * A change of the title or the body of an article a client reads ends that sharing, as do the sensitive mark and a
 * changed client; the domain does it and notifies the Admin (review WR-03). The answer is the same for a shared and an
 * unshared article, so the client of this server learns nothing about it.
 */
#[Name('update_article')]
#[Description('Change a knowledge article. Read it with get_article first and send its version as base_version and its redaction_no as base_redaction_no. Omitted fields keep their stored values. A stale version is refused: read the article again and retry. A body that looks like it contains a secret refuses the whole save.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
final class UpdateArticleTool extends KokpitTool
{
    public static function requiredAbility(): ApiAbility
    {
        return ApiAbility::KnowledgeWrite;
    }

    public static function isWrite(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ArticleWriteInput::updateSchema($schema);
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $validated = $request->validate(ArticleWriteInput::updateRules());

        $article = app(ArticleReader::class)->visible($validated['article_id']);

        if (! $article instanceof KnowledgeArticle) {
            return ToolErrors::hiddenArticle($validated['article_id']);
        }

        // Every refusal of the kind rules and of the input comes before any write.
        $input = ArticleWriteInput::forUpdate($article, $validated);
        $details = ArticleWriteInput::incidentDetails($article, $validated);

        // The versioned save and the hub metadata are one change: both are stored or neither is.
        [$result, $detailsChanged] = DB::transaction(/** @return array{0: SaveResult, 1: bool} */ static function () use ($actor, $article, $input, $details, $validated): array {
            $result = app(SaveArticle::class)->update(
                $actor,
                $article,
                $input,
                (int) $validated['base_version'],
                (int) $validated['base_redaction_no'],
                acknowledge: false,
            );

            $changed = $details !== null && app(UpdateIncidentDetails::class)->handle($actor, $result->article->refresh(), $details, acknowledge: false);

            return [$result, $changed];
        });

        $article = $result->article->refresh();

        return $this->result([
            'article_id' => $article->getKey(),
            'kind' => $article->kind->value,
            'outcome' => $result->outcome->value,
            'details_changed' => $detailsChanged,
            'version' => $article->version_no,
            'redaction_no' => $article->redaction_no,
            'sensitive' => $article->sensitive,
        ]);
    }
}
