<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\RoleName;
use App\Domain\Knowledge\Actions\ArticleKindColumns;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Process\Process;

/*
 * Real parallel PHP processes creating incidents through SaveArticle::createOfKind() (Phase 21, INC-04, D-07): every
 * creation locks the counter row of the series `incident:all` inside the creating transaction and holds it to commit,
 * so parallel creators must get numbers without a duplicate and without a gap, and a creator that fails after it took
 * a number must give the number back by its rollback.
 *
 * Scenario: four workers create five incidents each and one more worker, behind the same barrier, takes a number for
 * every one of its five creations and then fails (the test allocator throws after the allocation). The run ends with
 * twenty stored incidents whose numbers are the contiguous range after the starting value of the counter, no duplicate,
 * the failing worker holding none of them, and the counter exactly twenty higher than before.
 *
 * Like the other concurrency suites this file has no RefreshDatabase wrapper on purpose: the workers are other
 * processes, so only committed rows are visible to them and to the assertions. The version rows are guarded by
 * triggers, so the cleanup disables the user triggers of that table inside one transaction, deletes the rows of the
 * test's own incidents, enables the triggers again and asserts that every trigger of the table is enabled. The counter
 * row is put back as it was found.
 */

const INCIDENT_RACE_WORKERS = 4;
const INCIDENT_RACE_PER_WORKER = 5;
const INCIDENT_RACE_BARRIER_SECONDS = 5.0;
const INCIDENT_RACE_TIMEOUT_SECONDS = 180;

/**
 * Bookkeeping for the rows committed by the running test.
 */
function incidentRaceScratch(): ArrayObject
{
    static $scratch = null;

    return $scratch ??= new ArrayObject([
        'admin' => null,
        'role_created' => false,
        'counter_existed' => true,
        'counter_start' => null,
    ]);
}

/**
 * Commits an Admin and returns it, remembering what the cleanup has to undo.
 */
function incidentRaceAdmin(): User
{
    $scratch = incidentRaceScratch();

    $scratch['role_created'] = ! Role::query()->where('name', RoleName::Admin->value)->where('guard_name', 'web')->exists();
    Role::findOrCreate(RoleName::Admin->value, 'web');

    $admin = User::factory()->create(['email' => exampleEmail()]);
    $admin->assignRole(RoleName::Admin->value);
    $scratch['admin'] = $admin->id;

    return $admin;
}

/**
 * The next number of the incident series as stored now (1 when the series has no counter row yet), remembering what
 * the cleanup has to put back.
 */
function incidentRaceCounterStart(): int
{
    $scratch = incidentRaceScratch();
    $value = DB::table('number_sequences')->where('scope_key', ArticleKindColumns::INCIDENT_SEQUENCE)->value('next_value');

    $scratch['counter_existed'] = $value !== null;
    $scratch['counter_start'] = $value === null ? 1 : (int) $value;

    return $scratch['counter_start'];
}

/**
 * The ids of the incidents the test's own Admin created (the author of their first version).
 *
 * @return list<string>
 */
function incidentRaceArticles(): array
{
    $admin = incidentRaceScratch()['admin'];

    if ($admin === null) {
        return [];
    }

    return DB::table('knowledge_article_versions')
        ->where('author_id', $admin)
        ->pluck('article_id')
        ->unique()
        ->values()
        ->all();
}

/**
 * The number of triggers on the version table that are not enabled. Zero when every guard is in force.
 */
function incidentRaceDisabledTriggers(): int
{
    return (int) DB::selectOne(
        "SELECT count(*) AS n FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid WHERE c.relname = 'knowledge_article_versions' AND NOT t.tgisinternal AND t.tgenabled <> 'O'",
    )->n;
}

/**
 * Removes everything the test committed. The version table is opened inside one transaction, so a failure leaves its
 * triggers as they were. Returns the number of rows of its own that are left behind plus the number of triggers that
 * are not enabled (zero when the cleanup is complete).
 */
