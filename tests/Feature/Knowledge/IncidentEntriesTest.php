<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\ArchiveArticle;
use App\Domain\Knowledge\Actions\ChangeIncidentActions;
use App\Domain\Knowledge\Actions\ChangeIncidentCauses;
use App\Domain\Knowledge\Actions\ChangeIncidentFollowUps;
use App\Domain\Knowledge\Actions\ChangeIncidentTimeline;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\CauseState;
use App\Domain\Knowledge\Enums\FollowUpStatus;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\SecretFixtures;

/*
 * The write path of the rows of an incident (INC-02; D-01, D-02; planning decisions PD-1 and PD-4): the causes, the
 * timeline entries, the actions taken and the follow-ups are added, changed and removed in place under the hub lock, with
 * one content-free activity row each, a foreign row id refused as not found and an archived hub read-only. Every text
 * is fictional; secret-shaped samples come only from SecretFixtures, assembled at runtime.
 * Helpers carry the prefix `incidentEntries`, because Pest loads every test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function incidentEntriesSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The stored hub row, archived ones included.
 */
function incidentEntriesHubRow(string $id): KnowledgeArticle
{
    return incidentEntriesSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The number of version rows of an article.
 */
function incidentEntriesVersionCount(string $id): int
{
    return incidentEntriesSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $id)->count());
}

/**
 * The keys of the activity rows of the hub now.
 *
 * @return list<string>
 */
function incidentEntriesActivityIds(string $id): array
{
    return incidentEntriesSystem(static fn (): array => Activity::query()
        ->where('subject_id', $id)
        ->pluck('id')
        ->map(static fn (mixed $key): string => (string) $key)
        ->all());
}

/**
 * The activity rows of the hub that were not there in the snapshot taken before, oldest first.
 *
 * @param  list<string>  $knownIds
 * @return list<Activity>
 */
function incidentEntriesNewActivity(string $id, array $knownIds): array
{
    return incidentEntriesSystem(static fn (): array => Activity::query()
        ->where('subject_id', $id)
        ->orderBy('created_at')
        ->orderBy('id')
        ->get()
        ->filter(static fn (Activity $row): bool => ! in_array((string) $row->getKey(), $knownIds, true))
        ->values()
        ->all());
}

/**
 * The stored activity rows as one JSON text, to search for content that must never be logged.
 *
 * @param  list<Activity>  $rows
 */
function incidentEntriesJson(array $rows): string
{
    return (string) json_encode(array_map(static fn (Activity $row): array => $row->getAttributes(), $rows));
}

/**
 * The properties of an activity row as an array.
 *
 * @return array<string, mixed>
 */
function incidentEntriesProperties(Activity $row): array
{
    return collect($row->properties)->all();
}

/**
 * The stored cause row.
 */
function incidentEntriesCauseRow(string $id): IncidentCause
{
    return incidentEntriesSystem(static fn (): IncidentCause => IncidentCause::query()->findOrFail($id));
}

/**
 * The number of cause rows of an incident.
 */
function incidentEntriesCauseCount(string $incidentId): int
{
    return incidentEntriesSystem(static fn (): int => IncidentCause::query()->where('incident_id', $incidentId)->count());
}

/**
 * The field keys of the ValidationException the callback raises, or null when it raises none.
 *
 * @return list<string>|null
 */
function incidentEntriesRefusedFields(Closure $callback): ?array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return null;
}

/**
 * The stored row of a model of the entry tables.
 *
 * @template T of \Illuminate\Database\Eloquent\Model
 *
 * @param  class-string<T>  $model
 * @return T
 */
function incidentEntriesRow(string $model, string $id): mixed
{
    return incidentEntriesSystem(static fn (): mixed => $model::query()->findOrFail($id));
}

/**
 * The number of rows of a model of the entry tables that belong to an incident.
 *
 * @param  class-string<Model>  $model
 */
function incidentEntriesCount(string $model, string $incidentId): int
{
    return incidentEntriesSystem(static fn (): int => $model::query()->where('incident_id', $incidentId)->count());
}

/**
 * The id of a new task made by the factory.
 */
function incidentEntriesTask(): string
{
    return incidentEntriesSystem(static fn (): string => (string) Task::factory()->create()->getKey());
}

/**
 * A follow-up with a task link, written the way plan 21-09 does: as the system, task link and its moment together.
 */
