<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Api\ReferenceResolver;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\CreateRetrospective;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Domain\Projects\Models\Project;
use App\Mcp\Support\ArticleReader;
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
 * open_retrospective (Phase 24, MCP-03, D-09, D-14, D-20, RETRO-01): creates the one live retrospective of a project
 * on the first call, through {@see CreateRetrospective}, the panel's Action, so the one-live rule, the four fixed
 * sections and the first time overview apply unchanged.
 *
 * The call is a get-or-create by design (PD-24-7), so it takes no idempotency key. The project resolves through
 * {@see ReferenceResolver}: an archived or unknown project, and one of an archived client, answer the one not-found
 * text.
 *
 * Exactly two answer shapes exist. When this call created the retrospective, the answer carries article_id, kind,
 * project_id, created true, version, redaction_no and sections. In every other case (the project already held a live
 * retrospective, visible or not) the answer carries only kind, project_id, created false and sections. So the answer
 * is a function of the project and of whether this call created the retrospective, never of the visibility of an
 * existing retrospective, and no answer names the id, title, version or redaction number of a retrospective that the
 * {@see ArticleReader} does not return. The code never reads the sensitive flag of the result article.
 *
 * An existing retrospective is found with list_recent (kind retrospective and the project filter), read with
 * get_article and changed with update_article and its sections.
 *
 * Accepted residual (the user, in chat on 2026-12-02): a client that opens and then lists can infer that a
 * retrospective exists that this server does not show (open answers created false, the list finds nothing). No answer
 * of a get-or-create can remove that inference.
 */
#[Name('open_retrospective')]
#[Description('Open the retrospective of a project. The first call creates it with four empty sections and answers created true with article_id, kind, project_id, version, redaction_no and sections. Later calls answer created false with only kind, project_id and sections; find the existing retrospective with list_recent (kind retrospective and the project filter), read it with get_article and change its sections with update_article.')]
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

        // Only a retrospective that this call created may leave the server with its id. A created one is never
        // sensitive, but it is still resolved through the one visibility base before any id is answered.
        if ($result->created) {
            $article = (new ArticleReader)->visible((string) $result->article->getKey());

            if ($article instanceof KnowledgeArticle) {
                return $this->result([
                    'article_id' => $article->getKey(),
                    'kind' => $article->kind->value,
                    'project_id' => $project->getKey(),
                    'created' => true,
                    'version' => $article->version_no,
                    'redaction_no' => $article->redaction_no,
                    'sections' => RetrospectiveSections::KEYS,
                ]);
            }
        }

        return $this->result([
            'kind' => ArticleKind::Retrospective->value,
            'project_id' => $project->getKey(),
            'created' => false,
            'sections' => RetrospectiveSections::KEYS,
        ]);
    }
}
