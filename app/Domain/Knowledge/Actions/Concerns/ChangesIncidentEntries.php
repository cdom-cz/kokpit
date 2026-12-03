<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Actions\Concerns;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\IncidentEntryGuard;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * The shared write path of the rows of an incident: causes, timeline entries, actions taken and follow-ups (INC-02;
 * D-01, D-02; planning decisions PD-1 and PD-4; R-21-08-4, R-21-08-5). A using class has an `IncidentEntryGuard` in a
 * `$guard` property and cleans its own inputs before it calls the three methods below.
 *
 * The order of every change is fixed: authorise `update` on the hub, clean the inputs, then in one transaction lock the
 * hub (an archived hub, or a hub of another kind, is a ModelNotFoundException), lock the row for an update and a remove
 * (a row of another incident is a field error, never touched), return the row unchanged with no scan, write or
 * activity when nothing changed, scan only the text fields whose value changed (all of them on an add), write the row by
 * `forceFill`, record an acknowledgment and write one activity row.
 *
 * Rows have no versions of their own (D-02): a change writes no article version and moves no version number, edit time,
 * title or body of the hub. The one hub column written is `sensitive`, and only by an acknowledged ambiguous finding.
 *
 * What is logged: one activity row on the hub per change, naming the event, the entry type and the row id, never any
 * row text. An acknowledgment adds one `secret_acknowledged` row with the rule keys, the entry type and the row id.
 *
 * Failure: a database failure inside the transaction surfaces only as ArticleWriteFailed with the SQLSTATE (the message
 * of the original carries the bound row text). Every other exception passes through unchanged.
 */
trait ChangesIncidentEntries
{
    /**
     * @throws AuthorizationException
     */
    private function authoriseEntryChange(User $actor, KnowledgeArticle $hub): void
    {
        Gate::forUser($actor)->authorize('update', $hub);
    }

    /**
     * Writes a new row of the hub.
     *
     * @template TRow of Model
     *
     * @param  class-string<TRow>  $model
     * @param  array<string, mixed>  $values  the cleaned column values, enums as their stored values
     * @param  list<string>  $scanned  the names of the text columns the secret guard scans
     * @return TRow
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException an archived or unknown incident
     * @throws IncidentEntryGuardRefused
     * @throws ArticleWriteFailed
     */
    private function addEntry(User $actor, KnowledgeArticle $hub, string $model, string $entry, array $values, array $scanned, bool $acknowledge): Model
    {
        return $this->inEntryTransaction(function () use ($actor, $hub, $model, $entry, $values, $scanned, $acknowledge): Model {
            $locked = $this->lockHub($hub);

            Gate::forUser($actor)->authorize('update', $locked);

            $rules = $this->guard->check($this->scannedFields($values, $scanned), $acknowledge);

            $row = new $model;
            $row->forceFill([...$values, 'incident_id' => $locked->getKey()])->save();

            $this->acknowledge($locked, $actor, $rules, $entry, (string) $row->getKey());
            $this->logEntry($locked, $actor, 'incident_entry_added', $entry, (string) $row->getKey());

            return $row;
        });
    }

    /**
     * Changes a row of the hub in place. A change that leaves every column as stored writes and logs nothing.
     *
     * @template TRow of Model
     *
     * @param  class-string<TRow>  $model
     * @param  array<string, mixed>  $values
     * @param  list<string>  $scanned
     * @return TRow
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws ValidationException a row id that is not a row of this incident
     * @throws IncidentEntryGuardRefused
     * @throws ArticleWriteFailed
     */
    private function updateEntry(User $actor, KnowledgeArticle $hub, string $model, string $entry, mixed $entryId, array $values, array $scanned, bool $acknowledge): Model
    {
        return $this->inEntryTransaction(function () use ($actor, $hub, $model, $entry, $entryId, $values, $scanned, $acknowledge): Model {
            $locked = $this->lockHub($hub);

            Gate::forUser($actor)->authorize('update', $locked);

            $row = $this->lockEntry($model, $locked, $entryId);
            $row->forceFill($values);
            $changed = array_keys($row->getDirty());

            if ($changed === []) {
                return $row;
            }

            $rules = $this->guard->check($this->scannedFields($values, array_values(array_intersect($scanned, $changed))), $acknowledge);

            $row->save();

            $this->acknowledge($locked, $actor, $rules, $entry, (string) $row->getKey());
            $this->logEntry($locked, $actor, 'incident_entry_changed', $entry, (string) $row->getKey());

            return $row;
        });
    }

