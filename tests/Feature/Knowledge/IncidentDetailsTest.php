<?php

declare(strict_types=1);

use App\Domain\Knowledge\Actions\IncidentDetails;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\IncidentTime;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\Support\KnowledgeFixtures;

/*
 * The metadata of an incident and the time presenter (INC-01; D-03, D-04, D-05), the fixtures every later Phase 21 plan
 * builds on, and the DST edges of the zone handling. The expected instants are computed by PHP itself, never by hand.
 * Helpers carry the prefix `incidentDetails`, because Pest loads every test file into one namespace.
 */

/**
 * The field keys of the ValidationException the callback raises, or null when it raises none.
 *
 * @return list<string>|null
 */
function incidentDetailsRefusedFields(Closure $callback): ?array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return null;
}

/**
 * Valid input, with single values replaced.
 *
 * @param  array<string, mixed>  $overrides  keys occurred_at, timezone, severity, status, affected_system
 */
function incidentDetailsFrom(array $overrides = []): IncidentDetails
{
    $values = array_merge([
        'occurred_at' => '2026-11-27 13:05',
        'timezone' => 'Europe/Prague',
        'severity' => 'sev2',
        'status' => 'open',
        'affected_system' => 'Example system',
    ], $overrides);

    return IncidentDetails::from($values['occurred_at'], $values['timezone'], $values['severity'], $values['status'], $values['affected_system']);
}

it('shows an instant in the zone of the incident and names the zone', function (): void {
    $instant = CarbonImmutable::parse('2026-11-27 13:05', 'UTC');

    $prague = IncidentTime::format($instant, 'Europe/Prague');
    $auckland = IncidentTime::format($instant, 'Pacific/Auckland');

    expect($prague)->toContain('27. 11. 2026 14:05')->toContain('Europe/Prague')
        ->and($auckland)->toContain('28. 11. 2026 02:05')->toContain('Pacific/Auckland');
});

it('does not move a mutable instant when it formats it', function (): void {
    $instant = Carbon::parse('2026-11-27 13:05', 'UTC');

    IncidentTime::format($instant, 'Pacific/Auckland');

    expect($instant->format('Y-m-d H:i'))->toBe('2026-11-27 13:05')
        ->and($instant->getTimezone()->getName())->toBe('UTC');
});

it('knows the zones of the tz database spelled exactly and offers them for a select', function (): void {
    expect(IncidentTime::isKnownZone('Europe/Prague'))->toBeTrue()
        ->and(IncidentTime::isKnownZone('Pacific/Auckland'))->toBeTrue()
        ->and(IncidentTime::isKnownZone('europe/prague'))->toBeFalse()
        ->and(IncidentTime::isKnownZone('Mars/Olympus'))->toBeFalse()
        ->and(IncidentTime::isKnownZone(''))->toBeFalse()
        ->and(IncidentTime::DEFAULT_ZONE)->toBe('Europe/Prague')
        ->and(IncidentTime::zoneOptions())->toHaveKey('Europe/Prague', 'Europe/Prague');
});

it('stores the instant in UTC whether it comes as text or as a Carbon value of another zone', function (): void {
    $fromText = incidentDetailsFrom(['occurred_at' => '2026-11-27 13:05']);
    $fromSeconds = incidentDetailsFrom(['occurred_at' => '2026-11-27 13:05:30']);
    $fromAuckland = incidentDetailsFrom(['occurred_at' => CarbonImmutable::parse('2026-11-28 02:05', 'Pacific/Auckland')]);

    expect($fromText->occurredAt->format('Y-m-d H:i:s'))->toBe('2026-11-27 13:05:00')
        ->and($fromText->occurredAt->getTimezone()->getName())->toBe('UTC')
        ->and($fromSeconds->occurredAt->format('Y-m-d H:i:s'))->toBe('2026-11-27 13:05:30')
        ->and($fromAuckland->occurredAt->format('Y-m-d H:i:s'))->toBe('2026-11-27 13:05:00')
        ->and($fromAuckland->occurredAt->getTimezone()->getName())->toBe('UTC');
});

it('resolves a wall-clock time that does not exist and one that exists twice to a UTC instant and shows it in Prague', function (): void {
    $gap = CarbonImmutable::parse('2026-03-29 02:30', 'Europe/Prague');
    $overlap = CarbonImmutable::parse('2026-10-25 02:30', 'Europe/Prague');

    foreach ([$gap, $overlap] as $wallClock) {
        $details = incidentDetailsFrom(['occurred_at' => $wallClock]);
        $shown = IncidentTime::format($details->occurredAt, 'Europe/Prague');

        expect($details->occurredAt->equalTo($wallClock->utc()))->toBeTrue()
            ->and($details->occurredAt->getTimezone()->getName())->toBe('UTC')
            ->and($shown)->toContain($wallClock->format('H:i'))->toContain('Europe/Prague');
    }

    expect($gap->utc()->format('H:i'))->toBe('01:30')
        ->and($gap->format('H:i'))->toBe('03:30');
});