function incidentEntriesLinkedFollowUp(string $incidentId, string $taskId): IncidentFollowUp
{
    return incidentEntriesSystem(static function () use ($incidentId, $taskId): IncidentFollowUp {
        $row = new IncidentFollowUp;
        $row->forceFill([
            'incident_id' => $incidentId,
            'title' => 'Example linked follow-up',
            'details' => 'Example details of the linked follow-up',
            'status' => FollowUpStatus::Open->value,
            'task_id' => $taskId,
            'task_linked_at' => CarbonImmutable::parse('2026-11-20 09:00:00', 'UTC'),
        ])->save();

        return $row;
    });
}

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
    $this->timeline = app(ChangeIncidentTimeline::class);
    $this->actions = app(ChangeIncidentActions::class);
    $this->followUps = app(ChangeIncidentFollowUps::class);
    $this->causes = app(ChangeIncidentCauses::class);
    $this->hub = KnowledgeFixtures::incident(['title' => 'Entries probe title zq7', 'body_md' => 'Entries probe body zq7']);
});

it('adds a cause to the hub and writes one content-free activity row without touching the article', function (): void {
    $before = incidentEntriesHubRow($this->hub->id);
    $known = incidentEntriesActivityIds($this->hub->id);

    $cause = $this->causes->add($this->admin, $this->hub, 'hypothesis', 'Example cache layer served stale rows');

    $stored = incidentEntriesCauseRow($cause->id);
    $new = incidentEntriesNewActivity($this->hub->id, $known);
    $after = incidentEntriesHubRow($this->hub->id);

    expect($stored->incident_id)->toBe($this->hub->id)
        ->and($stored->incident_kind)->toBe('incident')
        ->and($stored->state)->toBe(CauseState::Hypothesis)
        ->and($stored->text)->toBe('Example cache layer served stale rows')
        ->and($new)->toHaveCount(1)
        ->and($new[0]->event)->toBe('incident_entry_added')
        ->and($new[0]->causer_id)->toBe($this->admin->getKey())
        ->and(incidentEntriesProperties($new[0]))->toEqual(['entry' => 'cause', 'entry_id' => $cause->id])
        ->and(incidentEntriesJson($new))->not->toContain('stale rows')
        ->and($after->version_no)->toBe($before->version_no)
        ->and($after->edited_at->format('Y-m-d H:i:s.u'))->toBe($before->edited_at->format('Y-m-d H:i:s.u'))
        ->and($after->title)->toBe('Entries probe title zq7')
        ->and($after->body_md)->toBe('Entries probe body zq7')
        ->and($after->sensitive)->toBeFalse()
        ->and(incidentEntriesVersionCount($this->hub->id))->toBe(1);
});

it('changes a cause in place with one activity row and writes nothing when the values are as stored', function (): void {
    $cause = $this->causes->add($this->admin, $this->hub, 'hypothesis', 'Example cache layer served stale rows');
    $known = incidentEntriesActivityIds($this->hub->id);

    $changed = $this->causes->update($this->admin, $this->hub, $cause->id, 'confirmed', 'Example cache layer confirmed as the cause');

    $stored = incidentEntriesCauseRow($cause->id);
    $new = incidentEntriesNewActivity($this->hub->id, $known);

    expect($changed->getKey())->toBe($cause->id)
        ->and($stored->state)->toBe(CauseState::Confirmed)
        ->and($stored->text)->toBe('Example cache layer confirmed as the cause')
        ->and(incidentEntriesCauseCount($this->hub->id))->toBe(1)
        ->and($new)->toHaveCount(1)
        ->and($new[0]->event)->toBe('incident_entry_changed')
        ->and(incidentEntriesProperties($new[0]))->toEqual(['entry' => 'cause', 'entry_id' => $cause->id])
        ->and(incidentEntriesJson($new))->not->toContain('confirmed as the cause');

    $known = incidentEntriesActivityIds($this->hub->id);

    // The stored values again, the text with spaces around it: nothing changes, nothing is logged.
    $this->causes->update($this->admin, $this->hub, $cause->id, CauseState::Confirmed, '  Example cache layer confirmed as the cause  ');

    expect(incidentEntriesNewActivity($this->hub->id, $known))->toBe([])
        ->and(incidentEntriesCauseRow($cause->id)->text)->toBe('Example cache layer confirmed as the cause');
});

