<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\ArchiveArticle;
use App\Domain\Knowledge\Actions\ChangeIncidentCauses;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\CauseState;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use Illuminate\Auth\Access\AuthorizationException;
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

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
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
