<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\RoleName;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Process\Process;
use Tests\Support\Canary;

/*
 * Real parallel PHP processes opening the retrospective of one project at the same moment (RETRO-01, D-15, T-21-31,
 * T-21-34): every call takes the per-project advisory lock, reads the live retrospective and creates one only when
 * there is none, so four creators behind one barrier must end with one live retrospective, one version row and one
 * time-overview row, one `created` result and three `opened` results carrying the same article id. The project row is
 * never locked, which the gate of the plan and this suite together guard.
 *
 * Like the other concurrency suites this file has no RefreshDatabase wrapper on purpose: the workers are other
 * processes, so only committed rows are visible to them and to the assertions. The version rows are guarded by
 * triggers, so the cleanup disables the user triggers of that table inside one transaction, deletes the rows of the
 * test's own articles, enables the triggers again and asserts that every trigger of the table is enabled.
 */

const RETROSPECTIVE_CONCURRENCY_WORKERS = 4;
const RETROSPECTIVE_CONCURRENCY_BARRIER_SECONDS = 5.0;
const RETROSPECTIVE_CONCURRENCY_TIMEOUT_SECONDS = 120;

/**
 * Bookkeeping for the rows committed by the running test.
 */
function retrospectiveConcurrencyScratch(): ArrayObject
{
    static $scratch = null;

    return $scratch ??= new ArrayObject([
        'client' => null,
        'project' => null,
        'admin' => null,
        'role_created' => false,
    ]);
}

/**
 * Commits an Admin, a client and a project, remembering what the cleanup has to undo.
 *
 * @return array{project: string, admin: string}
 */
function retrospectiveConcurrencyArrange(): array
{
    $scratch = retrospectiveConcurrencyScratch();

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

    return ['project' => $project->id, 'admin' => $admin->id];
}

/**
 * The number of triggers on the version table that are not enabled. Zero when every guard is in force.
 */
function retrospectiveConcurrencyDisabledTriggers(): int
{
    return (int) DB::selectOne(
        "SELECT count(*) AS n FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid WHERE c.relname = 'knowledge_article_versions' AND NOT t.tgisinternal AND t.tgenabled <> 'O'",
    )->n;
}

/**
 * Removes everything the test committed, in foreign-key order, and returns the number of rows of its own that are left
 * behind plus the number of triggers that are not enabled (zero when the cleanup is complete).
 */
function retrospectiveConcurrencyCleanup(): int
{
    $scratch = retrospectiveConcurrencyScratch();
    $project = $scratch['project'];
    $client = $scratch['client'];
    $admin = $scratch['admin'];

    $articles = $project === null ? [] : DB::table('knowledge_articles')->where('project_id', $project)->pluck('id')->all();

    if ($articles !== []) {
        DB::transaction(static function () use ($articles): void {
            DB::statement('ALTER TABLE knowledge_article_versions DISABLE TRIGGER USER');

            DB::table('retrospective_time_overviews')->whereIn('retrospective_id', $articles)->delete();
            DB::table('knowledge_article_versions')->whereIn('article_id', $articles)->delete();
            DB::table('activity_log')->where('subject_type', 'knowledge_article')->whereIn('subject_id', $articles)->delete();
            DB::table('knowledge_articles')->whereIn('id', $articles)->delete();

            DB::statement('ALTER TABLE knowledge_article_versions ENABLE TRIGGER USER');
        });
    }

    if ($project !== null) {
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
    $left += $articles === [] ? 0 : DB::table('knowledge_articles')->whereIn('id', $articles)->count();
    $left += $articles === [] ? 0 : DB::table('knowledge_article_versions')->whereIn('article_id', $articles)->count();
    $left += $articles === [] ? 0 : DB::table('retrospective_time_overviews')->whereIn('retrospective_id', $articles)->count();
    $left += $project === null ? 0 : DB::table('projects')->where('id', $project)->count();
    $left += $client === null ? 0 : DB::table('clients')->where('id', $client)->count();
    $left += $admin === null ? 0 : DB::table('users')->where('id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('model_has_roles')->where('model_id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('activity_log')->where('causer_id', $admin)->count();
    $left += retrospectiveConcurrencyDisabledTriggers();

    $scratch['project'] = $scratch['client'] = $scratch['admin'] = null;
    $scratch['role_created'] = false;

    return $left;
}

/**
 * Starts one worker per label behind one shared barrier and waits for all of them.
 *
 * @param  list<string>  $labels
 * @return list<array{label: string, created: bool, article: string|null, errors: array<string, int>}> the result of each worker, in order
 */
function retrospectiveConcurrencyRun(string $adminId, string $projectId, array $labels): array
{
    expect(DB::transactionLevel())->toBe(0, 'the parent must not hold a transaction while workers run');

    $connection = (string) config('database.default');
    $barrier = number_format(microtime(true) + RETROSPECTIVE_CONCURRENCY_BARRIER_SECONDS, 6, '.', '');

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
            [PHP_BINARY, __DIR__.'/retrospective-worker.php', $barrier, $projectId, $adminId, $label],
            dirname(__DIR__, 2),
            $env,
        );
        $process->setTimeout(RETROSPECTIVE_CONCURRENCY_TIMEOUT_SECONDS);
        $process->start();
        $processes[] = $process;
    }

    $results = [];
    foreach ($processes as $i => $process) {
        $process->wait();

        $result = null;
        foreach (explode("\n", trim($process->getOutput())) as $line) {
            $decoded = json_decode($line, true);

            if (is_array($decoded) && isset($decoded['created'], $decoded['label'])) {
                $result = $decoded;
            }
        }

        expect($result)->not->toBeNull("worker {$i} printed no result: {$process->getErrorOutput()}");
        $results[] = $result;
    }

    return $results;
}

beforeEach(function () {
    Artisan::call('migrate', ['--force' => true]);
});

afterEach(function () {
    $left = retrospectiveConcurrencyCleanup();

    expect($left)->toBe(0, 'the concurrency test left rows or disabled triggers behind');
});

it('ends parallel creates for one project with one live retrospective, one version and one overview', function () {
    $arranged = retrospectiveConcurrencyArrange();

    $labels = [];
    for ($worker = 1; $worker <= RETROSPECTIVE_CONCURRENCY_WORKERS; $worker++) {
        $labels[] = "w{$worker}";
    }

    $results = retrospectiveConcurrencyRun($arranged['admin'], $arranged['project'], $labels);

    $errors = array_filter(array_column($results, 'errors'), static fn (array $errors): bool => $errors !== []);
    $created = array_filter($results, static fn (array $result): bool => $result['created'] === true);
    $opened = array_filter($results, static fn (array $result): bool => $result['created'] === false);
    $ids = array_unique(array_column($results, 'article'));

    $rows = DB::table('knowledge_articles')->where('project_id', $arranged['project'])->where('kind', 'retrospective')->get(['id', 'deleted_at']);
    $articleId = (string) $rows->first()?->id;

    expect($errors)->toBe([])
        ->and($created)->toHaveCount(1)
        ->and($opened)->toHaveCount(RETROSPECTIVE_CONCURRENCY_WORKERS - 1)
        ->and($ids)->toHaveCount(1)
        ->and($rows)->toHaveCount(1)
        ->and($rows->first()->deleted_at)->toBeNull()
        ->and($ids[array_key_first($ids)])->toBe($articleId)
        ->and(DB::table('knowledge_article_versions')->where('article_id', $articleId)->count())->toBe(1)
        ->and(DB::table('retrospective_time_overviews')->where('retrospective_id', $articleId)->count())->toBe(1);
});