it('removes a cause with one activity row that names the row and not its text', function (): void {
    $cause = $this->causes->add($this->admin, $this->hub, 'ruled_out', 'Example network partition probe zq7');
    $other = $this->causes->add($this->admin, $this->hub, 'hypothesis', 'Example second cause');
    $known = incidentEntriesActivityIds($this->hub->id);

    $this->causes->remove($this->admin, $this->hub, $cause->id);

    $new = incidentEntriesNewActivity($this->hub->id, $known);

    expect(incidentEntriesCauseCount($this->hub->id))->toBe(1)
        ->and(incidentEntriesSystem(static fn (): bool => IncidentCause::query()->whereKey($cause->id)->exists()))->toBeFalse()
        ->and(incidentEntriesCauseRow($other->id)->text)->toBe('Example second cause')
        ->and($new)->toHaveCount(1)
        ->and($new[0]->event)->toBe('incident_entry_removed')
        ->and(incidentEntriesProperties($new[0]))->toEqual(['entry' => 'cause', 'entry_id' => $cause->id])
        ->and(incidentEntriesJson($new))->not->toContain('network partition probe zq7');
});

it('refuses a cause id of another incident as not found and leaves the other incident alone', function (): void {
    $other = KnowledgeFixtures::incident(['title' => 'Example other incident']);
    $foreign = $this->causes->add($this->admin, $other, 'hypothesis', 'Example foreign cause');
    $known = incidentEntriesActivityIds($other->id);
    $knownOwn = incidentEntriesActivityIds($this->hub->id);

    $updated = incidentEntriesRefusedFields(fn () => $this->causes->update($this->admin, $this->hub, $foreign->id, 'confirmed', 'Example hijacked text'));
    $removed = incidentEntriesRefusedFields(fn () => $this->causes->remove($this->admin, $this->hub, $foreign->id));
    $garbage = incidentEntriesRefusedFields(fn () => $this->causes->remove($this->admin, $this->hub, 'not-a-uuid'));
    $array = incidentEntriesRefusedFields(fn () => $this->causes->update($this->admin, $this->hub, ['x'], 'confirmed', 'Example text'));

    $stored = incidentEntriesCauseRow($foreign->id);

    expect($updated)->toBe(['entry'])
        ->and($removed)->toBe(['entry'])
        ->and($garbage)->toBe(['entry'])
        ->and($array)->toBe(['entry'])
        ->and($stored->state)->toBe(CauseState::Hypothesis)
        ->and($stored->text)->toBe('Example foreign cause')
        ->and($stored->incident_id)->toBe($other->id)
        ->and(incidentEntriesNewActivity($other->id, $known))->toBe([])
        ->and(incidentEntriesNewActivity($this->hub->id, $knownOwn))->toBe([]);
});

it('refuses every change of an archived incident and leaves its causes as they were', function (): void {
    $cause = $this->causes->add($this->admin, $this->hub, 'hypothesis', 'Example cause before the archive');

    app(ArchiveArticle::class)->handle($this->admin, $this->hub);

    $known = incidentEntriesActivityIds($this->hub->id);

    expect(fn () => $this->causes->add($this->admin, $this->hub, 'hypothesis', 'Example late cause'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->causes->update($this->admin, $this->hub, $cause->id, 'confirmed', 'Example late change'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->causes->remove($this->admin, $this->hub, $cause->id))->toThrow(ModelNotFoundException::class)
        ->and(incidentEntriesCauseCount($this->hub->id))->toBe(1)
        ->and(incidentEntriesCauseRow($cause->id)->text)->toBe('Example cause before the archive')
        ->and(incidentEntriesNewActivity($this->hub->id, $known))->toBe([]);
});

it('refuses an article that is no incident hub', function (): void {
    $general = KnowledgeFixtures::article(['title' => 'Example general article']);

    expect(fn () => $this->causes->add($this->admin, $general, 'hypothesis', 'Example cause'))->toThrow(ModelNotFoundException::class)
        ->and(incidentEntriesSystem(static fn (): int => IncidentCause::query()->count()))->toBe(0)
        ->and($general->kind)->toBe(ArticleKind::General);
});

it('refuses a Partner and a user without a role before anything is read or written', function (): void {
    $cause = $this->causes->add($this->admin, $this->hub, 'hypothesis', 'Example cause of the admin');
    $known = incidentEntriesActivityIds($this->hub->id);

    $actors = [
        'partner' => Canary::partnerFor(Canary::twoClients()[0]),
        'roleless' => Canary::userWithoutRole(null),
    ];

    foreach ($actors as $actor) {
        expect(fn () => $this->causes->add($actor, $this->hub, 'hypothesis', 'Example text'))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->causes->update($actor, $this->hub, $cause->id, 'confirmed', 'Example text'))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->causes->remove($actor, $this->hub, $cause->id))->toThrow(AuthorizationException::class)
            // Not even the inputs are looked at: a bad state is no field error for a Partner.
            ->and(fn () => $this->causes->add($actor, $this->hub, 'suspected', ''))->toThrow(AuthorizationException::class);
    }

    expect(incidentEntriesCauseCount($this->hub->id))->toBe(1)
        ->and(incidentEntriesCauseRow($cause->id)->text)->toBe('Example cause of the admin')
        ->and(incidentEntriesNewActivity($this->hub->id, $known))->toBe([]);
});

