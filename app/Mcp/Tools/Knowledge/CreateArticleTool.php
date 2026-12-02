<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Mcp\Support\ArticleWriteInput;
use App\Mcp\Support\IdempotentToolCall;
use App\Mcp\Support\KokpitTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * create_article (Phase 24, MCP-03, MCP-04, D-09, D-10, D-11, D-15, D-26): creates a general knowledge article as
 * version 1 through {@see SaveArticle}, the one write path, so the secret guard, the version row and the metadata-only
 * activity log apply unchanged.
 *
 * The secret-guard acknowledgment is a constant false here and no argument maps to it: an unambiguous and an ambiguous
 * finding both refuse the save, and the refusal names the rule and the line, never the value (D-15). The share flag of
 * the article is never set and never returned (D-11).
 *
 * The optional idempotency_key makes a retried create safe (D-12, PD-24-7): see {@see IdempotentToolCall}.
 */
#[Name('create_article')]
#[Description('Create a general knowledge article. The body is Markdown. A body that looks like it contains a secret refuses the whole save and must be fixed, or the article saved in the Kokpit panel. Returns the id and the version numbers that update_article needs.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
final class CreateArticleTool extends KokpitTool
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
        return [
            ...ArticleWriteInput::schema($schema, true),
            'idempotency_key' => $schema->string()
                ->min(1)
                ->max(255)
                ->description('Optional. Repeat the same key with the same arguments to retry safely: the first result is returned and no second article is created. 1 to 255 visible ASCII characters, no spaces.'),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $validated = $request->validate([...ArticleWriteInput::rules(true), 'idempotency_key' => ['nullable', 'string']]);

        $data = app(IdempotentToolCall::class)->run($actor, 'create_article', $validated, static function () use ($actor, $validated): array {
            $result = app(SaveArticle::class)->create($actor, ArticleWriteInput::forCreate($validated, true), acknowledge: false);
            $article = $result->article;

            return [
                'article_id' => $article->getKey(),
                'kind' => 'general',
                'version' => $article->version_no,
                'redaction_no' => $article->redaction_no,
                'sensitive' => $article->sensitive,
            ];
        });

        return $this->result($data);
    }
}