    /**
     * Deletes a row of the hub. The row text is not scanned and not logged.
     *
     * @param  class-string<Model>  $model
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws ValidationException a row id that is not a row of this incident
     * @throws ArticleWriteFailed
     */
    private function removeEntry(User $actor, KnowledgeArticle $hub, string $model, string $entry, mixed $entryId): void
    {
        $this->inEntryTransaction(function () use ($actor, $hub, $model, $entry, $entryId): null {
            $locked = $this->lockHub($hub);

            Gate::forUser($actor)->authorize('update', $locked);

            $row = $this->lockEntry($model, $locked, $entryId);
            $id = (string) $row->getKey();
            $row->delete();

            $this->logEntry($locked, $actor, 'incident_entry_removed', $entry, $id);

            return null;
        });
    }

    /**
     * The hub re-read under a row lock through the scoped query of the incident kind: an archived hub and a hub of
     * another kind are a ModelNotFoundException, never written (planning decision PD-4).
     *
     * @throws ModelNotFoundException
     */
    private function lockHub(KnowledgeArticle $hub): KnowledgeArticle
    {
        return KnowledgeArticle::query()
            ->where('kind', ArticleKind::Incident->value)
            ->whereKey($hub->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * The row re-read under a row lock and restricted to the locked incident, so a row id of another incident is not
     * found whatever the caller sent (the IDOR guard, T-21-22). A value that is no UUID never reaches the database.
     *
     * @template TRow of Model
     *
     * @param  class-string<TRow>  $model
     * @return TRow
     *
     * @throws ValidationException
     */
    private function lockEntry(string $model, KnowledgeArticle $locked, mixed $entryId): Model
    {
        $row = is_string($entryId) && Str::isUuid($entryId)
            ? $model::query()->where('incident_id', $locked->getKey())->whereKey($entryId)->lockForUpdate()->first()
            : null;

        if ($row === null) {
            throw ValidationException::withMessages(['entry' => __('knowledge.incident_entries.errors.not_found')]);
        }

        return $row;
    }

    /**
     * The acknowledgment of an Ambiguous finding: the locked hub becomes sensitive (fail closed, D-04 of the body path)
     * and one `secret_acknowledged` row on the hub holds the rule keys, the entry type and the row id, never any text.
     *
     * @param  list<string>  $rules
     */
    private function acknowledge(KnowledgeArticle $locked, User $actor, array $rules, string $entry, string $entryId): void
    {
        if ($rules === []) {
            return;
        }

        $locked->forceFill(['sensitive' => true])->save();

        activity()
            ->useLog($locked->getMorphClass())
            ->performedOn($locked)
            ->causedBy($actor)
            ->event('secret_acknowledged')
            ->withProperties(['rules' => $rules, 'entry' => $entry, 'entry_id' => $entryId])
            ->log('secret_acknowledged');
    }

    /**
     * The one audit row of a change: the event, the entry type and the row id on the hub. No row text, ever (D-02).
     */
    private function logEntry(KnowledgeArticle $locked, User $actor, string $event, string $entry, string $entryId): void
    {
        activity()
            ->useLog($locked->getMorphClass())
            ->performedOn($locked)
            ->causedBy($actor)
            ->event($event)
            ->withProperties(['entry' => $entry, 'entry_id' => $entryId])
            ->log($event);
    }

    /**
     * Runs the writes in one transaction. A database failure leaves as ArticleWriteFailed, never with the original
     * message: the catch sits around the transaction call, so the rollback has already happened, and the original is
     * not passed on (its message holds the bound row text).
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    private function inEntryTransaction(Closure $callback): mixed
    {
        try {
            return DB::transaction($callback);
        } catch (PDOException $e) {
            throw new ArticleWriteFailed((string) $e->getCode());
        }
    }

    /**
     * The values of the named text columns as the strings the guard scans.
     *
     * @param  array<string, mixed>  $values
     * @param  list<string>  $columns
     * @return array<string, string|null>
     */
    private function scannedFields(array $values, array $columns): array
    {
        $fields = [];

        foreach ($columns as $column) {
            $value = $values[$column] ?? null;
            $fields[$column] = is_string($value) ? $value : null;
        }

        return $fields;
    }
}
