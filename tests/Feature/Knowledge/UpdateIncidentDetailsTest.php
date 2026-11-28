<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Actions\UpdateIncidentDetails;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * Changing the metadata of an incident hub (INC-01; D-02, D-03, D-04, D-05; PD-4): the time, the zone, the severity,
 * the status and the affected system change without a version, without moving the edit time and without touching the
 * number, the title or the body. The history holds the change but never the free text of the affected system. An
 * archived incident, a general article and a sub-page are refused. Every title, body and system is fictional. Helpers
 * carry the prefix `updateIncidentDetails`, because Pest loads every test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function updateIncidentDetailsSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The stored article row, archived ones included.
 */
function updateIncidentDetailsRow(string $id): KnowledgeArticle
{
    return updateIncidentDetailsSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The number of version rows of an article.
 */
function updateIncidentDetailsVersionCount(string $id): int
{
    return updateIncidentDetailsSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $id)->count());
}

/**
 * The keys of the activity rows of the article now.
 *
 * @return list<string>
 */
function updateIncidentDetailsActivityIds(string $id): array
{
    return updateIncidentDetailsSystem(static fn (): array => Activity::query()
        ->where('subject_id', $id)
        ->pluck('id')
        ->map(static fn (mixed $key): string => (string) $key)
        ->all());
}

/**
 * The activity rows of the article that were not there in the snapshot taken before, oldest first.
 *
 * @param  list<string>  $knownIds
 * @return list<Activity>
 */
function updateIncidentDetailsNewActivity(string $id, array $knownIds): array
{
    return updateIncidentDetailsSystem(static fn (): array => Activity::query()
        ->where('subject_id', $id)
        ->whereNotIn('id', $knownIds)
        ->orderBy('created_at')
        ->orderBy('id')
        ->get()
        ->all());
}

/**
 * The stored activity rows as one JSON text, to search for content that must never be logged.
 *
 * @param  list<Activity>  $rows
 */
function updateIncidentDetailsJson(array $rows): string
{
    return (string) json_encode(array_map(static fn (Activity $row): array => $row->getAttributes(), $rows));
}

/**
 * An incident hub at the second version with a distinctive title and body and an old edit time.
 */
function updateIncidentDetailsMake(): KnowledgeArticle
{
    return KnowledgeFixtures::incident([
        'title' => 'Update probe title zq7',
        'body_md' => 'Update probe body zq7',
        'version_no' => 2,
        'edited_at' => CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'),
        'occurred_at' => CarbonImmutable::parse('2026-11-19 08:30:00', 'UTC'),
        'occurred_timezone' => 'Europe/Prague',
        'severity' => 'sev3',
        'incident_status' => 'open',
        'affected_system' => 'Example probe system zq7',
    ]);
}

/**
 * The metadata of the stored hub with the given fields replaced.
 *
 * @param  array<string, mixed>  $changes  occurred_at, occurred_timezone, severity, incident_status, affected_system
 */
function updateIncidentDetailsInput(KnowledgeArticle $hub, array $changes = []): IncidentDetails
{
    $row = updateIncidentDetailsRow($hub->id);

    return IncidentDetails::from(
        $changes['occurred_at'] ?? $row->occurred_at,
        $changes['occurred_timezone'] ?? $row->occurred_timezone,
        $changes['severity'] ?? $row->severity,
        $changes['incident_status'] ?? $row->incident_status,
        $changes['affected_system'] ?? $row->affected_system,
    );
}

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
    $this->update = app(UpdateIncidentDetails::class);
});

it('changes the severity and the status without a version, the edit time, the number, the title or the body', function (): void {
    $hub = updateIncidentDetailsMake();
    $known = updateIncidentDetailsActivityIds($hub->id);
    $before = updateIncidentDetailsRow($hub->id);

    $changed = $this->update->handle($this->admin, $hub, updateIncidentDetailsInput($hub, ['severity' => 'sev1', 'incident_status' => 'resolved']));

    $after = updateIncidentDetailsRow($hub->id);
    $new = updateIncidentDetailsNewActivity($hub->id, $known);

    expect($changed)->toBeTrue()
        ->and($after->severity->value)->toBe('sev1')
        ->and($after->incident_status->value)->toBe('resolved')
        ->and($after->version_no)->toBe(2)
        ->and($after->edited_at->format('Y-m-d H:i:s.u'))->toBe($before->edited_at->format('Y-m-d H:i:s.u'))
        ->and($after->incident_number)->toBe($before->incident_number)
        ->and($after->title)->toBe('Update probe title zq7')
        ->and($after->body_md)->toBe('Update probe body zq7')
        ->and($after->redaction_no)->toBe($before->redaction_no)
        ->and(updateIncidentDetailsVersionCount($hub->id))->toBe(2)
        ->and($new)->toHaveCount(1)
        ->and($new[0]->event)->toBe('updated');

    // The allowlist row names the changed columns, and only those.
    $attributes = array_keys((array) collect($new[0]->attribute_changes)->get('attributes'));
    sort($attributes);

    expect($attributes)->toBe(['incident_status', 'severity'])
        ->and($hub->severity->value)->toBe('sev1');
});

