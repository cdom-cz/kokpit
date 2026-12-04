<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PDOException;

/**
 * Changes the metadata of an incident hub: the time it happened, the zone it was entered in, the severity, the status and
 * the affected system (INC-01; D-02, D-03, D-04, D-05; PD-4).
 *
 * The metadata is not part of the versioned description, so this class writes no version and never touches the title,
 * the body, the version number, the edit time or the number of the incident. Those stay the business of SaveArticle.
 * Only the five columns of {@see IncidentDetails::columns()} are written.
 *
 * Lock and refusals: the hub row is re-read through the scoped query of the incident kind with `lockForUpdate()` before
 * anything is written, so an archived hub (PD-4: the archived hub is read-only), a general article and a sub-page are
 * each a ModelNotFoundException and change nothing. The same lock is the first lock of AddIncidentPage and of the other
 * hub-level Actions, so they serialise per incident in one order and cannot deadlock.
 *
 * What is written: the five values are put on the locked row; when none differs from the stored ones nothing is saved
 * and nothing is logged (the method returns false). Otherwise the row is saved and the model's allowlist records the
 * changed time, zone, severity and status. The affected system is free text and is not in that allowlist, so a change of
 * it writes one explicit `incident_details_changed` activity row with the actor as causer that names the field only
 * (`fields`), never the text.
 *
 * The secret guard (21 WR-02): a changed affected system is scanned by IncidentEntryGuard like the text of an incident
 * row, before anything is saved; an unchanged stored value is not scanned. A Blocking finding refuses the whole change,
 * an Ambiguous one refuses it unless this one call passes `$acknowledge`. A refusal rolls back and writes nothing. An
 * acknowledged finding marks the hub sensitive (fail closed) and writes one `secret_acknowledged` activity row holding
 * the rule keys and the field name only. The MCP tool always passes false.
 *
 * Failure: a database failure inside the transaction surfaces only as ArticleWriteFailed with the SQLSTATE, as in
 * SaveArticle (the original message would carry the bound values).
 */
final class UpdateIncidentDetails
{
    public function __construct(private readonly IncidentEntryGuard $guard) {}

    /**
     * @param  bool  $acknowledge  passes the Ambiguous findings of a changed affected system for this one call
     * @return bool true when at least one value changed and was stored, false when the stored values were given
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException an archived article, a general article, a sub-page or an unknown one
     * @throws IncidentEntryGuardRefused a secret finding in a changed affected system
     * @throws ArticleWriteFailed
     */
    public function handle(User $actor, KnowledgeArticle $hub, IncidentDetails $details, bool $acknowledge = false): bool
    {
        Gate::forUser($actor)->authorize('update', $hub);

        try {
            $changed = DB::transaction(function () use ($actor, $hub, $details, $acknowledge): bool {
                // The scoped query: an archived article is a ModelNotFoundException, so is any kind but an incident.
                $locked = KnowledgeArticle::query()
                    ->where('kind', ArticleKind::Incident->value)
                    ->whereKey($hub->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                Gate::forUser($actor)->authorize('update', $locked);

                $locked->forceFill($details->columns());

                if (! $locked->isDirty()) {
                    return false;
                }

                $systemChanged = $locked->isDirty('affected_system');

                $rules = $systemChanged
                    ? $this->guard->check(['affected_system' => $details->affectedSystem], $acknowledge)
                    : [];

                if ($rules !== []) {
                    $locked->forceFill(['sensitive' => true]);
                }

                $locked->save();

                if ($systemChanged) {
                    activity()
                        ->useLog($locked->getMorphClass())
                        ->performedOn($locked)
                        ->causedBy($actor)
                        ->event('incident_details_changed')
                        ->withProperties(['fields' => ['affected_system']])
                        ->log('incident_details_changed');
                }

                if ($rules !== []) {
                    activity()
                        ->useLog($locked->getMorphClass())
                        ->performedOn($locked)
                        ->causedBy($actor)
                        ->event('secret_acknowledged')
                        ->withProperties(['rules' => $rules, 'fields' => ['affected_system']])
                        ->log('secret_acknowledged');
                }

                return true;
            });
        } catch (PDOException $e) {
            throw new ArticleWriteFailed((string) $e->getCode());
        }

        // The caller's instance shows the stored value, whatever it showed before.
        $hub->refresh();

        return $changed;
    }
}