it('returns the five column values with the enums as stored values', function (): void {
    $columns = incidentDetailsFrom(['severity' => IncidentSeverity::Sev1, 'status' => IncidentStatus::Resolved, 'affected_system' => '  Example system  '])->columns();

    expect($columns['severity'])->toBe('sev1')
        ->and($columns['incident_status'])->toBe('resolved')
        ->and($columns['occurred_timezone'])->toBe('Europe/Prague')
        ->and($columns['affected_system'])->toBe('Example system')
        ->and($columns['occurred_at']->format('Y-m-d H:i'))->toBe('2026-11-27 13:05');
});

it('refuses each invalid field keyed to that field', function (): void {
    $cases = [
        'occurred_at' => [
            ['occurred_at' => null],
            ['occurred_at' => ''],
            ['occurred_at' => '   '],
            ['occurred_at' => 'tomorrow'],
            ['occurred_at' => '2026-13-01 10:00'],
            ['occurred_at' => '2026-02-31 10:00'],
            ['occurred_at' => '27. 11. 2026 13:05'],
            ['occurred_at' => 12345],
        ],
        'occurred_timezone' => [
            ['timezone' => 'Mars/Olympus'],
            ['timezone' => 'europe/prague'],
            ['timezone' => ''],
            ['timezone' => null],
            ['timezone' => "Europe/Prague\0"],
        ],
        'severity' => [
            ['severity' => 'sev9'],
            ['severity' => 'SEV1'],
            ['severity' => null],
        ],
        'incident_status' => [
            ['status' => 'pending'],
            ['status' => ''],
            ['status' => null],
        ],
        'affected_system' => [
            ['affected_system' => ''],
            ['affected_system' => '   '],
            ['affected_system' => null],
            ['affected_system' => str_repeat('a', IncidentDetails::MAX_AFFECTED_SYSTEM_LENGTH + 1)],
            ['affected_system' => "Example\0system"],
            ['affected_system' => "Example system\0"],
        ],
    ];

    foreach ($cases as $field => $variants) {
        foreach ($variants as $overrides) {
            expect(incidentDetailsRefusedFields(fn () => incidentDetailsFrom($overrides)))->toBe([$field], json_encode($overrides));
        }
    }
});

it('accepts the longest affected system, the shortest and a time with the seconds', function (): void {
    expect(incidentDetailsFrom(['affected_system' => str_repeat('a', IncidentDetails::MAX_AFFECTED_SYSTEM_LENGTH)])->affectedSystem)->toHaveLength(200)
        ->and(incidentDetailsFrom(['affected_system' => 'x'])->affectedSystem)->toBe('x')
        ->and(incidentDetailsFrom(['occurred_at' => '2026-11-27 00:00:00'])->occurredAt->format('H:i:s'))->toBe('00:00:00');
});

it('creates the fixture incidents with the numbers INC-0001 and INC-0002', function (): void {
    $first = KnowledgeFixtures::incident();
    $second = KnowledgeFixtures::incident(['title' => 'Another example incident', 'severity' => IncidentSeverity::Sev1]);

    expect($first->kind)->toBe(ArticleKind::Incident)
        ->and($first->incidentReference())->toBe('INC-0001')
        ->and($first->severity)->toBe(IncidentSeverity::Sev3)
        ->and($first->incident_status)->toBe(IncidentStatus::Open)
        ->and($first->occurred_timezone)->toBe('Europe/Prague')
        ->and($second->incidentReference())->toBe('INC-0002')
        ->and($second->severity)->toBe(IncidentSeverity::Sev1);
});

it('creates fixture sub-pages and a retrospective that satisfy every constraint', function (): void {
    $hub = KnowledgeFixtures::incident();
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook);
    $again = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, ['title' => 'Example second runbook']);
    $project = app(PartnerContext::class)->runAsSystem(static fn (): Project => Project::factory()->create());
    $retrospective = KnowledgeFixtures::retrospective($project);

    $pages = app(PartnerContext::class)->runAsSystem(static fn (): array => KnowledgeArticle::query()->findOrFail($hub->id)->pages()->pluck('id')->all());

    expect($page->kind)->toBe(ArticleKind::IncidentPage)
        ->and($page->parent_id)->toBe($hub->id)
        ->and($page->parent_kind)->toBe('incident')
        ->and($page->page_type)->toBe(IncidentPageType::Runbook)
        ->and($page->client_id)->toBeNull()
        ->and($again->page_type)->toBe(IncidentPageType::Runbook)
        ->and($pages)->toEqualCanonicalizing([$page->id, $again->id])
        ->and($retrospective->kind)->toBe(ArticleKind::Retrospective)
        ->and($retrospective->client_id)->toBe($project->client_id)
        ->and($retrospective->project_id)->toBe($project->getKey())
        ->and($retrospective->incident_number)->toBeNull();
});

it('orders the six page types in the display order of the hub', function (): void {
    $orders = array_map(static fn (IncidentPageType $type): int => $type->sortOrder(), IncidentPageType::ordered());

    expect(IncidentPageType::ordered())->toHaveCount(6)
        ->and($orders)->toBe([1, 2, 3, 4, 5, 6])
        ->and(IncidentPageType::ordered()[0])->toBe(IncidentPageType::Overview)
        ->and(IncidentPageType::ordered()[5])->toBe(IncidentPageType::Tasks);
});
