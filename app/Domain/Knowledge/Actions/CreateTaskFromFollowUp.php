<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns a follow-up of an incident into a Kokpit task exactly once (INC-05, D-12, D-13, D-14).
 *
 * The title, description and due date are copied once, from the texts the dialog passes. The follow-up keeps only the
 * task id as a plain link and `task_linked_at` as a memory of it; a later change of the task never reaches the
 * follow-up and the reverse. The task gets nothing else: no incident title, number, body or link to the hub, so a
 * Partner of a client-visible project reads nothing of the incident through the task (planning decision PD-3). The
 * dialog warns about client-visible projects; this Action never adds context on its own.
 *
 * The secret guard (21 WR-03): the title and the plain description the caller typed are scanned by IncidentEntryGuard
 * before any task exists, because a Partner of a client-visible project may read the task. A Blocking finding refuses,
 * an Ambiguous one refuses unless this one call passes `$acknowledge`; a refusal creates no task and leaves the
 * follow-up unlinked. An acknowledged finding marks the incident hub sensitive (the task has no such flag) and writes
 * one `secret_acknowledged` activity row on the hub with the rule keys and ids only. A follow-up that already has its
 * task is answered before the scan: nothing is copied then.
 *
 * Exactly once: inside one transaction the hub row is locked through the scoped incident query (an archived or unknown
 * hub is a ModelNotFoundException, planning decision PD-4), then the follow-up row, re-read by its incident. A second
 * caller blocks on the follow-up lock and, after the first commit, finds `task_id` set and gets the same task back as
 * `alreadyLinked`. The partial unique index on `task_id` is the backstop in the database. When the linked task row was
 * deleted for good, the database sets `task_id` to NULL and the next press creates a new task (D-14); an archived task
 * stays linked.
 *
 * Lock order: the hub row, the follow-up row, then CreateTask's own order (board advisory lock, project row, counter).
 * No other code takes these in another order.
 *
 * Refused before any task is created: a Partner (AuthorizationException), a project that is not selectable and open
 * (field error `project_id`), a follow-up id that does not belong to this incident (field error `entry`), a secret
 * finding in the title or the description (IncidentEntryGuardRefused).
 */
final class CreateTaskFromFollowUp
{
    public function __construct(private readonly IncidentEntryGuard $guard) {}