it('refuses a state outside the three, a blank text, an over-long text and a NUL byte as field errors', function (): void {
    $cases = [
        'state suspected' => [['suspected', 'Example text'], 'state'],
        'state null' => [[null, 'Example text'], 'state'],
        'state array' => [[['hypothesis'], 'Example text'], 'state'],
        'blank text' => [['hypothesis', "  \n "], 'text'],
        'null text' => [['hypothesis', null], 'text'],
        'array text' => [['hypothesis', ['Example text']], 'text'],
        'text of 2001 characters' => [['hypothesis', str_repeat('a', 2001)], 'text'],
        'text of 2001 multibyte characters' => [['hypothesis', str_repeat('ž', 2001)], 'text'],
        'NUL byte inside' => [['hypothesis', "Example\0text"], 'text'],
        'NUL byte at the end' => [['hypothesis', "Example text\0"], 'text'],
    ];
    $known = incidentEntriesActivityIds($this->hub->id);

    foreach ($cases as $name => [$arguments, $field]) {
        expect(incidentEntriesRefusedFields(fn () => $this->causes->add($this->admin, $this->hub, ...$arguments)))->toBe([$field], $name);
    }

    expect(incidentEntriesCauseCount($this->hub->id))->toBe(0)
        ->and(incidentEntriesNewActivity($this->hub->id, $known))->toBe([]);

    // The limit itself is allowed, counted in characters.
    $this->causes->add($this->admin, $this->hub, 'hypothesis', str_repeat('ž', 2000));

    expect(incidentEntriesCauseCount($this->hub->id))->toBe(1);
});

it('refuses a bad value on a change of an existing cause and keeps the row', function (): void {
    $cause = $this->causes->add($this->admin, $this->hub, 'hypothesis', 'Example stable text');

    expect(incidentEntriesRefusedFields(fn () => $this->causes->update($this->admin, $this->hub, $cause->id, 'suspected', 'Example new text')))->toBe(['state'])
        ->and(incidentEntriesRefusedFields(fn () => $this->causes->update($this->admin, $this->hub, $cause->id, 'confirmed', '')))->toBe(['text'])
        ->and(incidentEntriesCauseRow($cause->id)->state)->toBe(CauseState::Hypothesis)
        ->and(incidentEntriesCauseRow($cause->id)->text)->toBe('Example stable text');
});

it('refuses a cause text with a Blocking secret whatever the acknowledgment and writes nothing', function (): void {
    $secret = SecretFixtures::stripeLiveSecret();
    $known = incidentEntriesActivityIds($this->hub->id);
    $caught = [];

    foreach ([false, true] as $acknowledge) {
        try {
            $this->causes->add($this->admin, $this->hub, 'hypothesis', 'Example note: '.$secret, $acknowledge);
        } catch (IncidentEntryGuardRefused $e) {
            $caught[] = $e;
        }
    }

    expect($caught)->toHaveCount(2)
        ->and($caught[0]->isAcknowledgeable())->toBeFalse()
        ->and(array_keys($caught[0]->findings))->toBe(['text'])
        ->and(incidentEntriesCauseCount($this->hub->id))->toBe(0)
        ->and(incidentEntriesHubRow($this->hub->id)->sensitive)->toBeFalse()
        ->and(incidentEntriesNewActivity($this->hub->id, $known))->toBe([]);

    foreach ($caught as $e) {
        foreach (SecretFixtures::needles($secret) as $needle) {
            expect($e->getMessage())->not->toContain($needle)
                ->and(print_r($e->findings, true))->not->toContain($needle);
        }
    }
});