function incidentRaceCleanup(): int
{
    $scratch = incidentRaceScratch();
    $admin = $scratch['admin'];
    $articles = incidentRaceArticles();

    if ($articles !== []) {
        DB::transaction(static function () use ($articles): void {
            DB::statement('ALTER TABLE knowledge_article_versions DISABLE TRIGGER USER');

            DB::table('knowledge_article_versions')->whereIn('article_id', $articles)->delete();
            DB::table('activity_log')->where('subject_type', 'knowledge_article')->whereIn('subject_id', $articles)->delete();
            DB::table('knowledge_articles')->whereIn('id', $articles)->delete();

            DB::statement('ALTER TABLE knowledge_article_versions ENABLE TRIGGER USER');
        });
    }

    if ($scratch['counter_start'] !== null) {
        if ($scratch['counter_existed']) {
            DB::table('number_sequences')->where('scope_key', ArticleKindColumns::INCIDENT_SEQUENCE)->update(['next_value' => $scratch['counter_start']]);
        } else {
            DB::table('number_sequences')->where('scope_key', ArticleKindColumns::INCIDENT_SEQUENCE)->delete();
        }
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
    $left += $articles === [] ? 0 : DB::table('knowledge_articles')->whereIn('id', $articles)->count();
    $left += $articles === [] ? 0 : DB::table('knowledge_article_versions')->whereIn('article_id', $articles)->count();
    $left += $articles === [] ? 0 : DB::table('activity_log')->where('subject_type', 'knowledge_article')->whereIn('subject_id', $articles)->count();
    $left += $admin === null ? 0 : DB::table('users')->where('id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('model_has_roles')->where('model_id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('activity_log')->where('causer_id', $admin)->count();
    $left += incidentRaceDisabledTriggers();

    $scratch['admin'] = null;
    $scratch['role_created'] = false;
    $scratch['counter_existed'] = true;
    $scratch['counter_start'] = null;

    return $left;
}

/**
 * The environment every worker process gets: the test database of this process, a shared barrier.
 *
 * @return array<string, string>
 */
function incidentRaceEnv(string $barrier): array
{
    $connection = (string) config('database.default');

    return [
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
}

/**
 * Starts one worker per job behind one shared barrier and waits for all of them.
 *
 * @param  list<array{label: string, count: int, failing: bool}>  $jobs
 * @return list<array{exit: int|null, result: array{label: string, numbers: list<int>, planned: int, errors: array<string, int>}|null, stderr: string}>
 */
function incidentRaceRun(string $adminId, array $jobs): array
{
    expect(DB::transactionLevel())->toBe(0, 'the parent must not hold a transaction while workers run');

    $barrier = number_format(microtime(true) + INCIDENT_RACE_BARRIER_SECONDS, 6, '.', '');
    $env = incidentRaceEnv($barrier);

    $processes = [];
    foreach ($jobs as $job) {
        $command = [PHP_BINARY, __DIR__.'/incident-worker.php', $barrier, $adminId, $job['label'], (string) $job['count']];

        if ($job['failing']) {
            $command[] = '--fail-after-allocation';
        }

        $process = new Process($command, dirname(__DIR__, 2), $env);
        $process->setTimeout(INCIDENT_RACE_TIMEOUT_SECONDS);
        $process->start();
        $processes[] = $process;
    }

    $results = [];
    foreach ($processes as $process) {
        $process->wait();

        $result = null;
        foreach (explode("\n", trim($process->getOutput())) as $line) {
            $decoded = json_decode($line, true);

            if (is_array($decoded) && isset($decoded['label'], $decoded['numbers'], $decoded['planned'])) {
                $result = $decoded;
            }
        }

        $results[] = ['exit' => $process->getExitCode(), 'result' => $result, 'stderr' => $process->getErrorOutput()];
    }

    return $results;
}

beforeEach(function () {
    Artisan::call('migrate', ['--force' => true]);
});

afterEach(function () {
    $left = incidentRaceCleanup();

    expect($left)->toBe(0, 'the concurrency test left rows or disabled triggers behind');
});

it('hands out a contiguous, duplicate-free INC series to parallel creators and takes back the numbers of a rolled-back one', function () {
    $admin = incidentRaceAdmin();
    $start = incidentRaceCounterStart();

    $jobs = [];
    for ($worker = 1; $worker <= INCIDENT_RACE_WORKERS; $worker++) {
        $jobs[] = ['label' => "w{$worker}", 'count' => INCIDENT_RACE_PER_WORKER, 'failing' => false];
    }
    $jobs[] = ['label' => 'fail', 'count' => INCIDENT_RACE_PER_WORKER, 'failing' => true];

    $results = incidentRaceRun($admin->id, $jobs);

    foreach ($results as $i => $run) {
        expect($run['result'])->not->toBeNull("worker {$i} printed no result: {$run['stderr']}")
            ->and($run['exit'])->toBe(0, "worker {$i} failed: {$run['stderr']}")
            ->and($run['result']['errors'])->toBe([], "worker {$i} reported errors");
    }

    $normal = array_slice($results, 0, INCIDENT_RACE_WORKERS);
    $failing = $results[INCIDENT_RACE_WORKERS]['result'];
    $total = INCIDENT_RACE_WORKERS * INCIDENT_RACE_PER_WORKER;

    // Every normal worker stored all of its incidents; the failing one stored none and failed every time.
    foreach ($normal as $run) {
        expect($run['result']['numbers'])->toHaveCount(INCIDENT_RACE_PER_WORKER)
            ->and($run['result']['planned'])->toBe(0);
    }

    expect($failing['numbers'])->toBe([])
        ->and($failing['planned'])->toBe(INCIDENT_RACE_PER_WORKER);

    // The numbers the workers report are the contiguous range after the starting value, each of them once.
    $reported = array_merge(...array_map(static fn (array $run): array => $run['result']['numbers'], $normal));
    sort($reported);

    expect($reported)->toBe(range($start, $start + $total - 1));

    // The rows agree with the reports: twenty incidents of the test's Admin, the same numbers, none of the failed ones.
    $rows = DB::table('knowledge_articles')
        ->whereIn('id', incidentRaceArticles())
        ->where('kind', 'incident')
        ->orderBy('incident_number')
        ->pluck('incident_number')
        ->map(static fn (mixed $number): int => (int) $number)
        ->all();

    expect($rows)->toBe(range($start, $start + $total - 1))
        ->and(array_unique($rows))->toHaveCount($total)
        ->and((int) DB::table('number_sequences')->where('scope_key', ArticleKindColumns::INCIDENT_SEQUENCE)->value('next_value'))->toBe($start + $total);
});

it('refuses to run a worker against a database that is not a test database', function () {
    $process = new Process(
        [PHP_BINARY, __DIR__.'/incident-worker.php', number_format(microtime(true), 6, '.', ''), (string) Str::uuid(), 'guard', '1'],
        dirname(__DIR__, 2),
        ['APP_ENV' => 'testing', 'DB_DATABASE' => 'scratch_db', 'DB_URL' => ''],
    );
    $process->setTimeout(INCIDENT_RACE_TIMEOUT_SECONDS);
    $process->run();

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getErrorOutput())->toContain('_test');
});