    /**
     * @param  bool  $acknowledge  passes the Ambiguous findings of the title and description for this one call
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws ValidationException
     * @throws IncidentEntryGuardRefused
     */
    public function handle(
        User $actor,
        KnowledgeArticle $hub,
        mixed $followUpId,
        mixed $projectId,
        mixed $title,
        mixed $description,
        mixed $dueDate,
        bool $acknowledge = false,
    ): FollowUpTaskResult {
        Gate::forUser($actor)->authorize('update', $hub);

        $project = $this->project($projectId);
        $data = $this->data($title, $description, $dueDate);

        return DB::transaction(function () use ($actor, $hub, $followUpId, $project, $data, $acknowledge): FollowUpTaskResult {
            // The scoped incident query: an archived hub is a ModelNotFoundException.
            $lockedHub = KnowledgeArticle::query()
                ->where('kind', ArticleKind::Incident->value)
                ->whereKey($hub->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $followUp = $this->lockFollowUp($lockedHub, $followUpId);

            if ($followUp->task_id !== null) {
                return FollowUpTaskResult::alreadyLinked($this->linkedTask($followUp->task_id));
            }

            // The plain text as typed, not the escaped HTML, so a finding names the line the Admin sees.
            $rules = $this->guardTexts($project, ['title' => $data['title'], 'description' => $data['description_text']], $acknowledge);

            $task = app(CreateTask::class)->handle($actor, $project, [
                'title' => $data['title'],
                'description' => $data['description'],
                'due_date' => $data['due_date'],
            ]);

            $followUp->forceFill(['task_id' => $task->getKey(), 'task_linked_at' => now()])->save();

            // Content-free: ids only, never the follow-up or task text.
            activity()
                ->useLog($lockedHub->getMorphClass())
                ->performedOn($lockedHub)
                ->causedBy($actor)
                ->event('follow_up_task_created')
                ->withProperties([
                    'entry' => 'follow_up',
                    'entry_id' => $followUp->getKey(),
                    'task_id' => $task->getKey(),
                ])
                ->log('follow_up_task_created');

            if ($rules !== []) {
                $lockedHub->forceFill(['sensitive' => true])->save();

                activity()
                    ->useLog($lockedHub->getMorphClass())
                    ->performedOn($lockedHub)
                    ->causedBy($actor)
                    ->event('secret_acknowledged')
                    ->withProperties([
                        'rules' => $rules,
                        'entry' => 'follow_up',
                        'entry_id' => $followUp->getKey(),
                        'task_id' => $task->getKey(),
                    ])
                    ->log('secret_acknowledged');
            }

            return FollowUpTaskResult::created($task);
        });
    }

    /**
     * The guard of the copied texts. The task of a client-visible project is read by the client's users and carries no
     * sensitive mark, so there every finding refuses and no acknowledgment passes it. The flag is read again here, inside
     * the transaction.
     *
     * @param  array<string, string|null>  $fields
     * @return list<string> the acknowledged rule keys, empty when clean
     *
     * @throws IncidentEntryGuardRefused
     */
    private function guardTexts(Project $project, array $fields, bool $acknowledge): array
    {
        $clientVisible = Project::query()->whereKey($project->getKey())->where('client_visible', true)->exists();

        try {
            return $this->guard->check($fields, $acknowledge && ! $clientVisible);
        } catch (IncidentEntryGuardRefused $refused) {
            if (! $clientVisible) {
                throw $refused;
            }

            throw new IncidentEntryGuardRefused($refused->findings, $refused->textHash, allowsAcknowledgment: false);
        }
    }

    /**
     * The target project: open (not Done), not archived and of a client that is not archived.
     *
     * @throws ValidationException field error `project_id`
     */
    private function project(mixed $projectId): Project
    {
        $project = is_string($projectId) && Str::isUuid($projectId)
            ? Project::query()->selectable()->open()->whereKey($projectId)->first()
            : null;

        return $project ?? throw ValidationException::withMessages([
            'project_id' => __('knowledge.follow_up_task.project_missing'),
        ]);
    }

    /**
     * The copied texts. The description arrives as plain text and becomes escaped paragraphs; CreateTask cleans it once
     * more through RichText. Errors are keyed `title`, `description` and `due_date`, like CreateTask's own.
     *
     * @return array{title: string, description: string|null, description_text: string|null, due_date: string|null}
     *
     * @throws ValidationException
     */
    private function data(mixed $title, mixed $description, mixed $dueDate): array
    {
        $title = is_string($title) ? $title : '';

        if (str_contains($title, "\0")) {
            throw ValidationException::withMessages(['title' => __('knowledge.errors.nul_character')]);
        }

        if (mb_strlen(trim($title)) > IncidentFollowUp::MAX_TITLE_LENGTH) {
            throw ValidationException::withMessages([
                'title' => __('knowledge.incident_entries.errors.title_too_long', ['max' => IncidentFollowUp::MAX_TITLE_LENGTH]),
            ]);
        }

        if ($description !== null && ! is_string($description)) {
            throw ValidationException::withMessages(['description' => __('kokpit.tasks.errors.description_too_long')]);
        }

        if (is_string($description) && str_contains($description, "\0")) {
            throw ValidationException::withMessages(['description' => __('knowledge.errors.nul_character')]);
        }

        return [
            'title' => $title,
            'description' => $this->paragraphs($description),
            'description_text' => $description,
            'due_date' => $this->day($dueDate),
        ];
    }

    /**
     * Plain text as HTML: paragraphs are separated by blank lines, every one is escaped and single line breaks become
     * `<br>`. Null when no text is left.
     */
    private function paragraphs(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $parts = preg_split('/\n[ \t]*\n/', str_replace(["\r\n", "\r"], "\n", trim($text))) ?: [];

        $html = '';

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part !== '') {
                $html .= '<p>'.str_replace("\n", '<br>', e($part)).'</p>';
            }
        }

        return $html === '' ? null : $html;
    }

    /**
     * The due date as `Y-m-d` or null; the day itself is validated by CreateTask.
     *
     * @throws ValidationException field error `due_date`
     */
    private function day(mixed $dueDate): ?string
    {
        if ($dueDate === null || $dueDate === '') {
            return null;
        }

        if ($dueDate instanceof CarbonInterface) {
            return $dueDate->format('Y-m-d');
        }

        if (is_string($dueDate)) {
            return $dueDate;
        }

        throw ValidationException::withMessages(['due_date' => __('kokpit.tasks.errors.date_invalid')]);
    }

    /**
     * The follow-up of this incident, read again under a row lock. A non-UUID id or one of another incident is the same
     * field error on `entry`, so the answer is no oracle for foreign ids.
     *
     * @throws ValidationException
     */
    private function lockFollowUp(KnowledgeArticle $lockedHub, mixed $followUpId): IncidentFollowUp
    {
        $followUp = is_string($followUpId) && Str::isUuid($followUpId)
            ? IncidentFollowUp::query()
                ->where('incident_id', $lockedHub->getKey())
                ->whereKey($followUpId)
                ->lockForUpdate()
                ->first()
            : null;

        return $followUp ?? throw ValidationException::withMessages([
            'entry' => __('knowledge.incident_entries.errors.not_found'),
        ]);
    }

    /**
     * The task a follow-up is linked to, an archived one included.
     */
    private function linkedTask(string $taskId): Task
    {
        return Task::query()->withTrashed()->whereKey($taskId)->firstOrFail();
    }
}