it('stores a timeline entry with its instant in UTC and logs it by entry type and id only', function (): void {
    $known = incidentEntriesActivityIds($this->hub->id);

    $entry = $this->timeline->add($this->admin, $this->hub, '2026-11-27 13:05', 'Example alert fired on the dashboard');
    $second = $this->timeline->add($this->admin, $this->hub, CarbonImmutable::parse('2026-11-27 14:30', 'Europe/Prague'), 'Example on-call engineer acknowledged');

    $stored = incidentEntriesRow(IncidentTimelineEntry::class, $entry->id);
    $storedSecond = incidentEntriesRow(IncidentTimelineEntry::class, $second->id);
    $new = incidentEntriesNewActivity($this->hub->id, $known);

    expect($stored->occurred_at->format('Y-m-d H:i:s'))->toBe('2026-11-27 13:05:00')
        ->and($stored->text)->toBe('Example alert fired on the dashboard')
        ->and($storedSecond->occurred_at->format('Y-m-d H:i:s'))->toBe('2026-11-27 13:30:00')
        ->and($new)->toHaveCount(2)
        ->and(array_map(static fn (Activity $row): ?string => $row->event, $new))->toBe(['incident_entry_added', 'incident_entry_added'])
        ->and(incidentEntriesProperties($new[0]))->toEqual(['entry' => 'timeline', 'entry_id' => $entry->id])
        ->and(incidentEntriesProperties($new[1]))->toEqual(['entry' => 'timeline', 'entry_id' => $second->id])
        ->and(incidentEntriesJson($new))->not->toContain('dashboard')
        ->and(incidentEntriesVersionCount($this->hub->id))->toBe(1);
});

it('changes and removes a timeline entry in place', function (): void {
    $entry = $this->timeline->add($this->admin, $this->hub, '2026-11-27 13:05', 'Example alert fired');
    $known = incidentEntriesActivityIds($this->hub->id);

    $this->timeline->update($this->admin, $this->hub, $entry->id, '2026-11-27 13:10', 'Example alert fired');

    $changed = incidentEntriesNewActivity($this->hub->id, $known);

    expect(incidentEntriesRow(IncidentTimelineEntry::class, $entry->id)->occurred_at->format('Y-m-d H:i'))->toBe('2026-11-27 13:10')
        ->and($changed)->toHaveCount(1)
        ->and($changed[0]->event)->toBe('incident_entry_changed');

    // The same values again, in the other accepted spelling of the instant: nothing is written.
    $known = incidentEntriesActivityIds($this->hub->id);
    $this->timeline->update($this->admin, $this->hub, $entry->id, '2026-11-27 13:10:00', 'Example alert fired');

    expect(incidentEntriesNewActivity($this->hub->id, $known))->toBe([]);

    $this->timeline->remove($this->admin, $this->hub, $entry->id);

    $removed = incidentEntriesNewActivity($this->hub->id, $known);

    expect(incidentEntriesCount(IncidentTimelineEntry::class, $this->hub->id))->toBe(0)
        ->and($removed)->toHaveCount(1)
        ->and($removed[0]->event)->toBe('incident_entry_removed')
        ->and(incidentEntriesProperties($removed[0]))->toEqual(['entry' => 'timeline', 'entry_id' => $entry->id]);
});

it('refuses a timeline entry without a time, with an unreal time or with a bad text as field errors', function (): void {
    $cases = [
        'no time' => [[null, 'Example text'], 'occurred_at'],
        'blank time' => [['  ', 'Example text'], 'occurred_at'],
        'unreal day' => [['2026-02-30 10:00', 'Example text'], 'occurred_at'],
        'words' => [['yesterday', 'Example text'], 'occurred_at'],
        'a boolean' => [[true, 'Example text'], 'occurred_at'],
        'blank text' => [['2026-11-27 13:05', ' '], 'text'],
        'text of 2001 characters' => [['2026-11-27 13:05', str_repeat('a', 2001)], 'text'],
        'NUL byte' => [['2026-11-27 13:05', "Example\0text"], 'text'],
    ];

    foreach ($cases as $name => [$arguments, $field]) {
        expect(incidentEntriesRefusedFields(fn () => $this->timeline->add($this->admin, $this->hub, ...$arguments)))->toBe([$field], $name);
    }

    expect(incidentEntriesCount(IncidentTimelineEntry::class, $this->hub->id))->toBe(0);
});

