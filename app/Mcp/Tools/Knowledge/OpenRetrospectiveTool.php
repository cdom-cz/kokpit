<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Api\ReferenceResolver;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\CreateRetrospective;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Domain\Projects\Models\Project;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\ToolErrors;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * open_retrospective (Phase 24, MCP-03, D-09, D-14, RETRO-01): returns the one live retrospective of a project and
 * creates it on the first call, through {@see CreateRetrospective}, the panel's Action, so the one-live rule, the four
 * fixed sections and the first time overview apply unchanged.
 *
 * The call is a get-or-create by design (PD-24-7), so it takes no idempotency key: the second call returns the same
 * article with created false. The project resolves through {@see ReferenceResolver}: an archived
 * or unknown project, and one of an archived client, answer the one not-found text. A live retrospective that is
 * sensitive answers the same text, so its existence and id are never revealed (D-14).
 *
 * The text of the retrospective is read with get_article and changed with update_article and its sections.
 */
#[Name('open_retrospective')]
#[Description('Open the retrospective of a project, created with its four empty sections on the first call (created is then true). Read it with get_article and change its sections with update_article.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(true)]
final class OpenRetrospectiveTool extends KokpitTool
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
            'project' => $schema->string()
                ->description('The project, by its UUID or its key.')
                ->required(),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $validated = $request->validate(['project' => ['required', 'string']]);

        $project = app(ReferenceResolver::class)->selectableProject($validated['project']);

        if (! $project instanceof Project) {
            return ToolErrors::notFound();
        }

        $result = app(CreateRetrospective::class)->handle($actor, $project);
        $article = $result->article->refresh();

        // A hidden retrospective is not revealed, not even by the answer of its project.
        if ($article->sensitive) {
            return ToolErrors::notFound();
        }

        return $this->result([
            'article_id' => $article->getKey(),
            'kind' => $article->kind->value,
            'project_id' => $project->getKey(),
            'created' => $result->created,
            'version' => $article->version_no,
            'redaction_no' => $article->redaction_no,
            'sections' => RetrospectiveSections::KEYS,
        ]);
    }
}
