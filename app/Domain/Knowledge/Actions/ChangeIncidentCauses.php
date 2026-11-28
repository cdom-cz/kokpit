<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\Concerns\ChangesIncidentEntries;
use App\Domain\Knowledge\Enums\CauseState;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes and removes the causes of an incident: a state (hypothesis, confirmed, ruled out) and a text (INC-02;
 * D-01, D-02). A cause is edited and deleted in place with no version of its own. The shared path of
 * {@see ChangesIncidentEntries} holds the order, the hub lock, the foreign row refusal, the secret guard on the text
 * (PD-1) and the content-free activity row, entry type `cause`.
 */
final class ChangeIncidentCauses
{
    use ChangesIncidentEntries;

    private const string ENTRY = 'cause';

    public function __construct(private readonly IncidentEntryGuard $guard) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException a state or text that is refused
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws IncidentEntryGuardRefused
     * @throws ArticleWriteFailed
     */
    public function add(User $actor, KnowledgeArticle $hub, mixed $state, mixed $text, bool $acknowledge = false): IncidentCause
    {
        $this->authoriseEntryChange($actor, $hub);

        return $this->addEntry($actor, $hub, IncidentCause::class, self::ENTRY, $this->values($state, $text), ['text'], $acknowledge);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException a state or text that is refused, or a cause id that is not a cause of this incident
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws IncidentEntryGuardRefused
     * @throws ArticleWriteFailed
     */
    public function update(User $actor, KnowledgeArticle $hub, mixed $causeId, mixed $state, mixed $text, bool $acknowledge = false): IncidentCause
    {
        $this->authoriseEntryChange($actor, $hub);

        return $this->updateEntry($actor, $hub, IncidentCause::class, self::ENTRY, $causeId, $this->values($state, $text), ['text'], $acknowledge);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException a cause id that is not a cause of this incident
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws ArticleWriteFailed
     */
    public function remove(User $actor, KnowledgeArticle $hub, mixed $causeId): void
    {
        $this->authoriseEntryChange($actor, $hub);

        $this->removeEntry($actor, $hub, IncidentCause::class, self::ENTRY, $causeId);
    }

    /**
     * @return array{state: string, text: string}
     *
     * @throws ValidationException
     */
    private function values(mixed $state, mixed $text): array
    {
        $parsed = $state instanceof CauseState ? $state : (is_string($state) ? CauseState::tryFrom($state) : null);

        if ($parsed === null) {
            throw ValidationException::withMessages(['state' => __('knowledge.incident_entries.errors.state_invalid')]);
        }

        return [
            'state' => $parsed->value,
            'text' => (string) IncidentEntryText::clean($text, 'text', IncidentCause::MAX_TEXT_LENGTH),
        ];
    }
}
