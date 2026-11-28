<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\Concerns\ChangesIncidentEntries;
use App\Domain\Knowledge\Enums\FollowUpStatus;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes and removes the follow-ups of an incident: a title, details, a due date and a status of open, done or
 * cancelled (INC-02, INC-05; D-01, D-02; planning decision PD-4). A follow-up is edited and deleted in place with no
 * version of its own. The shared path of {@see ChangesIncidentEntries} holds the order, the hub lock, the foreign row
 * refusal, the secret guard on the title and the details (PD-1) and the content-free activity row, entry type
 * `follow_up`.
 *
 * The link to a task belongs to CreateTaskFromFollowUp alone (plan 21-09): this class never writes the task link or the
 * moment it was made, and removing a follow-up keeps the task it was turned into (D-13: no synchronisation, the task
 * is a copy made once).
 */
final class ChangeIncidentFollowUps
{
    use ChangesIncidentEntries;

    private const string ENTRY = 'follow_up';

    public function __construct(private readonly IncidentEntryGuard $guard) {}

    /**
     * @param  mixed  $status  a FollowUpStatus or its value; null means open
     *
     * @throws AuthorizationException
     * @throws ValidationException a title, details, due date or status that is refused
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws IncidentEntryGuardRefused
     * @throws ArticleWriteFailed
     */
    public function add(User $actor, KnowledgeArticle $hub, mixed $title, mixed $details, mixed $dueDate, mixed $status = null, bool $acknowledge = false): IncidentFollowUp
    {
        $this->authoriseEntryChange($actor, $hub);

        return $this->addEntry($actor, $hub, IncidentFollowUp::class, self::ENTRY, $this->values($title, $details, $dueDate, $status ?? FollowUpStatus::Open), ['title', 'details'], $acknowledge);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException a field that is refused, or a follow-up id that is not a follow-up of this incident
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws IncidentEntryGuardRefused
     * @throws ArticleWriteFailed
     */
    public function update(User $actor, KnowledgeArticle $hub, mixed $followUpId, mixed $title, mixed $details, mixed $dueDate, mixed $status, bool $acknowledge = false): IncidentFollowUp
    {
        $this->authoriseEntryChange($actor, $hub);

        return $this->updateEntry($actor, $hub, IncidentFollowUp::class, self::ENTRY, $followUpId, $this->values($title, $details, $dueDate, $status), ['title', 'details'], $acknowledge);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException a follow-up id that is not a follow-up of this incident
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws ArticleWriteFailed
     */
    public function remove(User $actor, KnowledgeArticle $hub, mixed $followUpId): void
    {
        $this->authoriseEntryChange($actor, $hub);

        $this->removeEntry($actor, $hub, IncidentFollowUp::class, self::ENTRY, $followUpId);
    }

    /**
     * @return array{title: string, details: string|null, due_date: string|null, status: string}
     *
     * @throws ValidationException
     */
    private function values(mixed $title, mixed $details, mixed $dueDate, mixed $status): array
    {
        $parsed = $status instanceof FollowUpStatus ? $status : (is_string($status) ? FollowUpStatus::tryFrom($status) : null);

        return [
            'title' => IncidentEntryText::clean($title, 'title', IncidentFollowUp::MAX_TITLE_LENGTH),
            'details' => IncidentEntryText::clean($details, 'details', IncidentFollowUp::MAX_DETAILS_LENGTH, false),
            'due_date' => IncidentEntryText::day($dueDate, 'due_date'),
            'status' => ($parsed ?? throw ValidationException::withMessages(['status' => __('knowledge.incident_entries.errors.state_invalid')]))->value,
        ];
    }
}
