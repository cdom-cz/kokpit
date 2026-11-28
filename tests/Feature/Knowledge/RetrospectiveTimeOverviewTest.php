<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Actions\ArchiveArticle;
use App\Domain\Knowledge\Actions\CreateRetrospective;
use App\Domain\Knowledge\Actions\RefreshRetrospectiveOverview;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Queries\TimeTotals;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\Support\Canary;

/*
 * The time overview of a retrospective (RETRO-03; D-18, PD-2): a stored snapshot of the tracked time of the project,
 * computed on creation and on Refresh by the unchanged TimeTotals, that never reaches the body, a version or an
 * activity row. Every name is fictional. Helpers carry the prefix `retrospectiveOverview`, because Pest loads every
 * test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function retrospectiveOverviewSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A project of a new client with an estimate of ten hours.
 */
function retrospectiveOverviewProject(): Project
{
    return retrospectiveOverviewSystem(static fn (): Project => app(CreateProject::class)->handle(Client::factory()->create(), [
        'name' => 'Example web',
        'key' => 'WEB',
        'billing_type' => 'hourly',
        'estimate_hours' => '10',
    ]));
}

/**
 * A stored entry of the signed-in Admin on the project, from UTC instants; an empty end is a running entry.
 *
 * @param  array<string, mixed>  $attributes
 */
function retrospectiveOverviewEntry(Project $project, string $start, string $end, array $attributes = []): TimeEntry
{
    return TimeEntry::factory()->forProject($project)->create([
        'user_id' => test()->admin->id,
        'started_at' => CarbonImmutable::parse($start, 'UTC'),
        'ended_at' => $end === '' ? null : CarbonImmutable::parse($end, 'UTC'),
        ...$attributes,
    ])->refresh();
}

/**
 * Three finished entries with odd second counts: billed 11861 s, unbilled 7387 s and non-billable 2519 s.
 */
function retrospectiveOverviewFinishedEntries(Project $project): void
{
    retrospectiveOverviewEntry($project, '2026-10-13 08:00:00', '2026-10-13 11:17:41', [
        'billable' => true,
        'billing_state' => 'billed',
        'billed_at' => CarbonImmutable::parse('2026-10-13 12:00:00', 'UTC'),
    ]);
    retrospectiveOverviewEntry($project, '2026-10-13 12:30:00', '2026-10-13 14:33:07');
    retrospectiveOverviewEntry($project, '2026-10-13 15:00:00', '2026-10-13 15:41:59', ['billable' => false]);
}

/**
 * The stored snapshot of a retrospective.
 */
function retrospectiveOverviewRow(KnowledgeArticle $retrospective): RetrospectiveTimeOverview
{
    return retrospectiveOverviewSystem(static fn (): RetrospectiveTimeOverview => RetrospectiveTimeOverview::query()
        ->where('retrospective_id', $retrospective->getKey())
        ->sole());
}

/**
 * The stored article row, archived ones included.
 */
function retrospectiveOverviewArticle(string $id): KnowledgeArticle
{
    return retrospectiveOverviewSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The activity rows of the retrospective, oldest first.
 *
 * @return list<Activity>
 */
function retrospectiveOverviewActivity(string $id): array
{
    return retrospectiveOverviewSystem(static fn (): array => Activity::query()
        ->where('subject_id', $id)
        ->orderBy('created_at')
        ->orderBy('id')
        ->get()
        ->all());
}

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
    $this->travelTo(CarbonImmutable::parse('2026-10-14 10:00:00', 'UTC'));
});

it('stores figures equal to TimeTotals for the same instant, and they add up', function (): void {
    $project = retrospectiveOverviewProject();
    retrospectiveOverviewFinishedEntries($project);

    $retrospective = app(CreateRetrospective::class)->handle($this->admin, $project)->article;
    $row = retrospectiveOverviewRow($retrospective);
    $totals = app(TimeTotals::class)->forProject($project, now());

    expect($row->worked_seconds)->toBe($totals['worked'])
        ->and($row->billed_seconds)->toBe(11861)
        ->and($row->unbilled_seconds)->toBe(7387)
        ->and($row->non_billable_seconds)->toBe(2519)
        ->and($row->estimate_seconds)->toBe(36000)
        ->and($row->worked_seconds)->toBe($row->billed_seconds + $row->unbilled_seconds + $row->non_billable_seconds)
        ->and($row->billed_seconds)->toBe($totals['billed'])
        ->and($row->unbilled_seconds)->toBe($totals['unbilled'])
        ->and($row->non_billable_seconds)->toBe($totals['non_billable'])
        ->and($row->computed_at->equalTo(now()))->toBeTrue();
});

