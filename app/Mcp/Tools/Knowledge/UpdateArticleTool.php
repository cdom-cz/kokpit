<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Mcp\Support\ArticleReader;
use App\Mcp\Support\ArticleWriteInput;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\ToolErrors;
use Illuminate\Contracts\JsonSchema\JsonSchema;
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
 * The article is resolved through {@see ArticleReader}, so a sensitive, archived, unknown or malformed id answers the one
 * not-found text (D-14). The secret-guard acknowledgment is a constant false and no argument maps to it (D-15); the
 * manual clear of the sensitive flag is never offered and the share flag is never named or returned (D-11).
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
            return ToolErrors::notFound();
        }

        $input = ArticleWriteInput::forUpdate($article, $validated);

        $result = app(SaveArticle::class)->update(
            $actor,
            $article,
            $input,
            (int) $validated['base_version'],
            (int) $validated['base_redaction_no'],
            acknowledge: false,
        );

        $article = $result->article->refresh();

        return $this->result([
            'article_id' => $article->getKey(),
            'kind' => $article->kind->value,
            'outcome' => $result->outcome->value,
            'version' => $article->version_no,
            'redaction_no' => $article->redaction_no,
            'sensitive' => $article->sensitive,
        ]);
    }
}
