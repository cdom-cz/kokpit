<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Crm;

use App\Domain\Api\ReferenceResolver;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Tasks\Actions\AddTaskComment;
use App\Domain\Tasks\Models\Task;
use App\Mcp\Support\IdempotentToolCall;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\PlainTextToHtml;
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
 * add_task_comment (Phase 24, MCP-06, D-28, D-30, D-31, PD-24-12, R-24-07-4): adds a comment of the Admin who owns the
 * token to a task, through the panel's {@see AddTaskComment}.
 *
 * The comment is always internal and never an escalation: both flags are literals in the call and no argument reaches
 * them, so a Partner never sees the comment and is never notified of it. The body is plain text and goes through
 * {@see PlainTextToHtml} before the Action cleans it. Comments are append-only and never logged. The optional
 * idempotency_key makes a retry safe: see {@see IdempotentToolCall}.
 */
#[Name('add_task_comment')]
#[Description('Add an internal comment to a task as the Admin who owns the token. The comment is never visible to the client and never notifies the client. The body is plain text (markup is shown as text, paragraphs and line breaks are kept). Comments cannot be edited or deleted. Returns comment_id, task_id, internal and created_at.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
final class AddTaskCommentTool extends KokpitTool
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
            'task' => $schema->string()
                ->description('The task UUID or the task reference, for example DEMO-1.')
                ->required(),
            'body' => $schema->string()
                ->description('The comment as plain text. Empty lines separate paragraphs.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->min(1)
                ->max(255)
                ->description('Optional. Repeat the same key with the same arguments to retry safely: the first result is returned and no second comment is written. 1 to 255 visible ASCII characters, no spaces.'),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $validated = $request->validate([
            'task' => ['required', 'string'],
            'body' => ['required', 'string'],
            'idempotency_key' => ['nullable', 'string'],
        ]);

        $task = app(ReferenceResolver::class)->selectableTask((string) $validated['task']);

        if (! $task instanceof Task) {
            return ToolErrors::notFound();
        }

        $body = (string) $validated['body'];

        $result = app(IdempotentToolCall::class)->run($actor, 'add_task_comment', $validated, static function () use ($actor, $task, $body): array {
            $comment = app(AddTaskComment::class)->handle($actor, $task, PlainTextToHtml::convert($body), internal: true, escalation: false);

            return [
                'comment_id' => $comment->getKey(),
                'task_id' => $task->getKey(),
                'internal' => true,
                'created_at' => $comment->created_at?->toIso8601ZuluString(),
            ];
        });

        return $this->result($result);
    }
}