it('changes the time and the zone and records them in the history', function (): void {
    $hub = updateIncidentDetailsMake();
    $known = updateIncidentDetailsActivityIds($hub->id);

    $changed = $this->update->handle($this->admin, $hub, updateIncidentDetailsInput($hub, [
        'occurred_at' => CarbonImmutable::parse('2026-11-18 21:15:00', 'UTC'),
        'occurred_timezone' => 'America/New_York',
    ]));

    $after = updateIncidentDetailsRow($hub->id);
    $new = updateIncidentDetailsNewActivity($hub->id, $known);
    $attributes = array_keys((array) collect($new[0]->attribute_changes)->get('attributes'));
    sort($attributes);

    expect($changed)->toBeTrue()
        ->and($after->occurred_at->utc()->format('Y-m-d H:i'))->toBe('2026-11-18 21:15')
        ->and($after->occurred_timezone)->toBe('America/New_York')
        ->and($after->version_no)->toBe(2)
        ->and($new)->toHaveCount(1)
        ->and($attributes)->toBe(['occurred_at', 'occurred_timezone']);
});

it('changes only the affected system with one history row that names the field and never the text', function (): void {
    $hub = updateIncidentDetailsMake();
    $known = updateIncidentDetailsActivityIds($hub->id);

    $changed = $this->update->handle($this->admin, $hub, updateIncidentDetailsInput($hub, ['affected_system' => 'Example replaced system yk4']));

    $after = updateIncidentDetailsRow($hub->id);
    $new = updateIncidentDetailsNewActivity($hub->id, $known);

    expect($changed)->toBeTrue()
        ->and($after->affected_system)->toBe('Example replaced system yk4')
        ->and($after->version_no)->toBe(2)
        ->and(updateIncidentDetailsVersionCount($hub->id))->toBe(2)
        ->and($new)->toHaveCount(1)
        ->and($new[0]->event)->toBe('incident_details_changed')
        ->and($new[0]->causer_id)->toBe($this->admin->getKey())
        ->and(collect($new[0]->properties)->get('fields'))->toBe(['affected_system'])
        ->and(updateIncidentDetailsJson($new))->not->toContain('Example replaced system yk4')
        ->and(updateIncidentDetailsJson($new))->not->toContain('Example probe system zq7');
});

it('writes the allowlist row and the explicit row together when the system changes with another field', function (): void {
    $hub = updateIncidentDetailsMake();
    $known = updateIncidentDetailsActivityIds($hub->id);

    $this->update->handle($this->admin, $hub, updateIncidentDetailsInput($hub, ['severity' => 'sev2', 'affected_system' => 'Example replaced system yk4']));

    $new = updateIncidentDetailsNewActivity($hub->id, $known);
    $events = array_map(static fn (Activity $row): string => (string) $row->event, $new);
    sort($events);

    expect($events)->toBe(['incident_details_changed', 'updated'])
        ->and(updateIncidentDetailsJson($new))->not->toContain('Example replaced system yk4');
});

it('writes nothing and returns false when the stored values are given', function (): void {
    $hub = updateIncidentDetailsMake();
    $known = updateIncidentDetailsActivityIds($hub->id);
    $before = updateIncidentDetailsRow($hub->id)->getAttributes();

    $changed = $this->update->handle($this->admin, $hub, updateIncidentDetailsInput($hub));

    expect($changed)->toBeFalse()
        ->and(updateIncidentDetailsRow($hub->id)->getAttributes())->toBe($before)
        ->and(updateIncidentDetailsNewActivity($hub->id, $known))->toBe([])
        ->and(updateIncidentDetailsVersionCount($hub->id))->toBe(2);
});

it('refuses an archived incident, a general article and a sub-page and changes nothing', function (): void {
    $archived = updateIncidentDetailsMake();
    updateIncidentDetailsSystem(static function () use ($archived): void {
        $archived->delete();
    });

    $general = KnowledgeFixtures::article(['title' => 'Example general article']);
    $page = KnowledgeFixtures::incidentPage(updateIncidentDetailsMake(), IncidentPageType::Report);
    $details = IncidentDetails::from(CarbonImmutable::parse('2026-11-18 21:15:00', 'UTC'), 'Europe/Prague', 'sev1', 'closed', 'Example replaced system yk4');

    foreach ([$archived, $general, $page] as $article) {
        $known = updateIncidentDetailsActivityIds($article->id);
        $before = updateIncidentDetailsRow($article->id)->getAttributes();

        expect(fn () => $this->update->handle($this->admin, $article, $details))->toThrow(ModelNotFoundException::class);

        expect(updateIncidentDetailsRow($article->id)->getAttributes())->toBe($before)
            ->and(updateIncidentDetailsNewActivity($article->id, $known))->toBe([]);
    }
});

it('refuses a Partner and a user without a role and changes nothing', function (): void {
    $hub = updateIncidentDetailsMake();
    $known = updateIncidentDetailsActivityIds($hub->id);
    $before = updateIncidentDetailsRow($hub->id)->getAttributes();
    $details = updateIncidentDetailsInput($hub, ['severity' => 'sev1', 'affected_system' => 'Example replaced system yk4']);

    foreach ([Canary::partnerFor(null), Canary::userWithoutRole(null)] as $actor) {
        expect(fn () => $this->update->handle($actor, $hub, $details))->toThrow(AuthorizationException::class);
    }

    expect(updateIncidentDetailsRow($hub->id)->getAttributes())->toBe($before)
        ->and(updateIncidentDetailsNewActivity($hub->id, $known))->toBe([]);
});
