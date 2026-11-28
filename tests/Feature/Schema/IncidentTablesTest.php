<?php

declare(strict_types=1);

use App\Domain\Knowledge\Enums\CauseState;
use App\Domain\Knowledge\Enums\FollowUpStatus;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\RawSql;
use Tests\Support\Uuids;

/*
 * Database-level invariants of the incident entry tables and the retrospective time overview (Phase 21; INC-02, INC-05,
 * RETRO-03; D-01, D-13, D-14, D-18). Every case uses raw SQL, so no model, cast, Action or form rule stands between the
 * value and the constraint. Each refused statement runs in its own savepoint (RawSql). Values are fictional. Helpers carry
 * the prefix `incidentTables`, because Pest loads every test file into one namespace.
 */

/**
 * Inserts one knowledge article row with valid defaults and returns its id; overrides replace single columns.
 *
 * @param  array<string, mixed>  $overrides
 */
function incidentTablesArticle(array $overrides = []): string
{
    $id = (string) Str::uuid7();

    DB::table('knowledge_articles')->insert(array_merge([
        'id' => $id,
        'kind' => 'general',
        'title' => 'Example article',
        'body_md' => '',
        'version_no' => 1,
        'edited_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));

    return $id;
}

/**
 * Inserts one incident hub row with every incident column of the metadata contract and returns its id.
 *
 * @param  array<string, mixed>  $overrides
 */
function incidentTablesIncident(array $overrides = []): string
{
    static $number = 900000;

    return incidentTablesArticle(array_merge([
        'kind' => 'incident',
        'title' => 'Example incident',
        'incident_number' => ++$number,
        'occurred_at' => now(),
        'occurred_timezone' => 'Europe/Prague',
        'severity' => 'sev3',
        'incident_status' => 'open',
        'affected_system' => 'Example system',
    ], $overrides));
}

/**
 * Inserts one sub-page row of an incident and returns its id.
 */
function incidentTablesPage(string $incidentId): string
{
    return incidentTablesArticle([
        'kind' => 'incident_page',
        'title' => 'Example page',
        'parent_id' => $incidentId,
        'parent_kind' => 'incident',
        'page_type' => 'overview',
    ]);
}

/**
 * Inserts one retrospective row bound to a fresh project of a fresh client and returns its id.
 */
function incidentTablesRetrospective(): string
{
    $project = app(PartnerContext::class)->runAsSystem(static fn (): Project => Project::factory()->create());

    return incidentTablesArticle([
        'kind' => 'retrospective',
        'title' => 'Example retrospective',
        'client_id' => $project->client_id,
        'project_id' => $project->id,
    ]);
}

/**
 * Creates one task through the factory and returns its id.
 */
function incidentTablesTask(): string
{
    return app(PartnerContext::class)->runAsSystem(static fn (): string => (string) Task::factory()->create()->getKey());
}

/**
 * Inserts one follow-up row with valid defaults and returns its id; overrides replace single columns.
 *
 * @param  array<string, mixed>  $overrides
 */
function incidentTablesFollowUp(string $incidentId, array $overrides = []): string
{
    $id = (string) Str::uuid7();

    DB::table('incident_follow_ups')->insert(array_merge([
        'id' => $id,
        'incident_id' => $incidentId,
        'title' => 'Example follow-up',
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));

    return $id;
}

/**
 * Inserts one row into an entry table of an incident, with the given columns on top of the identity and timestamps, and
 * returns its id.
 *
 * @param  array<string, mixed>  $columns
 */
function incidentTablesEntry(string $table, string $incidentId, array $columns): string
{
    $id = (string) Str::uuid7();

    DB::table($table)->insert(array_merge([
        'id' => $id,
        'incident_id' => $incidentId,
        'created_at' => now(),
        'updated_at' => now(),
    ], $columns));

    return $id;
}

/**
 * Inserts one cause row with valid defaults and returns its id; overrides replace single columns.
 *
 * @param  array<string, mixed>  $overrides
 */
function incidentTablesCause(string $incidentId, array $overrides = []): string
{
    return incidentTablesEntry('incident_causes', $incidentId, array_merge(['state' => 'hypothesis', 'text' => 'Example cause'], $overrides));
}

/**
 * Inserts one timeline entry row with valid defaults and returns its id; overrides replace single columns.
 *
 * @param  array<string, mixed>  $overrides
 */
function incidentTablesTimelineEntry(string $incidentId, array $overrides = []): string
{
    return incidentTablesEntry('incident_timeline_entries', $incidentId, array_merge(['occurred_at' => now(), 'text' => 'Example event'], $overrides));
}

/**
 * Inserts one action row with valid defaults and returns its id; overrides replace single columns.
 *
 * @param  array<string, mixed>  $overrides
 */
function incidentTablesAction(string $incidentId, array $overrides = []): string
{
    return incidentTablesEntry('incident_actions', $incidentId, array_merge(['text' => 'Example action'], $overrides));
}

/**
 * Inserts one time overview row of a retrospective with valid defaults (worked 100 = 40 + 50 + 10) and returns its id;
 * overrides replace single columns.
 *
 * @param  array<string, mixed>  $overrides
 */
function incidentTablesOverview(string $retrospectiveId, array $overrides = []): string
{
    $id = (string) Str::uuid7();

    DB::table('retrospective_time_overviews')->insert(array_merge([
        'id' => $id,
        'retrospective_id' => $retrospectiveId,
        'worked_seconds' => 100,
        'billed_seconds' => 40,
        'unbilled_seconds' => 50,
        'non_billable_seconds' => 10,
        'computed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));

    return $id;
}

describe('follow-ups', function (): void {
    it('stores a follow-up of an incident with status open, a version 7 id and no task link', function (): void {
        $incident = incidentTablesIncident();
        $followUp = incidentTablesFollowUp($incident);

        $row = DB::table('incident_follow_ups')->where('id', $followUp)->first();

        expect($followUp)->toMatch(Uuids::V7_PATTERN)
            ->and($row->incident_id)->toBe($incident)
            ->and($row->incident_kind)->toBe('incident')
            ->and($row->status)->toBe('open')
            ->and($row->details)->toBeNull()
            ->and($row->due_date)->toBeNull()
            ->and($row->task_id)->toBeNull()
            ->and($row->task_linked_at)->toBeNull();
    });

    it('lets the column default allocate a version 7 id when the writer gives none', function (): void {
        $incident = incidentTablesIncident();

        DB::table('incident_follow_ups')->insert([
            'incident_id' => $incident,
            'title' => 'Example follow-up',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        expect(DB::table('incident_follow_ups')->value('id'))->toMatch(Uuids::V7_PATTERN);
    });

    it('refuses a follow-up bound to a general article, a sub-page or a retrospective', function (): void {
        $incident = incidentTablesIncident();
        $general = incidentTablesArticle();
        $page = incidentTablesPage($incident);
        $retrospective = incidentTablesRetrospective();

        RawSql::expectSqlState('23503', fn () => incidentTablesFollowUp($general));
        RawSql::expectSqlState('23503', fn () => incidentTablesFollowUp($page));
        RawSql::expectSqlState('23503', fn () => incidentTablesFollowUp($retrospective));
        RawSql::expectSqlState('23503', fn () => incidentTablesFollowUp((string) Str::uuid7()));
        RawSql::expectAllowed(fn () => incidentTablesFollowUp($incident));
    });

    it('refuses an incident_kind other than incident', function (): void {
        $general = incidentTablesArticle();

        RawSql::expectSqlState('23514', fn () => incidentTablesFollowUp($general, ['incident_kind' => 'general']));
        RawSql::expectSqlState('23514', fn () => incidentTablesFollowUp($general, ['incident_kind' => 'retrospective']));
    });

    it('refuses a blank title, a title of 256 characters, details of 5001 characters and an unknown status', function (): void {
        $incident = incidentTablesIncident();

        RawSql::expectSqlState('23514', fn () => incidentTablesFollowUp($incident, ['title' => '   ']));
        RawSql::expectSqlState('23514', fn () => incidentTablesFollowUp($incident, ['title' => str_repeat('a', 256)]));
        RawSql::expectSqlState('23514', fn () => incidentTablesFollowUp($incident, ['details' => str_repeat('a', 5001)]));
        RawSql::expectSqlState('23514', fn () => incidentTablesFollowUp($incident, ['status' => 'later']));
        RawSql::expectAllowed(fn () => incidentTablesFollowUp($incident, ['title' => str_repeat('a', 255)]));
        RawSql::expectAllowed(fn () => incidentTablesFollowUp($incident, ['details' => str_repeat('a', 5000)]));

        foreach (['open', 'done', 'cancelled'] as $status) {
            RawSql::expectAllowed(fn () => incidentTablesFollowUp($incident, ['status' => $status, 'due_date' => '2030-01-31']));
        }
    });

    it('refuses a task link without the moment it was made and a task linked from two follow-ups', function (): void {
        $incident = incidentTablesIncident();
        $task = incidentTablesTask();

        RawSql::expectSqlState('23514', fn () => incidentTablesFollowUp($incident, ['task_id' => $task]));
        RawSql::expectAllowed(fn () => incidentTablesFollowUp($incident, ['task_id' => $task, 'task_linked_at' => now()]));
        RawSql::expectSqlState('23505', fn () => incidentTablesFollowUp($incident, ['task_id' => $task, 'task_linked_at' => now()]));
        RawSql::expectAllowed(fn () => incidentTablesFollowUp($incident, ['task_id' => null, 'task_linked_at' => now()]));
        RawSql::expectAllowed(fn () => incidentTablesFollowUp($incident));
        RawSql::expectAllowed(fn () => incidentTablesFollowUp($incident));
    });

    it('refuses a task link to a task that does not exist', function (): void {
        $incident = incidentTablesIncident();

        RawSql::expectSqlState('23503', fn () => incidentTablesFollowUp($incident, ['task_id' => (string) Str::uuid7(), 'task_linked_at' => now()]));
    });

    it('clears the task link when the task row is deleted and keeps the memory that a task existed', function (): void {
        $incident = incidentTablesIncident();
        $task = incidentTablesTask();
        $followUp = incidentTablesFollowUp($incident, ['task_id' => $task, 'task_linked_at' => '2030-01-15 10:00:00+00']);

        RawSql::expectAllowed(fn () => DB::table('tasks')->where('id', $task)->delete());

        $row = DB::table('incident_follow_ups')->where('id', $followUp)->first();

        expect(DB::table('tasks')->where('id', $task)->exists())->toBeFalse()
            ->and($row->task_id)->toBeNull()
            ->and($row->task_linked_at)->not->toBeNull();
    });

    it('refuses to delete an incident that has a follow-up', function (): void {
        $incident = incidentTablesIncident();
        incidentTablesFollowUp($incident);

        RawSql::expectSqlState('23001', fn () => DB::table('knowledge_articles')->where('id', $incident)->delete());

        expect(DB::table('knowledge_articles')->where('id', $incident)->exists())->toBeTrue();
    });

    it('reads a follow-up through the model with its casts and its archived task', function (): void {
        $incident = incidentTablesIncident();
        $task = incidentTablesTask();
        $followUp = incidentTablesFollowUp($incident, [
            'task_id' => $task,
            'task_linked_at' => '2030-01-15 10:00:00+00',
            'due_date' => '2030-02-01',
            'status' => 'done',
        ]);

        [$model, $linked, $hub] = app(PartnerContext::class)->runAsSystem(static function () use ($followUp, $task): array {
            Task::query()->findOrFail($task)->delete();

            $model = IncidentFollowUp::query()->findOrFail($followUp);

            return [$model, $model->task()->first(), $model->incident()->first()];
        });

        expect($model->status)->toBe(FollowUpStatus::Done)
            ->and($model->due_date?->toDateString())->toBe('2030-02-01')
            ->and($model->task_linked_at)->not->toBeNull()
            ->and($linked?->getKey())->toBe($task)
            ->and($linked?->trashed())->toBeTrue()
            ->and($hub?->getKey())->toBe($incident)
            ->and(IncidentFollowUp::MAX_TITLE_LENGTH)->toBe(255)
            ->and(IncidentFollowUp::MAX_DETAILS_LENGTH)->toBe(5000)
            ->and((new IncidentFollowUp)->getFillable())->toBe([])
            ->and(FollowUpStatus::Cancelled->getColor())->toBe('gray');
    });
});

describe('causes, timeline entries and actions', function (): void {
    it('stores a cause, a timeline entry and an action of an incident with a version 7 id', function (): void {
        $incident = incidentTablesIncident();

        $cause = incidentTablesCause($incident);
        $entry = incidentTablesTimelineEntry($incident);
        $action = incidentTablesAction($incident);

        expect($cause)->toMatch(Uuids::V7_PATTERN)
            ->and(DB::table('incident_causes')->where('id', $cause)->value('incident_kind'))->toBe('incident')
            ->and(DB::table('incident_timeline_entries')->where('id', $entry)->value('incident_id'))->toBe($incident)
            ->and(DB::table('incident_actions')->where('id', $action)->value('taken_at'))->toBeNull();

        DB::table('incident_causes')->delete();
        DB::table('incident_causes')->insert(['incident_id' => $incident, 'state' => 'confirmed', 'text' => 'Example cause', 'created_at' => now(), 'updated_at' => now()]);

        expect(DB::table('incident_causes')->value('id'))->toMatch(Uuids::V7_PATTERN);
    });

    it('refuses a cause with an unknown state or a blank text, and a text of 2001 characters', function (): void {
        $incident = incidentTablesIncident();

        RawSql::expectSqlState('23514', fn () => incidentTablesCause($incident, ['state' => 'suspected']));
        RawSql::expectSqlState('23514', fn () => incidentTablesCause($incident, ['text' => '   ']));
        RawSql::expectSqlState('23514', fn () => incidentTablesCause($incident, ['text' => str_repeat('a', 2001)]));
        RawSql::expectAllowed(fn () => incidentTablesCause($incident, ['text' => str_repeat('a', 2000)]));

        foreach (['hypothesis', 'confirmed', 'ruled_out'] as $state) {
            RawSql::expectAllowed(fn () => incidentTablesCause($incident, ['state' => $state]));
        }
    });

    it('refuses a timeline entry without an instant, a blank text and a text of 2001 characters', function (): void {
        $incident = incidentTablesIncident();

        RawSql::expectSqlState('23502', fn () => incidentTablesTimelineEntry($incident, ['occurred_at' => null]));
        RawSql::expectSqlState('23514', fn () => incidentTablesTimelineEntry($incident, ['text' => ' ']));
        RawSql::expectSqlState('23514', fn () => incidentTablesTimelineEntry($incident, ['text' => str_repeat('a', 2001)]));
        RawSql::expectAllowed(fn () => incidentTablesTimelineEntry($incident, ['text' => str_repeat('a', 2000)]));
    });

    it('refuses an action with a blank text and a text of 2001 characters and allows a missing instant', function (): void {
        $incident = incidentTablesIncident();

        RawSql::expectSqlState('23514', fn () => incidentTablesAction($incident, ['text' => '']));
        RawSql::expectSqlState('23514', fn () => incidentTablesAction($incident, ['text' => str_repeat('a', 2001)]));
        RawSql::expectAllowed(fn () => incidentTablesAction($incident, ['taken_at' => now()]));
        RawSql::expectAllowed(fn () => incidentTablesAction($incident, ['taken_at' => null]));
    });

    it('binds every entry table to an article of kind incident and nothing else', function (): void {
        $incident = incidentTablesIncident();
        $general = incidentTablesArticle();
        $page = incidentTablesPage($incident);
        $retrospective = incidentTablesRetrospective();

        foreach ([$general, $page, $retrospective, (string) Str::uuid7()] as $other) {
            RawSql::expectSqlState('23503', fn () => incidentTablesCause($other));
            RawSql::expectSqlState('23503', fn () => incidentTablesTimelineEntry($other));
            RawSql::expectSqlState('23503', fn () => incidentTablesAction($other));
        }

        RawSql::expectSqlState('23514', fn () => incidentTablesCause($general, ['incident_kind' => 'general']));
        RawSql::expectSqlState('23514', fn () => incidentTablesTimelineEntry($general, ['incident_kind' => 'general']));
        RawSql::expectSqlState('23514', fn () => incidentTablesAction($general, ['incident_kind' => 'general']));
    });

    it('refuses to delete an incident that has a cause, a timeline entry or an action', function (): void {
        $withCause = incidentTablesIncident();
        $withEntry = incidentTablesIncident();
        $withAction = incidentTablesIncident();
        incidentTablesCause($withCause);
        incidentTablesTimelineEntry($withEntry);
        incidentTablesAction($withAction);

        foreach ([$withCause, $withEntry, $withAction] as $incident) {
            RawSql::expectSqlState('23001', fn () => DB::table('knowledge_articles')->where('id', $incident)->delete());
        }
    });

    it('reads a cause, a timeline entry and an action through the models with their casts', function (): void {
        $incident = incidentTablesIncident();
        $cause = incidentTablesCause($incident, ['state' => 'ruled_out']);
        $entry = incidentTablesTimelineEntry($incident, ['occurred_at' => '2030-03-01 08:30:00+00']);
        $action = incidentTablesAction($incident, ['taken_at' => '2030-03-01 09:00:00+00']);

        [$causeModel, $entryModel, $actionModel, $hub] = app(PartnerContext::class)->runAsSystem(static function () use ($incident, $cause, $entry, $action): array {
            $causeModel = IncidentCause::query()->findOrFail($cause);

            return [
                $causeModel,
                IncidentTimelineEntry::query()->findOrFail($entry),
                IncidentAction::query()->findOrFail($action),
                $causeModel->incident()->first(),
            ];
        });

        expect($causeModel->state)->toBe(CauseState::RuledOut)
            ->and($entryModel->occurred_at->utc()->format('Y-m-d H:i'))->toBe('2030-03-01 08:30')
            ->and($actionModel->taken_at?->utc()->format('Y-m-d H:i'))->toBe('2030-03-01 09:00')
            ->and($hub?->getKey())->toBe($incident)
            ->and(IncidentCause::MAX_TEXT_LENGTH)->toBe(2000)
            ->and(IncidentTimelineEntry::MAX_TEXT_LENGTH)->toBe(2000)
            ->and(IncidentAction::MAX_TEXT_LENGTH)->toBe(2000)
            ->and((new IncidentCause)->getFillable())->toBe([])
            ->and((new IncidentTimelineEntry)->getFillable())->toBe([])
            ->and((new IncidentAction)->getFillable())->toBe([])
            ->and(CauseState::Hypothesis->getColor())->toBe('warning')
            ->and(CauseState::Confirmed->getColor())->toBe('danger')
            ->and(CauseState::RuledOut->getColor())->toBe('gray');
    });
});

describe('retrospective time overviews', function (): void {
    it('stores one overview of a retrospective with a version 7 id and refuses a second one', function (): void {
        $retrospective = incidentTablesRetrospective();
        $overview = incidentTablesOverview($retrospective);

        expect($overview)->toMatch(Uuids::V7_PATTERN)
            ->and(DB::table('retrospective_time_overviews')->where('id', $overview)->value('retrospective_kind'))->toBe('retrospective')
            ->and(DB::table('retrospective_time_overviews')->where('id', $overview)->value('estimate_seconds'))->toBeNull();

        RawSql::expectSqlState('23505', fn () => incidentTablesOverview($retrospective));
        RawSql::expectAllowed(fn () => incidentTablesOverview(incidentTablesRetrospective(), ['estimate_seconds' => 0]));
    });

    it('lets the column default allocate a version 7 id when the writer gives none', function (): void {
        DB::table('retrospective_time_overviews')->insert([
            'retrospective_id' => incidentTablesRetrospective(),
            'worked_seconds' => 0,
            'billed_seconds' => 0,
            'unbilled_seconds' => 0,
            'non_billable_seconds' => 0,
            'computed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        expect(DB::table('retrospective_time_overviews')->value('id'))->toMatch(Uuids::V7_PATTERN);
    });

    it('binds an overview to an article of kind retrospective and nothing else', function (): void {
        $incident = incidentTablesIncident();

        RawSql::expectSqlState('23503', fn () => incidentTablesOverview($incident));
        RawSql::expectSqlState('23503', fn () => incidentTablesOverview(incidentTablesArticle()));
        RawSql::expectSqlState('23503', fn () => incidentTablesOverview(incidentTablesPage($incident)));
        RawSql::expectSqlState('23503', fn () => incidentTablesOverview((string) Str::uuid7()));
        RawSql::expectSqlState('23514', fn () => incidentTablesOverview($incident, ['retrospective_kind' => 'incident']));
    });

    it('refuses a negative figure and a worked time that is not the sum of the other three', function (): void {
        RawSql::expectSqlState('23514', fn () => incidentTablesOverview(incidentTablesRetrospective(), ['worked_seconds' => 99]));
        RawSql::expectSqlState('23514', fn () => incidentTablesOverview(incidentTablesRetrospective(), ['worked_seconds' => 101]));
        RawSql::expectSqlState('23514', fn () => incidentTablesOverview(incidentTablesRetrospective(), ['worked_seconds' => 90, 'billed_seconds' => -10]));
        RawSql::expectSqlState('23514', fn () => incidentTablesOverview(incidentTablesRetrospective(), ['unbilled_seconds' => -1, 'worked_seconds' => 49]));
        RawSql::expectSqlState('23514', fn () => incidentTablesOverview(incidentTablesRetrospective(), ['estimate_seconds' => -1]));
        RawSql::expectAllowed(fn () => incidentTablesOverview(incidentTablesRetrospective(), ['estimate_seconds' => 3600]));
        RawSql::expectAllowed(fn () => incidentTablesOverview(incidentTablesRetrospective(), [
            'worked_seconds' => 5_000_000_000,
            'billed_seconds' => 5_000_000_000,
            'unbilled_seconds' => 0,
            'non_billable_seconds' => 0,
        ]));
    });

    it('refuses to delete a retrospective that has an overview', function (): void {
        $retrospective = incidentTablesRetrospective();
        incidentTablesOverview($retrospective);

        RawSql::expectSqlState('23001', fn () => DB::table('knowledge_articles')->where('id', $retrospective)->delete());

        expect(DB::table('knowledge_articles')->where('id', $retrospective)->exists())->toBeTrue();
    });

    it('has no column that could hold a rate, a price, an amount or a currency', function (): void {
        $columns = DB::table('information_schema.columns')
            ->whereRaw('table_schema = current_schema()')
            ->where('table_name', 'retrospective_time_overviews')
            ->orderBy('column_name')
            ->pluck('column_name')
            ->all();

        expect($columns)->toBe([
            'billed_seconds',
            'computed_at',
            'created_at',
            'estimate_seconds',
            'id',
            'non_billable_seconds',
            'retrospective_id',
            'retrospective_kind',
            'unbilled_seconds',
            'updated_at',
            'worked_seconds',
        ]);

        foreach ($columns as $column) {
            expect($column)->not->toContain('minor')
                ->not->toContain('currency')
                ->not->toContain('rate')
                ->not->toContain('price')
                ->not->toContain('amount');
        }
    });

    it('reads an overview through the model with integer casts and its retrospective', function (): void {
        $retrospective = incidentTablesRetrospective();
        $overview = incidentTablesOverview($retrospective, ['estimate_seconds' => 3600, 'computed_at' => '2030-03-01 12:00:00+00']);

        [$model, $article] = app(PartnerContext::class)->runAsSystem(static function () use ($overview): array {
            $model = RetrospectiveTimeOverview::query()->findOrFail($overview);

            return [$model, $model->retrospective()->first()];
        });

        expect($model->worked_seconds)->toBe(100)
            ->and($model->billed_seconds)->toBe(40)
            ->and($model->unbilled_seconds)->toBe(50)
            ->and($model->non_billable_seconds)->toBe(10)
            ->and($model->estimate_seconds)->toBe(3600)
            ->and($model->computed_at->utc()->format('Y-m-d H:i'))->toBe('2030-03-01 12:00')
            ->and($article?->getKey())->toBe($retrospective)
            ->and((new RetrospectiveTimeOverview)->getFillable())->toBe([]);
    });
});
