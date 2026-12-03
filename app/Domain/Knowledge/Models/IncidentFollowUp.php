<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Models;

use App\Domain\Knowledge\Enums\FollowUpStatus;
use App\Domain\Shared\Auth\DeniesPartners;
use App\Domain\Shared\Auth\PartnerIsolated;
use App\Domain\Shared\Models\KokpitModel;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One follow-up of an incident (INC-05, D-01, D-13, D-14): a title, details, a due date and a status of open, done or
 * cancelled, as real columns. It may be turned into a task: `task_id` is the link and `task_linked_at` the moment it
 * was made. A hard delete of the task row sets `task_id` to NULL in the database while `task_linked_at` stays, so the
 * follow-up still remembers that a task existed. An archived (soft-deleted) task keeps the link and is shown through
 * `withTrashed()`.
 *
 * Rows have no versions (D-02): the Actions of the hub edit and delete them in place and write one content-free
 * activity row on the hub. This is not a logging model and no row text is ever logged.
 *
 * Closed to Partners by DeniesPartners and the admin-only policy. Nothing is fillable: rows are written by `forceFill`
 * in the Actions only.
 *
 * @property string $id
 * @property string $incident_id
 * @property string $incident_kind
 * @property string $title
 * @property string|null $details
 * @property CarbonImmutable|null $due_date
 * @property FollowUpStatus $status
 * @property string|null $task_id
 * @property CarbonImmutable|null $task_linked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class IncidentFollowUp extends KokpitModel implements PartnerIsolated
{
    use DeniesPartners;

    /** The title limit of a task, which the follow-up title becomes when it is turned into one. */
    public const int MAX_TITLE_LENGTH = 255;

    public const int MAX_DETAILS_LENGTH = 5000;

    protected $table = 'incident_follow_ups';

    /**
     * @return BelongsTo<KnowledgeArticle, $this>
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(KnowledgeArticle::class, 'incident_id');
    }

    /**
     * The linked task, archived ones included, so a follow-up never loses sight of its task.
     *
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id')->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'immutable_date',
            'status' => FollowUpStatus::class,
            'task_linked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
