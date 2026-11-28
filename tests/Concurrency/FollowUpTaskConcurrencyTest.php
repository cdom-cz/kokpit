<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\RoleName;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Process\Process;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * Real parallel PHP processes pressing "create task" for the same follow-up at the same moment (Phase 21, INC-05, D-13,
 * D-14): the action locks the incident row and the follow-up row, returns the task already linked when there is one and
 * otherwise creates exactly one task, so parallel presses must end with one task, one `created` and the rest
 * `alreadyLinked`, all reporting the same task id.
 *
 * Scenario A: four workers press at once. One task of the follow-up's title exists in the project, every worker reports
 * its id, the follow-up is linked to it and one `follow_up_task_created` row exists.
 *
 * Scenario B: the task row is deleted for good (the database clears the link, `task_linked_at` stays); four workers press
 * again and exactly one new task is created and linked.
 *
 * Like the other concurrency suites this file has no RefreshDatabase wrapper on purpose: the workers are other
 * processes, so only committed rows are visible to them and to the assertions. The version rows of the incident are
 * guarded by triggers, so the cleanup disables the user triggers of that table inside one transaction, deletes the
 * rows of the test's own incident, enables the triggers again and asserts that every trigger of the table is enabled.
 */

const FOLLOWUP_TASK_WORKERS = 4;
const FOLLOWUP_TASK_BARRIER_SECONDS = 5.0;
const FOLLOWUP_TASK_TIMEOUT_SECONDS = 120;

/**
 * Bookkeeping for the rows committed by the running test.
 */
function followUpTaskRaceScratch(): ArrayObject
{
    static $scratch = null;

    return $scratch ??= new ArrayObject([
        'admin' => null,
        'role_created' => false,
        'client' => null,
        'project' => null,
        'hub' => null,
        'follow_up' => null,
    ]);
}

/**
 * Commits an Admin, a client with an open project, an incident and a follow-up of it, and returns their ids.
 *
 * @return array{admin: string, project: string, hub: string, follow_up: string}
 */
function followUpTaskRaceArrange(): array
{
    $scratch = followUpTaskRaceScratch();

    $scratch['role_created'] = ! Role::query()->where('name', RoleName::Admin->value)->where('guard_name', 'web')->exists();
    Role::findOrCreate(RoleName::Admin->value, 'web');

    $admin = User::factory()->create(['email' => exampleEmail()]);
    $admin->assignRole(RoleName::Admin->value);
    $scratch['admin'] = $admin->id;

    $client = app(PartnerContext::class)->runAsSystem(static fn (): Client => Client::factory()->create());
    $scratch['client'] = $client->id;

    $project = app(PartnerContext::class)->runAsSystem(static fn (): Project => Project::factory()->create([
        'client_id' => $client->id,
        'key' => Canary::projectKey(),
    ]));
    $scratch['project'] = $project->id;

    // An explicit number keeps the incident counter of the shared test database untouched.
    $hub = KnowledgeFixtures::incident(['incident_number' => random_int(800000, 899999)], $admin);
    $scratch['hub'] = $hub->id;

    $followUp = app(PartnerContext::class)->runAsSystem(static function () use ($hub): IncidentFollowUp {
        $row = new IncidentFollowUp;
        $row->forceFill(['incident_id' => $hub->getKey(), 'title' => 'Example rotate keys'])->save();

        return $row;
    });
    $scratch['follow_up'] = $followUp->id;

    return ['admin' => $admin->id, 'project' => $project->id, 'hub' => $hub->id, 'follow_up' => $followUp->id];
}

/**
 * The number of triggers on the version table that are not enabled. Zero when every guard is in force.
 */
function followUpTaskRaceDisabledTriggers(): int
{
    return (int) DB::selectOne(
        "SELECT count(*) AS n FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid WHERE c.relname = 'knowledge_article_versions' AND NOT t.tgisinternal AND t.tgenabled <> 'O'",
    )->n;
}

/**
 * Removes everything the test committed, in foreign-key order. Returns the number of rows of its own that are left
 * behind plus the number of triggers that are not enabled (zero when the cleanup is complete).
 */