it('stores an action with an optional instant and clears it again on a change', function (): void {
    $plain = $this->actions->add($this->admin, $this->hub, 'Example rolled back the release');
    $timed = $this->actions->add($this->admin, $this->hub, 'Example restarted the worker', '2026-11-27 13:40');

    expect(incidentEntriesRow(IncidentAction::class, $plain->id)->taken_at)->toBeNull()
        ->and(incidentEntriesRow(IncidentAction::class, $timed->id)->taken_at?->format('Y-m-d H:i'))->toBe('2026-11-27 13:40');

    $known = incidentEntriesActivityIds($this->hub->id);

    $this->actions->update($this->admin, $this->hub, $timed->id, 'Example restarted the worker', null);

    $changed = incidentEntriesNewActivity($this->hub->id, $known);

    expect(incidentEntriesRow(IncidentAction::class, $timed->id)->taken_at)->toBeNull()
        ->and($changed)->toHaveCount(1)
        ->and(incidentEntriesProperties($changed[0]))->toEqual(['entry' => 'action', 'entry_id' => $timed->id]);

    $this->actions->remove($this->admin, $this->hub, $plain->id);

    expect(incidentEntriesCount(IncidentAction::class, $this->hub->id))->toBe(1)
        ->and(incidentEntriesJson(incidentEntriesNewActivity($this->hub->id, $known)))->not->toContain('rolled back')
        ->and(incidentEntriesProperties(incidentEntriesNewActivity($this->hub->id, $known)[1]))->toEqual(['entry' => 'action', 'entry_id' => $plain->id]);
});

it('refuses an action with a blank text or an unreal instant as field errors', function (): void {
    expect(incidentEntriesRefusedFields(fn () => $this->actions->add($this->admin, $this->hub, '')))->toBe(['text'])
        ->and(incidentEntriesRefusedFields(fn () => $this->actions->add($this->admin, $this->hub, 'Example text', '2026-13-01 10:00')))->toBe(['taken_at'])
        ->and(incidentEntriesRefusedFields(fn () => $this->actions->add($this->admin, $this->hub, str_repeat('a', 2001))))->toBe(['text'])
        ->and(incidentEntriesCount(IncidentAction::class, $this->hub->id))->toBe(0);
});

it('stores a follow-up with title, details, due date and status, open by default', function (): void {
    $known = incidentEntriesActivityIds($this->hub->id);

    $row = $this->followUps->add($this->admin, $this->hub, 'Example add an alert', 'Example details of the alert', '2026-12-15');
    $done = $this->followUps->add($this->admin, $this->hub, 'Example update the runbook', null, null, 'done');

    $stored = incidentEntriesRow(IncidentFollowUp::class, $row->id);
    $storedDone = incidentEntriesRow(IncidentFollowUp::class, $done->id);
    $new = incidentEntriesNewActivity($this->hub->id, $known);

    expect($stored->title)->toBe('Example add an alert')
        ->and($stored->details)->toBe('Example details of the alert')
        ->and($stored->due_date?->format('Y-m-d'))->toBe('2026-12-15')
        ->and($stored->status)->toBe(FollowUpStatus::Open)
        ->and($stored->task_id)->toBeNull()
        ->and($stored->task_linked_at)->toBeNull()
        ->and($storedDone->details)->toBeNull()
        ->and($storedDone->due_date)->toBeNull()
        ->and($storedDone->status)->toBe(FollowUpStatus::Done)
        ->and($new)->toHaveCount(2)
        ->and(incidentEntriesProperties($new[0]))->toEqual(['entry' => 'follow_up', 'entry_id' => $row->id])
        ->and(incidentEntriesJson($new))->not->toContain('alert')
        ->and(incidentEntriesJson($new))->not->toContain('runbook');
});

it('changes the status of a follow-up alone with one activity row', function (): void {
    $row = $this->followUps->add($this->admin, $this->hub, 'Example add an alert', 'Example details', '2026-12-15');
    $known = incidentEntriesActivityIds($this->hub->id);

    $this->followUps->update($this->admin, $this->hub, $row->id, 'Example add an alert', 'Example details', '2026-12-15', FollowUpStatus::Cancelled);

    $changed = incidentEntriesNewActivity($this->hub->id, $known);
    $stored = incidentEntriesRow(IncidentFollowUp::class, $row->id);

    expect($stored->status)->toBe(FollowUpStatus::Cancelled)
        ->and($stored->title)->toBe('Example add an alert')
        ->and($stored->due_date?->format('Y-m-d'))->toBe('2026-12-15')
        ->and($changed)->toHaveCount(1)
        ->and($changed[0]->event)->toBe('incident_entry_changed')
        ->and(incidentEntriesProperties($changed[0]))->toEqual(['entry' => 'follow_up', 'entry_id' => $row->id]);

    // The stored values again: nothing is written, nothing is logged.
    $known = incidentEntriesActivityIds($this->hub->id);
    $this->followUps->update($this->admin, $this->hub, $row->id, 'Example add an alert', 'Example details', '2026-12-15', 'cancelled');

    expect(incidentEntriesNewActivity($this->hub->id, $known))->toBe([]);
});