it('counts a running entry with its elapsed time up to the computation, the documented PD-2 limitation', function (): void {
    $project = retrospectiveOverviewProject();
    retrospectiveOverviewEntry($project, '2026-10-14 09:30:00', '');

    $retrospective = app(CreateRetrospective::class)->handle($this->admin, $project)->article;
    $row = retrospectiveOverviewRow($retrospective);

    expect($row->worked_seconds)->toBe(1800)
        ->and($row->unbilled_seconds)->toBe(1800)
        ->and($row->billed_seconds)->toBe(0)
        ->and($row->non_billable_seconds)->toBe(0);
});

it('refreshes the figures and the computation time without a version, an edit or a body write', function (): void {
    $project = retrospectiveOverviewProject();
    retrospectiveOverviewFinishedEntries($project);

    $retrospective = app(CreateRetrospective::class)->handle($this->admin, $project)->article;
    $before = retrospectiveOverviewArticle($retrospective->getKey());
    $rowBefore = retrospectiveOverviewRow($retrospective);
    $known = count(retrospectiveOverviewActivity($retrospective->getKey()));

    $this->travelTo(CarbonImmutable::parse('2026-10-14 11:00:00', 'UTC'));
    retrospectiveOverviewEntry($project, '2026-10-14 10:10:00', '2026-10-14 10:20:00');

    $refreshed = app(RefreshRetrospectiveOverview::class)->handle($this->admin, $retrospective);
    $after = retrospectiveOverviewArticle($retrospective->getKey());
    $rows = array_slice(retrospectiveOverviewActivity($retrospective->getKey()), $known);

    expect($refreshed->getKey())->toBe($rowBefore->getKey())
        ->and(retrospectiveOverviewRow($retrospective)->worked_seconds)->toBe($rowBefore->worked_seconds + 600)
        ->and(retrospectiveOverviewRow($retrospective)->unbilled_seconds)->toBe($rowBefore->unbilled_seconds + 600)
        ->and(retrospectiveOverviewRow($retrospective)->computed_at->equalTo(now()))->toBeTrue()
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]->event)->toBe('retrospective_overview_refreshed')
        ->and($rows[0]->causer_id)->toBe($this->admin->getKey())
        ->and(collect($rows[0]->properties)->isEmpty())->toBeTrue()
        ->and(retrospectiveOverviewSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $retrospective->getKey())->count()))->toBe(1)
        ->and($after->version_no)->toBe($before->version_no)
        ->and($after->edited_at->format('Y-m-d H:i:s.u'))->toBe($before->edited_at->format('Y-m-d H:i:s.u'))
        ->and($after->body_md)->toBe($before->body_md);
});

it('keeps every figure of the overview out of the body, the versions and the activity', function (): void {
    $project = retrospectiveOverviewProject();
    retrospectiveOverviewFinishedEntries($project);

    $retrospective = app(CreateRetrospective::class)->handle($this->admin, $project)->article;
    app(RefreshRetrospectiveOverview::class)->handle($this->admin, $retrospective);

    $row = retrospectiveOverviewRow($retrospective);
    $figures = array_map('strval', [$row->worked_seconds, $row->billed_seconds, $row->unbilled_seconds, $row->non_billable_seconds, $row->estimate_seconds]);
    $article = retrospectiveOverviewArticle($retrospective->getKey());
    $versions = retrospectiveOverviewSystem(static fn () => KnowledgeArticleVersion::query()->where('article_id', $retrospective->getKey())->get());
    $activity = retrospectiveOverviewActivity($retrospective->getKey());

    $stored = $article->title.$article->body_md.$versions->map(static fn (KnowledgeArticleVersion $version): string => $version->title.$version->body_md)->implode('');

    foreach ($figures as $figure) {
        expect($stored)->not->toContain($figure);
    }

    foreach ($activity as $entry) {
        expect($entry->event === 'retrospective_overview_refreshed' ? collect($entry->properties)->isEmpty() : true)->toBeTrue();
    }
});

it('refuses to refresh an archived retrospective', function (): void {
    $project = retrospectiveOverviewProject();
    $retrospective = app(CreateRetrospective::class)->handle($this->admin, $project)->article;
    app(ArchiveArticle::class)->handle($this->admin, $retrospective);

    expect(fn () => app(RefreshRetrospectiveOverview::class)->handle($this->admin, $retrospective))
        ->toThrow(ModelNotFoundException::class);
});

it('refuses a Partner on refresh and leaves the snapshot as it was', function (): void {
    $project = retrospectiveOverviewProject();
    $retrospective = app(CreateRetrospective::class)->handle($this->admin, $project)->article;
    $partner = Canary::partnerFor($project->client_id);
    $before = retrospectiveOverviewRow($retrospective);

    expect(fn () => app(RefreshRetrospectiveOverview::class)->handle($partner, $retrospective))
        ->toThrow(AuthorizationException::class)
        ->and(retrospectiveOverviewRow($retrospective)->computed_at->equalTo($before->computed_at))->toBeTrue();
});