function followUpTaskRaceCleanup(): int
{
    $scratch = followUpTaskRaceScratch();
    $admin = $scratch['admin'];
    $client = $scratch['client'];
    $project = $scratch['project'];
    $hub = $scratch['hub'];

    if ($hub !== null) {
        DB::transaction(static function () use ($hub): void {
            DB::statement('ALTER TABLE knowledge_article_versions DISABLE TRIGGER USER');

            DB::table('incident_follow_ups')->where('incident_id', $hub)->delete();
            DB::table('knowledge_article_versions')->where('article_id', $hub)->delete();
            DB::table('activity_log')->where('subject_type', 'knowledge_article')->where('subject_id', $hub)->delete();
            DB::table('knowledge_articles')->where('id', $hub)->delete();

            DB::statement('ALTER TABLE knowledge_article_versions ENABLE TRIGGER USER');
        });
    }

    if ($project !== null) {
        $taskIds = DB::table('tasks')->where('project_id', $project)->pluck('id')->all();

        DB::table('tasks')->where('project_id', $project)->whereNotNull('parent_id')->delete();
        DB::table('tasks')->where('project_id', $project)->delete();
        DB::table('activity_log')->whereIn('subject_id', $taskIds)->delete();
        DB::table('number_sequences')->where('scope_key', 'task:'.$project)->delete();
        DB::table('project_billing')->where('project_id', $project)->delete();
        DB::table('activity_log')->where('subject_id', $project)->delete();
        DB::table('projects')->where('id', $project)->delete();
    }

    if ($client !== null) {
        DB::table('contacts')->where('client_id', $client)->delete();
        DB::table('activity_log')->where('subject_id', $client)->delete();
        DB::table('clients')->where('id', $client)->delete();
    }

    if ($admin !== null) {
        DB::table('model_has_roles')->where('model_id', $admin)->delete();
        DB::table('activity_log')->where('causer_id', $admin)->orWhere('subject_id', $admin)->delete();
        DB::table('users')->where('id', $admin)->delete();
    }

    if ($scratch['role_created']) {
        DB::table('roles')->where('name', RoleName::Admin->value)->where('guard_name', 'web')->delete();
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();
    app()->forgetScopedInstances();

    $left = 0;
    $left += $hub === null ? 0 : DB::table('knowledge_articles')->where('id', $hub)->count();
    $left += $hub === null ? 0 : DB::table('incident_follow_ups')->where('incident_id', $hub)->count();
    $left += $hub === null ? 0 : DB::table('knowledge_article_versions')->where('article_id', $hub)->count();
    $left += $hub === null ? 0 : DB::table('activity_log')->where('subject_type', 'knowledge_article')->where('subject_id', $hub)->count();
    $left += $project === null ? 0 : DB::table('tasks')->where('project_id', $project)->count();
    $left += $project === null ? 0 : DB::table('projects')->where('id', $project)->count();
    $left += $client === null ? 0 : DB::table('clients')->where('id', $client)->count();
    $left += $admin === null ? 0 : DB::table('users')->where('id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('model_has_roles')->where('model_id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('activity_log')->where('causer_id', $admin)->count();
    $left += followUpTaskRaceDisabledTriggers();

    foreach (['admin', 'client', 'project', 'hub', 'follow_up'] as $key) {
        $scratch[$key] = null;
    }
    $scratch['role_created'] = false;

    return $left;
}

/**
 * Starts one worker per label behind one shared barrier and waits for all of them.
 *
 * @param  array{admin: string, project: string, hub: string, follow_up: string}  $ids
 * @param  list<string>  $labels
 * @return list<array{label: string, created: int, already_linked: int, task_id: string|null, errors: array<string, int>}> the result of each worker, in order
 */
function followUpTaskRaceRun(array $ids, array $labels): array
{
    expect(DB::transactionLevel())->toBe(0, 'the parent must not hold a transaction while workers run');

    $connection = (string) config('database.default');
    $barrier = number_format(microtime(true) + FOLLOWUP_TASK_BARRIER_SECONDS, 6, '.', '');

    $env = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => $connection,
        'DB_HOST' => (string) config("database.connections.{$connection}.host"),
        'DB_PORT' => (string) config("database.connections.{$connection}.port"),
        'DB_DATABASE' => (string) config("database.connections.{$connection}.database"),
        'DB_USERNAME' => (string) config("database.connections.{$connection}.username"),
        'DB_PASSWORD' => (string) config("database.connections.{$connection}.password"),
        'DB_URL' => '',
        'KOKPIT_BARRIER_AT' => $barrier,
    ];

    $processes = [];
    foreach ($labels as $label) {
        $process = new Process(
            [PHP_BINARY, __DIR__.'/followup-task-worker.php', $barrier, $ids['hub'], $ids['follow_up'], $ids['project'], $ids['admin'], $label],
            dirname(__DIR__, 2),
            $env,
        );
        $process->setTimeout(FOLLOWUP_TASK_TIMEOUT_SECONDS);
        $process->start();
        $processes[] = $process;
    }

    $results = [];
    foreach ($processes as $i => $process) {
        $process->wait();

        $result = null;
        foreach (explode("\n", trim($process->getOutput())) as $line) {
            $decoded = json_decode($line, true);

            if (is_array($decoded) && isset($decoded['created'], $decoded['already_linked'], $decoded['label'])) {
                $result = $decoded;
            }
        }

        expect($result)->not->toBeNull("worker {$i} printed no result: {$process->getErrorOutput()}");
        $results[] = $result;
    }

    return $results;
}

/**
 * The labels of the workers of one round.
 *
 * @return list<string>
 */
function followUpTaskRaceLabels(string $prefix): array
{
    $labels = [];

    for ($worker = 1; $worker <= FOLLOWUP_TASK_WORKERS; $worker++) {
        $labels[] = "{$prefix}w{$worker}";
    }

    return $labels;
}

beforeEach(function () {
    Artisan::call('migrate', ['--force' => true]);
});

afterEach(function () {
    $left = followUpTaskRaceCleanup();

    expect($left)->toBe(0, 'the concurrency test left rows or disabled triggers behind');
});

it('creates one task when four processes press create task for the same follow-up at once', function () {
    $ids = followUpTaskRaceArrange();

    $results = followUpTaskRaceRun($ids, followUpTaskRaceLabels('a'));

    $errors = array_filter(array_column($results, 'errors'), static fn (array $errors): bool => $errors !== []);
    $taskIds = array_values(array_unique(array_column($results, 'task_id')));
    $tasks = DB::table('tasks')->where('project_id', $ids['project'])->get(['id', 'title'])->all();
    $link = DB::table('incident_follow_ups')->where('id', $ids['follow_up'])->first(['task_id', 'task_linked_at']);

    expect($errors)->toBe([])
        ->and(array_sum(array_column($results, 'created')))->toBe(1)
        ->and(array_sum(array_column($results, 'already_linked')))->toBe(FOLLOWUP_TASK_WORKERS - 1)
        ->and($taskIds)->toHaveCount(1)
        ->and($tasks)->toHaveCount(1)
        ->and($tasks[0]->title)->toBe('Example rotate keys')
        ->and($tasks[0]->id)->toBe($taskIds[0])
        ->and($link->task_id)->toBe($taskIds[0])
        ->and($link->task_linked_at)->not->toBeNull()
        ->and(DB::table('activity_log')->where('subject_id', $ids['hub'])->where('event', 'follow_up_task_created')->count())->toBe(1);
});

it('creates exactly one new task when the task row was deleted and four processes press again', function () {
    $ids = followUpTaskRaceArrange();

    $first = followUpTaskRaceRun($ids, ['b1']);
    $firstId = $first[0]['task_id'];

    expect($first[0]['created'])->toBe(1)
        ->and($firstId)->not->toBeNull();

    // A hard delete of the task row: the database clears the link and the follow-up keeps its memory (D-14).
    DB::table('tasks')->where('id', $firstId)->delete();

    $cleared = DB::table('incident_follow_ups')->where('id', $ids['follow_up'])->first(['task_id', 'task_linked_at']);

    expect($cleared->task_id)->toBeNull()
        ->and($cleared->task_linked_at)->not->toBeNull();

    $results = followUpTaskRaceRun($ids, followUpTaskRaceLabels('c'));

    $errors = array_filter(array_column($results, 'errors'), static fn (array $errors): bool => $errors !== []);
    $taskIds = array_values(array_unique(array_column($results, 'task_id')));
    $tasks = DB::table('tasks')->where('project_id', $ids['project'])->pluck('id')->all();

    expect($errors)->toBe([])
        ->and(array_sum(array_column($results, 'created')))->toBe(1)
        ->and(array_sum(array_column($results, 'already_linked')))->toBe(FOLLOWUP_TASK_WORKERS - 1)
        ->and($taskIds)->toHaveCount(1)
        ->and($taskIds[0])->not->toBe($firstId)
        ->and($tasks)->toBe([$taskIds[0]])
        ->and(DB::table('incident_follow_ups')->where('id', $ids['follow_up'])->value('task_id'))->toBe($taskIds[0])
        ->and(DB::table('activity_log')->where('subject_id', $ids['hub'])->where('event', 'follow_up_task_created')->count())->toBe(2);
});