it('refuses a bad status, title, details or due date of a follow-up as field errors', function (): void {
    $cases = [
        'status later' => [['Example title', null, null, 'later'], 'status'],
        'status array' => [['Example title', null, null, ['open']], 'status'],
        'blank title' => [['  ', null, null, 'open'], 'title'],
        'title of 256 characters' => [[str_repeat('a', 256), null, null, 'open'], 'title'],
        'details of 5001 characters' => [['Example title', str_repeat('a', 5001), null, 'open'], 'details'],
        'details with a NUL byte' => [['Example title', "Example\0details", null, 'open'], 'details'],
        'due date 2026-02-30' => [['Example title', null, '2026-02-30', 'open'], 'due_date'],
        'due date in words' => [['Example title', null, 'next week', 'open'], 'due_date'],
        'due date with a time' => [['Example title', null, '2026-12-01 10:00', 'open'], 'due_date'],
    ];

    foreach ($cases as $name => [$arguments, $field]) {
        expect(incidentEntriesRefusedFields(fn () => $this->followUps->add($this->admin, $this->hub, ...$arguments)))->toBe([$field], $name);
    }

    expect(incidentEntriesCount(IncidentFollowUp::class, $this->hub->id))->toBe(0);

    // The limits themselves are allowed.
    $this->followUps->add($this->admin, $this->hub, str_repeat('a', 255), str_repeat('b', 5000), '2026-12-31', 'open');

    expect(incidentEntriesCount(IncidentFollowUp::class, $this->hub->id))->toBe(1);
});

it('never changes the task link of a follow-up and keeps the task when the follow-up is removed', function (): void {
    $taskId = incidentEntriesTask();
    $row = incidentEntriesLinkedFollowUp($this->hub->id, $taskId);

    $this->followUps->update($this->admin, $this->hub, $row->id, 'Example renamed follow-up', null, '2026-12-20', 'done');

    $stored = incidentEntriesRow(IncidentFollowUp::class, $row->id);

    expect($stored->title)->toBe('Example renamed follow-up')
        ->and($stored->details)->toBeNull()
        ->and($stored->status)->toBe(FollowUpStatus::Done)
        ->and($stored->task_id)->toBe($taskId)
        ->and($stored->task_linked_at?->format('Y-m-d H:i:s'))->toBe('2026-11-20 09:00:00');

    $this->followUps->remove($this->admin, $this->hub, $row->id);

    expect(incidentEntriesCount(IncidentFollowUp::class, $this->hub->id))->toBe(0)
        ->and(incidentEntriesSystem(static fn (): bool => Task::query()->whereKey($taskId)->exists()))->toBeTrue();
});

