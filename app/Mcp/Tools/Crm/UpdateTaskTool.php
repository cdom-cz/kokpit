<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Crm;

use App\Domain\Api\ReferenceResolver;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Projects\Enums\ProjectPriority;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Tasks\Actions\UpdateTask;
use App\Domain\Tasks\Actions\UpdateTaskDescription;
use App\Domain\Tasks\Models\Task;
use App\Http\Resources\Api\V1\TaskResource;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\PlainTextToHtml;
use App\Mcp\Support\ToolErrors;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * update_task (Phase 24, MCP-06, D-28, D-29, D-31, PD-24-12, R-24-07-3): changes the fields of a task that the call sends,
 * as the Admin who owns the token, through the panel's {@see UpdateTask}, so the people rules, the cleaning, the board
 * column rules and the notifications to the Partner side are those of the panel.
 *
 * Only the keys of {@see self::FIELDS} are validated, so every other key of the call is dropped before the Action: money
 * values, the internal note, the estimate and the board visibility cannot be reached over MCP. A key that is absent
 * keeps its stored value, so a parallel change of another key is never overwritten; two writers of the same key end with
 * the last one, as in the panel.
 *
 * The description is the exception (WR-04, R-24-15-2, D-28): it is plain text that goes through {@see PlainTextToHtml}
 * and is written only through the panel's {@see UpdateTaskDescription}, with the fingerprint of the description the client
 * read (`description_based_on`, from get_task). A changed description is refused, never overwritten. UpdateTask runs first
 * (board lock, then the row), then UpdateTaskDescription on the held row, all in one transaction, so a refused description
 * rolls back every other change of the call.
 *
 * There is no idempotency key: an update is not a create, and repeating it gives the same state.
 */
#[Name('update_task')]
#[Description('Change only the fields you send on one task, as the Admin who owns the token. A field that is left out keeps its value; null clears start_date, due_date or description. The description is plain text (markup is shown as text); to change or clear it, read the task with get_task first and send its description_fingerprint as description_based_on, and nothing is written if the description changed since. Changing status, priority or assignee notifies the client side exactly as in the Kokpit panel. Prices, estimates, the internal note, board visibility, moving and archiving are not available here. Returns id, project_id, reference, title, status and priority.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(true)]
final class UpdateTaskTool extends KokpitTool
{
    /**
     * The only keys of the call that reach the Action.
     */
    private const array FIELDS = ['title', 'status', 'priority', 'start_date', 'due_date', 'assignee_id', 'requester_id', 'tags'];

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
            'task' => $schema->string()
                ->description('The task UUID or the task reference, for example DEMO-1.')
                ->required(),
            'title' => $schema->string()
                ->max(255)
                ->description('The new title.'),
            'description' => $schema->string()
                ->nullable()
                ->description('The new description as plain text, or null to clear it. Replaces the whole description: read it with get_task first and send its description_fingerprint as description_based_on. get_task shows a link as label (url) and list items as lines starting with "- " or "1. "; what you send is stored as plain paragraphs, so link targets and list markers stay visible text and emphasis is not kept.'),
            'description_based_on' => $schema->string()
                ->description('Required with description: the description_fingerprint from the get_task answer. Nothing is written when the description changed since.'),
            'status' => $schema->string()
                ->enum(array_column(ProjectStatus::cases(), 'value'))
                ->description('The new status.'),
            'priority' => $schema->string()
                ->enum(array_column(ProjectPriority::cases(), 'value'))
                ->description('The new priority.'),
            'start_date' => $schema->string()
                ->nullable()
                ->description('The new start date as Y-m-d, or null to clear it.'),
            'due_date' => $schema->string()
                ->nullable()
                ->description('The new due date as Y-m-d, or null to clear it. Not before the start date.'),
            'assignee_id' => $schema->string()
                ->description('The UUID of the new assignee: the Admin or an active user of the project client.'),
            'requester_id' => $schema->string()
                ->description('The UUID of the new requester: the Admin or an active user of the project client.'),
            'tags' => $schema->array()
                ->items($schema->string())
                ->description('The complete list of task tag names; it replaces the current tags.'),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $validated = $request->validate([
            'task' => ['required', 'string'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'description_based_on' => ['sometimes', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(array_column(ProjectStatus::cases(), 'value'))],
            'priority' => ['sometimes', 'nullable', 'string', Rule::in(array_column(ProjectPriority::cases(), 'value'))],
            'start_date' => ['sometimes', 'nullable', 'string'],
            'due_date' => ['sometimes', 'nullable', 'string'],
            'assignee_id' => ['sometimes', 'nullable', 'string', 'uuid'],
            'requester_id' => ['sometimes', 'nullable', 'string', 'uuid'],
            'tags' => ['sometimes', 'nullable', 'array'],
            'tags.*' => ['string', 'max:255'],
        ]);

        $descriptionSent = array_key_exists('description', $validated);
        $basedOn = $validated['description_based_on'] ?? null;

        if ($descriptionSent && ! is_string($basedOn)) {
            throw ValidationException::withMessages(['description_based_on' => __('mcp.errors.task_description_based_on_required')]);
        }

        $task = app(ReferenceResolver::class)->selectableTask((string) $validated['task']);

        if (! $task instanceof Task) {
            return ToolErrors::notFound();
        }

        /** @var array{title?: string, status?: string|null, priority?: string|null, start_date?: string|null, due_date?: string|null, assignee_id?: string|null, requester_id?: string|null, tags?: list<string>|null} $data */
        $data = [];

        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $validated)) {
                $data[$field] = $validated[$field];
            }
        }

        $text = $descriptionSent && is_string($validated['description']) ? $validated['description'] : null;

        $updated = DB::transaction(function () use ($actor, $task, $data, $descriptionSent, $basedOn, $text): Task {
            $current = $task;

            // A call that sends only the task and no description behaves as before: UpdateTask with no data.
            if ($data !== [] || ! $descriptionSent) {
                $current = app(UpdateTask::class)->handle($actor, $task, $data);
            }

            if ($descriptionSent) {
                $html = $text === null ? null : PlainTextToHtml::convert($text);

                try {
                    $current = app(UpdateTaskDescription::class)->handle($actor, $current, $html, $basedOn);
                } catch (ValidationException $e) {
                    if ($e->errors() === ['description' => [__('kokpit.tasks.errors.description_stale')]]) {
                        throw ValidationException::withMessages(['description_based_on' => __('mcp.errors.task_description_stale')]);
                    }

                    throw $e;
                }
            }

            return $current;
        });

        return $this->result(TaskResource::make($updated->refresh())->resolve());
    }
}
