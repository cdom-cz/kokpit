<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Crm;

use App\Domain\Api\ReferenceResolver;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Projects\Models\Project;
use App\Http\Resources\Api\V1\ProjectResource;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\ToolErrors;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * get_project (Phase 24, MCP-05, D-21, D-23, D-24, R-24-05-2): one project by its UUID or key, exactly as the REST
 * lookup returns it. An unknown, malformed, archived or hidden reference gets the one not-found text.
 */
#[Name('get_project')]
#[Description('Read one project by its UUID or its key (for example DEMO). Returns id, client_id, key, name, status and priority and nothing else (no description, dates, rates or prices). Returns not found for unknown or archived projects and for projects of archived clients.')]
#[IsReadOnly(true)]
final class GetProjectTool extends KokpitTool
{
    public static function requiredAbility(): ApiAbility
    {
        return ApiAbility::CrmRead;
    }

    public static function isWrite(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()
                ->description('The project UUID or the project key, for example DEMO.')
                ->required(),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $reference = $request->validate(['project' => ['required', 'string']])['project'];

        $project = is_string($reference) ? app(ReferenceResolver::class)->selectableProject($reference) : null;

        if (! $project instanceof Project) {
            return ToolErrors::notFound();
        }

        return $this->result(ProjectResource::make($project)->resolve());
    }
}