it('refuses a foreign row id and an archived incident for the timeline, the actions and the follow-ups too', function (): void {
    $other = KnowledgeFixtures::incident(['title' => 'Example other incident']);
    $foreignEntry = $this->timeline->add($this->admin, $other, '2026-11-27 13:05', 'Example foreign entry');
    $foreignAction = $this->actions->add($this->admin, $other, 'Example foreign action');
    $foreignFollowUp = $this->followUps->add($this->admin, $other, 'Example foreign follow-up', null, null);
    $ownEntry = $this->timeline->add($this->admin, $this->hub, '2026-11-27 13:05', 'Example own entry');
    $ownAction = $this->actions->add($this->admin, $this->hub, 'Example own action');
    $ownFollowUp = $this->followUps->add($this->admin, $this->hub, 'Example own follow-up', null, null);
    $known = incidentEntriesActivityIds($other->id);

    expect(incidentEntriesRefusedFields(fn () => $this->timeline->update($this->admin, $this->hub, $foreignEntry->id, '2026-11-27 13:06', 'Example hijacked')))->toBe(['entry'])
        ->and(incidentEntriesRefusedFields(fn () => $this->timeline->remove($this->admin, $this->hub, $foreignEntry->id)))->toBe(['entry'])
        ->and(incidentEntriesRefusedFields(fn () => $this->actions->update($this->admin, $this->hub, $foreignAction->id, 'Example hijacked')))->toBe(['entry'])
        ->and(incidentEntriesRefusedFields(fn () => $this->actions->remove($this->admin, $this->hub, $foreignAction->id)))->toBe(['entry'])
        ->and(incidentEntriesRefusedFields(fn () => $this->followUps->update($this->admin, $this->hub, $foreignFollowUp->id, 'Example hijacked', null, null, 'done')))->toBe(['entry'])
        ->and(incidentEntriesRefusedFields(fn () => $this->followUps->remove($this->admin, $this->hub, $foreignFollowUp->id)))->toBe(['entry'])
        // A row id of one type is no row of another type.
        ->and(incidentEntriesRefusedFields(fn () => $this->actions->remove($this->admin, $this->hub, $ownEntry->id)))->toBe(['entry'])
        ->and(incidentEntriesRow(IncidentTimelineEntry::class, $foreignEntry->id)->text)->toBe('Example foreign entry')
        ->and(incidentEntriesRow(IncidentAction::class, $foreignAction->id)->text)->toBe('Example foreign action')
        ->and(incidentEntriesRow(IncidentFollowUp::class, $foreignFollowUp->id)->title)->toBe('Example foreign follow-up')
        ->and(incidentEntriesNewActivity($other->id, $known))->toBe([]);

    app(ArchiveArticle::class)->handle($this->admin, $this->hub);

    $knownOwn = incidentEntriesActivityIds($this->hub->id);

    expect(fn () => $this->timeline->add($this->admin, $this->hub, '2026-11-27 13:05', 'Example late'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->timeline->update($this->admin, $this->hub, $ownEntry->id, '2026-11-27 13:05', 'Example late'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->timeline->remove($this->admin, $this->hub, $ownEntry->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->actions->add($this->admin, $this->hub, 'Example late'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->actions->update($this->admin, $this->hub, $ownAction->id, 'Example late'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->actions->remove($this->admin, $this->hub, $ownAction->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->followUps->add($this->admin, $this->hub, 'Example late', null, null))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->followUps->update($this->admin, $this->hub, $ownFollowUp->id, 'Example late', null, null, 'done'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->followUps->remove($this->admin, $this->hub, $ownFollowUp->id))->toThrow(ModelNotFoundException::class)
        ->and(incidentEntriesCount(IncidentTimelineEntry::class, $this->hub->id))->toBe(1)
        ->and(incidentEntriesCount(IncidentAction::class, $this->hub->id))->toBe(1)
        ->and(incidentEntriesCount(IncidentFollowUp::class, $this->hub->id))->toBe(1)
        ->and(incidentEntriesNewActivity($this->hub->id, $knownOwn))->toBe([]);
});

it('refuses a Partner on the timeline, the actions and the follow-ups', function (): void {
    $entry = $this->timeline->add($this->admin, $this->hub, '2026-11-27 13:05', 'Example entry');
    $action = $this->actions->add($this->admin, $this->hub, 'Example action');
    $followUp = $this->followUps->add($this->admin, $this->hub, 'Example follow-up', null, null);
    $known = incidentEntriesActivityIds($this->hub->id);
    $partner = Canary::partnerFor(Canary::twoClients()[0]);

    expect(fn () => $this->timeline->add($partner, $this->hub, '2026-11-27 13:05', 'Example text'))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->timeline->update($partner, $this->hub, $entry->id, '2026-11-27 13:05', 'Example text'))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->timeline->remove($partner, $this->hub, $entry->id))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->actions->add($partner, $this->hub, 'Example text'))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->actions->update($partner, $this->hub, $action->id, 'Example text'))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->actions->remove($partner, $this->hub, $action->id))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->followUps->add($partner, $this->hub, 'Example text', null, null))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->followUps->update($partner, $this->hub, $followUp->id, 'Example text', null, null, 'done'))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->followUps->remove($partner, $this->hub, $followUp->id))->toThrow(AuthorizationException::class)
        ->and(incidentEntriesRow(IncidentFollowUp::class, $followUp->id)->title)->toBe('Example follow-up')
        ->and(incidentEntriesNewActivity($this->hub->id, $known))->toBe([]);
});
