<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\Concerns\ChangesIncidentEntries;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes and removes the actions taken during an incident: a text and, when it is known, the instant the action
 * was taken (stored in UTC) (INC-02; D-01, D-02). An action is edited and deleted in place with no version of its own.
 * The shared path of {@see ChangesIncidentEntries} holds the order, the hub lock, the foreign row refusal, the secret
 * guard on the text (PD-1) and the content-free activity row, entry type `action`.
 */
final class ChangeIncidentActions
{
    use ChangesIncidentEntries;

    private const string ENTRY = 'action';

    public function __construct(private readonly IncidentEntryGuard $guard) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException a text or time that is refused
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws IncidentEntryGuardRefused
     * @throws ArticleWriteFailed
     */
    public function add(User $actor, KnowledgeArticle $hub, mixed $text, mixed $takenAt = null, bool $acknowledge = false): IncidentAction
    {
        $this->authoriseEntryChange($actor, $hub);

        return $this->addEntry($actor, $hub, IncidentAction::class, self::ENTRY, $this->values($text, $takenAt), ['text'], $acknowledge);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException a text or time that is refused, or an action id that is not an action of this incident
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws IncidentEntryGuardRefused
     * @throws ArticleWriteFailed
     */
    public function update(User $actor, KnowledgeArticle $hub, mixed $actionId, mixed $text, mixed $takenAt = null, bool $acknowledge = false): IncidentAction
    {
        $this->authoriseEntryChange($actor, $hub);

        return $this->updateEntry($actor, $hub, IncidentAction::class, self::ENTRY, $actionId, $this->values($text, $takenAt), ['text'], $acknowledge);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException an action id that is not an action of this incident
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws ArticleWriteFailed
     */
    public function remove(User $actor, KnowledgeArticle $hub, mixed $actionId): void
    {
        $this->authoriseEntryChange($actor, $hub);

        $this->removeEntry($actor, $hub, IncidentAction::class, self::ENTRY, $actionId);
    }

    /**
     * @return array{text: string, taken_at: CarbonImmutable|null}
     *
     * @throws ValidationException
     */
    private function values(mixed $text, mixed $takenAt): array
    {
        return [
            'text' => IncidentEntryText::clean($text, 'text', IncidentAction::MAX_TEXT_LENGTH),
            'taken_at' => IncidentEntryText::time($takenAt, 'taken_at', false),
        ];
    }
}
