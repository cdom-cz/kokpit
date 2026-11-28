<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\Concerns\ChangesIncidentEntries;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes and removes the timeline entries of an incident: an instant (stored in UTC) and what happened then
 * (INC-02; D-01, D-02). An entry is edited and deleted in place with no version of its own. The shared path of
 * {@see ChangesIncidentEntries} holds the order, the hub lock, the foreign row refusal, the secret guard on the text
 * (PD-1) and the content-free activity row, entry type `timeline`.
 */
final class ChangeIncidentTimeline
{
    use ChangesIncidentEntries;

    private const string ENTRY = 'timeline';

    public function __construct(private readonly IncidentEntryGuard $guard) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException a time or text that is refused
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws IncidentEntryGuardRefused
     * @throws ArticleWriteFailed
     */
    public function add(User $actor, KnowledgeArticle $hub, mixed $occurredAt, mixed $text, bool $acknowledge = false): IncidentTimelineEntry
    {
        $this->authoriseEntryChange($actor, $hub);

        return $this->addEntry($actor, $hub, IncidentTimelineEntry::class, self::ENTRY, $this->values($occurredAt, $text), ['text'], $acknowledge);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException a time or text that is refused, or an entry id that is not an entry of this incident
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws IncidentEntryGuardRefused
     * @throws ArticleWriteFailed
     */
    public function update(User $actor, KnowledgeArticle $hub, mixed $entryId, mixed $occurredAt, mixed $text, bool $acknowledge = false): IncidentTimelineEntry
    {
        $this->authoriseEntryChange($actor, $hub);

        return $this->updateEntry($actor, $hub, IncidentTimelineEntry::class, self::ENTRY, $entryId, $this->values($occurredAt, $text), ['text'], $acknowledge);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException an entry id that is not an entry of this incident
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws ArticleWriteFailed
     */
    public function remove(User $actor, KnowledgeArticle $hub, mixed $entryId): void
    {
        $this->authoriseEntryChange($actor, $hub);

        $this->removeEntry($actor, $hub, IncidentTimelineEntry::class, self::ENTRY, $entryId);
    }

    /**
     * @return array{occurred_at: CarbonImmutable, text: string}
     *
     * @throws ValidationException
     */
    private function values(mixed $occurredAt, mixed $text): array
    {
        return [
            'occurred_at' => IncidentEntryText::time($occurredAt, 'occurred_at', true),
            'text' => IncidentEntryText::clean($text, 'text', IncidentTimelineEntry::MAX_TEXT_LENGTH),
        ];
    }
}
