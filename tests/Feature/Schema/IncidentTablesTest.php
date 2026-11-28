<?php

declare(strict_types=1);

use App\Domain\Knowledge\Enums\FollowUpStatus;
use App\Domain\Knowledge\Models\IncidentFollowUp;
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
