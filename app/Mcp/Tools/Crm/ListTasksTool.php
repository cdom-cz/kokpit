<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Crm;

use App\Domain\Api\ReferenceResolver;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Http\Resources\Api\V1\TaskResource;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\LookupPage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * list_tasks (Phase 24, MCP-05, D-21, D-23, PD-24-11, R-24-05-4): the tasks the REST lookup lists, found by title,
 * project or status, a page of twenty at a time, newest first.
 *
 * The base query and the resource are those of GET /api/v1/tasks, so archived tasks and tasks of projects that are not
 * selectable are not listed and no field the lookup hides can appear. A status uses the project status values, as the
 * task status does; the filter exists only here.
 */
#[Name('list_tasks')]
#[Description('List tasks, newest first, 20 per page. Each item has id, project_id, reference, title, status and priority and nothing else (no description, dates, people or prices). Archived tasks and tasks of archived projects or clients are not returned. Filter by name (matches the title, case and diacritics ignored), project (UUID or key such as DEMO) and status. An unknown project key gives an empty list.')]
#[IsReadOnly(true)]
final class ListTasksTool extends KokpitTool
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
                ->description('Only tasks whose title contains this text, ignoring case and diacritics.'),
            'project' => $schema->string()
                ->description('Only tasks of this project: its UUID or its key, for example DEMO.'),
            'status' => $schema->string()
                ->enum(array_column(ProjectStatus::cases(), 'value'))
                ->description('Only tasks with this status.'),
            'page' => $schema->integer()
                ->min(1)
                ->description('The page number, starting at 1. Default 1.'),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $input = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'project' => ['nullable', 'string'],
            'status' => ['nullable', 'string', Rule::in(array_column(ProjectStatus::cases(), 'value'))],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Task::query()->whereIn('tasks.project_id', Project::query()->selectable()->select('projects.id'));

        LookupPage::nameFilter($query, 'tasks.title', LookupPage::text($input, 'name'));

        $project = LookupPage::text($input, 'project');

        if ($project !== null) {
            $projectId = app(ReferenceResolver::class)->projectId($project);

            // A reference that matches no project narrows the list to nothing; it is not an error.
            if ($projectId === null) {
                $query->whereRaw('false');
            } else {
                $query->where('tasks.project_id', $projectId);
            }
        }

        $status = LookupPage::text($input, 'status');

        if ($status !== null) {
            $query->where('tasks.status', $status);
        }

        return $this->result(LookupPage::of(
            $query,
            'tasks',
            LookupPage::pageNumber($input),
            static fn (Task $task): array => TaskResource::make($task)->resolve(),
        ));
    }
}
