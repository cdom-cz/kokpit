<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Crm;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Projects\Models\Project;
use App\Http\Resources\Api\V1\ProjectResource;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\LookupPage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * list_projects (Phase 24, MCP-05, D-21, D-23, PD-24-11, R-24-05-2): the projects the REST lookup lists, found by name,
 * client or status, a page of twenty at a time, newest first.
 *
 * The base query and the resource are those of GET /api/v1/projects, so archived projects and projects of archived
 * clients are not listed and no field the lookup hides can appear. The status filter exists only here.
 */
#[Name('list_projects')]
#[Description('List projects, newest first, 20 per page. Each item has id, client_id, key, name, status and priority and nothing else (no description, dates, rates or prices). Archived projects and projects of archived clients are not returned. Filter by name (case and diacritics ignored), client (client UUID) and status.')]
#[IsReadOnly(true)]
final class ListProjectsTool extends KokpitTool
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
            'name' => $schema->string()
                ->description('Only projects whose name contains this text, ignoring case and diacritics.'),
            'client' => $schema->string()
                ->format('uuid')
                ->description('Only projects of this client (client UUID, as returned by list_clients).'),
            'status' => $schema->string()
                ->enum(array_column(ProjectStatus::cases(), 'value'))
                ->description('Only projects with this status.'),
            'page' => $schema->integer()
                ->min(1)
                ->description('The page number, starting at 1. Default 1.'),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $input = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'client' => ['nullable', 'string'],
            'status' => ['nullable', 'string', Rule::in(array_column(ProjectStatus::cases(), 'value'))],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Project::query()->selectable();

        LookupPage::nameFilter($query, 'projects.name', LookupPage::text($input, 'name'));

        $client = LookupPage::text($input, 'client');

        if ($client !== null) {
            // A client reference that is no UUID narrows the list to nothing, as in the REST lookup.
            if (Str::isUuid($client)) {
                $query->where('projects.client_id', strtolower($client));
            } else {
                $query->whereRaw('false');
            }
        }

        $status = LookupPage::text($input, 'status');

        if ($status !== null) {
            $query->where('projects.status', $status);
        }

        return $this->result(LookupPage::of(
            $query,
            'projects',
            LookupPage::pageNumber($input),
            static fn (Project $project): array => ProjectResource::make($project)->resolve(),
        ));
    }
}
