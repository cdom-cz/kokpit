<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Crm;

use App\Domain\Api\ReferenceResolver;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Projects\Enums\ProjectPriority;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\Task;
use App\Http\Resources\Api\V1\TaskResource;
use App\Mcp\Support\IdempotentToolCall;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\PlainTextToHtml;
use App\Mcp\Support\ToolErrors;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * create_task (Phase 24, MCP-06, D-28, D-29, D-31, PD-24-7, PD-24-12, R-24-07-2): creates a task in a project as the Admin
 * who owns the token, through the panel's {@see CreateTask}, so the gap-free KEY-N number, the people rules, the cleaning,
 * the subtask rules and the notifications are those of the panel. A refused create consumes no number.
 *
 * The description is plain text and goes through {@see PlainTextToHtml} before the Action cleans it. The optional
 * idempotency_key makes a retried create safe: see {@see IdempotentToolCall}.
 */
#[Name('create_task')]
#[Description('Create a task in a project as the Admin who owns the token. The reference KEY-N is assigned automatically. The description is plain text (markup is shown as text, paragraphs and line breaks are kept). Omit assignee_id and requester_id for the panel defaults (the Admin). Returns id, project_id, reference, title, status and priority.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
final class CreateTaskTool extends KokpitTool
{
    public static function requiredAbility(): ApiAbility
    {
        return ApiAbility::CrmWrite;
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
                ->description('The project UUID or the project key, for example DEMO.')
                ->required(),
            'title' => $schema->string()
                ->max(255)
                ->description('The task title.')
                ->required(),
            'description' => $schema->string()
                ->description('Plain text. Empty lines separate paragraphs. Markup is not interpreted.'),
            'status' => $schema->string()
                ->enum(array_column(ProjectStatus::cases(), 'value'))
                ->description('The task status. Default: planned.'),
            'priority' => $schema->string()
                ->enum(array_column(ProjectPriority::cases(), 'value'))
                ->description('The task priority. Default: the panel default.'),
            'start_date' => $schema->string()
                ->description('The start date as Y-m-d.'),
            'due_date' => $schema->string()
                ->description('The due date as Y-m-d, not before the start date.'),
            'assignee_id' => $schema->string()
                ->description('The UUID of the assignee: the Admin or an active user of the project client. Omit for the Admin.'),
            'requester_id' => $schema->string()
                ->description('The UUID of the requester: the Admin or an active user of the project client. Omit for the Admin.'),
            'tags' => $schema->array()
                ->items($schema->string())
                ->description('Task tag names.'),
            'parent_task' => $schema->string()
                ->description('The UUID or reference of a task of the same project to make this task its subtask.'),
            'idempotency_key' => $schema->string()
                ->min(1)
                ->max(255)
                ->description('Optional. Repeat the same key with the same arguments to retry safely: the first task is returned and no second number is used. 1 to 255 visible ASCII characters, no spaces.'),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $validated = $request->validate([
            'project' => ['required', 'string'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', 'string', Rule::in(array_column(ProjectStatus::cases(), 'value'))],
            'priority' => ['nullable', 'string', Rule::in(array_column(ProjectPriority::cases(), 'value'))],
            'start_date' => ['nullable', 'string'],
            'due_date' => ['nullable', 'string'],
            'assignee_id' => ['nullable', 'string', 'uuid'],
            'requester_id' => ['nullable', 'string', 'uuid'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:255'],
            'parent_task' => ['nullable', 'string'],
            'idempotency_key' => ['nullable', 'string'],
        ]);

        $references = app(ReferenceResolver::class);

        $project = $references->selectableProject((string) $validated['project']);

        if (! $project instanceof Project) {
            return ToolErrors::notFound();
        }

        $parent = null;

        if (isset($validated['parent_task'])) {
            $parent = $references->selectableTask((string) $validated['parent_task']);

            if (! $parent instanceof Task) {
                return ToolErrors::notFound();
            }
        }

        $description = $validated['description'] ?? null;

        // A null entry means "not given" to the Action, so every key is always present and the panel defaults apply.
        $data = [
            'title' => (string) $validated['title'],
            'description' => is_string($description) ? PlainTextToHtml::convert($description) : null,
            'status' => $validated['status'] ?? null,
            'priority' => $validated['priority'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'due_date' => $validated['due_date'] ?? null,
            'assignee_id' => $validated['assignee_id'] ?? null,
            'requester_id' => $validated['requester_id'] ?? null,
            'tags' => $validated['tags'] ?? null,
        ];

        $result = app(IdempotentToolCall::class)->run($actor, 'create_task', $validated, static fn (): array => TaskResource::make(
            app(CreateTask::class)->handle($actor, $project, $data, $parent)->refresh(),
        )->resolve());

        return $this->result($result);
    }
}
