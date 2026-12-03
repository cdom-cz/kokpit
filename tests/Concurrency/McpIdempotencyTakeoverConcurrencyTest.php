<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\RoleName;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Tasks\Board\TaskBoard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Process\Process;
use Tests\Support\ApiFixtures;
use Tests\Support\Canary;

/*
 * The stale-lock takeover of a slow `create_task` call (Phase 24, MCP-03, MCP-06; D-12, D-31, review WR-01): a call that is
 * slower than `kokpit.api.idempotency_stale_lock_seconds` loses its claim to a retry with the same key, and exactly one
 * task must exist afterwards. On the code before plan 24-12 the same run leaves two tasks, because the work committed
 * before the claim was completed and the overtaken call stored its result anyway.
 *
 * The run is deterministic. The parent holds the task board advisory lock ({@see TaskBoard::LOCK_KEY}) in an open
 * transaction, so worker A claims the key, starts its create_task and waits for the lock past the stale-lock time (1
 * second). Worker B, started 3 seconds after A is seen waiting, takes the claim over and waits for the lock too. Only then
 * does the parent commit, so both create_task calls run: whichever gets the lock first either completes the claim (B) or
 * finds it moved and rolls back (A), and the other one does the opposite. A third worker afterwards replays the result.
 *
 * This suite has no RefreshDatabase wrapper on purpose: the workers are other processes, so only committed rows are
 * visible to them and to the assertions. Every test commits an Admin, an OAuth client with an access token, a client and a
 * project, and removes all of it again in afterEach (foreign-key order), then asserts that nothing of it remains. Helpers
 * carry the prefix `mcpTakeover`, because Pest loads every test file into one namespace. Every value is fictional.
 */

const MCP_TAKEOVER_STALE_LOCK_SECONDS = 1;
const MCP_TAKEOVER_HOLD_SECONDS = 3.0;
const MCP_TAKEOVER_WAIT_TIMEOUT_SECONDS = 60.0;
const MCP_TAKEOVER_TIMEOUT_SECONDS = 180;

/**
 * Bookkeeping for the rows committed by the running test and the processes it started.
 */
function mcpTakeoverScratch(): ArrayObject
{
    static $scratch = null;

    return $scratch ??= new ArrayObject([
        'client' => null,
        'project' => null,
        'admin' => null,
        'token' => null,
        'title' => null,
        'role_created' => false,
        'processes' => [],
    ]);
}

/**
 * Commits an Admin with an OAuth access token, a client and a project, the way a system run would.
 *
 * @return array{token: string, client_id: string, project: string, project_key: string, title: string}
 */
function mcpTakeoverArrange(): array
{
    $scratch = mcpTakeoverScratch();

    $scratch['role_created'] = ! Role::query()->where('name', RoleName::Admin->value)->where('guard_name', 'web')->exists();
    Role::findOrCreate(RoleName::Admin->value, 'web');

    $admin = User::factory()->create(['email' => exampleEmail()]);
    $admin->assignRole(RoleName::Admin->value);
    $scratch['admin'] = $admin->id;

    $oauthClient = ApiFixtures::mcpClient();
    $clientId = (string) $oauthClient->getKey();
    $scratch['token'] = $clientId;
    $plain = ApiFixtures::mcpToken($admin, client: $oauthClient);

    $client = app(PartnerContext::class)->runAsSystem(static fn (): Client => Client::factory()->create());
    $scratch['client'] = $client->id;

    $project = app(PartnerContext::class)->runAsSystem(static fn (): Project => Project::factory()->create([
        'client_id' => $client->id,
        'key' => Canary::projectKey(),
    ]));
    $scratch['project'] = $project->id;

    // The title of every task of this test: unique to the run, so the count of its tasks is the count of the run.
    $title = 'Fictional takeover task '.bin2hex(random_bytes(4));
    $scratch['title'] = $title;

    return ['token' => $plain, 'client_id' => $clientId, 'project' => $project->id, 'project_key' => $project->key, 'title' => $title];
}

/**
 * Removes everything the test committed, in foreign-key order, and returns the number of rows of its own that are left
 * behind (zero when the cleanup is complete). A transaction the test left open is rolled back first, and a worker that
 * is still running is stopped.
 */
function mcpTakeoverCleanup(): int
{
    $scratch = mcpTakeoverScratch();

    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    foreach ($scratch['processes'] as $process) {
        if ($process->isRunning()) {
            $process->stop(0);
        }
    }

    $scratch['processes'] = [];

    $project = $scratch['project'];
    $client = $scratch['client'];
    $admin = $scratch['admin'];
    $token = $scratch['token'];

    $tasks = $project === null ? [] : DB::table('tasks')->where('project_id', $project)->pluck('id')->all();

    if ($project !== null) {
        DB::table('tasks')->where('project_id', $project)->whereNotNull('parent_id')->delete();
        DB::table('activity_log')->where('subject_type', 'task')->whereIn('subject_id', $tasks)->delete();
        DB::table('tasks')->where('project_id', $project)->delete();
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

    if ($token !== null) {
        // The delete of the client cascades to its access tokens.
        DB::table('api_idempotency_keys')->where('oauth_client_id', $token)->delete();
        DB::table('oauth_clients')->where('id', $token)->delete();
    }

    if ($admin !== null) {
        DB::table('notifications')->where('notifiable_id', $admin)->delete();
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
    $left += $project === null ? 0 : DB::table('tasks')->where('project_id', $project)->count();
    $left += $project === null ? 0 : DB::table('number_sequences')->where('scope_key', 'task:'.$project)->count();
    $left += $project === null ? 0 : DB::table('projects')->where('id', $project)->count();
    $left += $client === null ? 0 : DB::table('clients')->where('id', $client)->count();
    $left += $token === null ? 0 : DB::table('api_idempotency_keys')->where('oauth_client_id', $token)->count();
    $left += $token === null ? 0 : DB::table('oauth_access_tokens')->where('client_id', $token)->count();
    $left += $token === null ? 0 : DB::table('oauth_clients')->where('id', $token)->count();
    $left += $admin === null ? 0 : DB::table('users')->where('id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('model_has_roles')->where('model_id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('activity_log')->where('causer_id', $admin)->count();

    $scratch['project'] = $scratch['client'] = $scratch['admin'] = $scratch['token'] = $scratch['title'] = null;
    $scratch['role_created'] = false;

    return $left;
}

/**
 * The environment of a worker: the test database of this process.
 *
 * @return array<string, string>
 */
function mcpTakeoverEnv(): array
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
    ];
}

/**
 * Starts one worker that sends one create_task call, without waiting for it.
 *
 * @param  array<string, mixed>  $arguments
 */
function mcpTakeoverStart(string $token, array $arguments): Process
{
    $process = new Process(
        [PHP_BINARY, __DIR__.'/mcp-idempotency-takeover-worker.php', $token, 'create_task', json_encode($arguments, JSON_THROW_ON_ERROR), (string) MCP_TAKEOVER_STALE_LOCK_SECONDS],
        dirname(__DIR__, 2),
        mcpTakeoverEnv(),
    );
    $process->setTimeout(MCP_TAKEOVER_TIMEOUT_SECONDS);
    $process->start();

    mcpTakeoverScratch()['processes'] = [...mcpTakeoverScratch()['processes'], $process];

    return $process;
}

/**
 * The summary line of a finished worker.
 *
 * @return array{exit: int|null, summary: array{pid: int, status: int, is_error: bool, structured: array<string, mixed>|null, text: string, error: string|null}|null, stderr: string}
 */
function mcpTakeoverResult(Process $process): array
{
    $process->wait();

    $decoded = json_decode(trim($process->getOutput()), true);

    return [
        'exit' => $process->getExitCode(),
        'summary' => is_array($decoded) && isset($decoded['pid'], $decoded['status'], $decoded['is_error']) ? $decoded : null,
        'stderr' => $process->getErrorOutput(),
    ];
}

/**
 * The number of backends of this database that wait for a lock (the advisory lock of the board).
 */
function mcpTakeoverWaiting(): int
{
    // The parent polls inside its own transaction, which caches the statistics snapshot from the first read on:
    // without clearing it the parent would never see a backend that connected after that first read.
    DB::select('select pg_stat_clear_snapshot()');

    return (int) DB::selectOne(
        "SELECT count(*) AS n FROM pg_stat_activity WHERE datname = current_database() AND pid <> pg_backend_pid() AND wait_event_type = 'Lock' AND wait_event = 'advisory'",
    )->n;
}

/**
 * Polls until the given number of backends wait for the board lock, or until a worker that is expected to wait is gone.
 *
 * @param  list<Process>  $mustStillRun
 * @return bool true when the number of waiting backends was reached, false when a worker finished first
 */
function mcpTakeoverAwaitWaiting(int $expected, array $mustStillRun): bool
{
    $deadline = microtime(true) + MCP_TAKEOVER_WAIT_TIMEOUT_SECONDS;

    while (mcpTakeoverWaiting() < $expected) {
        foreach ($mustStillRun as $process) {
            if (! $process->isRunning()) {
                return false;
            }
        }

        if (microtime(true) > $deadline) {
            throw new RuntimeException("timeout: fewer than {$expected} backend(s) waited for the board lock within ".MCP_TAKEOVER_WAIT_TIMEOUT_SECONDS.' seconds');
        }

        usleep(50_000);
    }

    return true;
}

beforeEach(function () {
    Artisan::call('migrate', ['--force' => true]);
});

afterEach(function () {
    $left = mcpTakeoverCleanup();

    expect($left)->toBe(0, 'the concurrency test left rows of its own behind');
});

it('leaves exactly one task when a create_task slower than the stale lock is taken over by a retry with the same key', function () {
    ['token' => $token, 'client_id' => $clientId, 'project' => $projectId, 'project_key' => $projectKey, 'title' => $title] = mcpTakeoverArrange();

    $key = 'mcp-takeover-key-1';
    $arguments = ['project' => $projectKey, 'title' => $title, 'idempotency_key' => $key];

    expect(DB::transactionLevel())->toBe(0, 'the parent must not hold a transaction before the lock is taken');

    // The parent holds the board lock, so every create_task of a worker waits for it.
    DB::beginTransaction();
    DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [TaskBoard::LOCK_KEY]);

    $a = mcpTakeoverStart($token, $arguments);

    if (! mcpTakeoverAwaitWaiting(1, [$a])) {
        DB::rollBack();

        throw new RuntimeException('worker A never reached the board lock: '.json_encode(mcpTakeoverResult($a)));
    }

    // A is in flight with its claim taken; let it become stale (stale lock 1 second, claim time is cut to whole seconds).
    usleep((int) (MCP_TAKEOVER_HOLD_SECONDS * 1_000_000));

    $b = mcpTakeoverStart($token, $arguments);

    if (! mcpTakeoverAwaitWaiting(2, [$a, $b])) {
        DB::rollBack();

        throw new RuntimeException('B did not take over: '.json_encode(mcpTakeoverResult($b)));
    }

    DB::commit();

    $results = [mcpTakeoverResult($a), mcpTakeoverResult($b)];

    // A third call after both: the stored result is replayed.
    $third = mcpTakeoverResult(mcpTakeoverStart($token, $arguments));

    foreach ([...$results, $third] as $result) {
        expect($result['summary'])->not->toBeNull("worker produced no summary: {$result['stderr']}")
            ->and($result['exit'])->toBe(0, "worker failed: {$result['stderr']} ".json_encode($result['summary']))
            ->and($result['summary']['status'])->toBe(200, 'unexpected answer '.json_encode($result['summary']));
    }

    $summaries = collect($results)->pluck('summary');
    $succeeded = $summaries->where('is_error', false);
    $refused = $summaries->where('is_error', true);

    expect($succeeded)->toHaveCount(1, 'exactly one of the two calls succeeds: '.json_encode($summaries->all()))
        ->and($refused)->toHaveCount(1);

    expect(str_contains($refused->first()['text'], __('mcp.errors.idempotency_in_progress')))->toBeTrue('unexpected refusal '.json_encode($refused->first()));

    $taskId = (string) ($succeeded->first()['structured']['id'] ?? '');

    $tasks = DB::table('tasks')->where('project_id', $projectId)->where('title', $title)->pluck('id')->all();
    $stored = DB::table('api_idempotency_keys')->where('oauth_client_id', $clientId)->where('key', $key)->get();

    expect($taskId)->not->toBe('')
        ->and($tasks)->toBe([$taskId])
        ->and($stored)->toHaveCount(1)
        ->and($stored->first()->completed_at)->not->toBeNull()
        ->and((string) (json_decode((string) $stored->first()->response_body, true)['id'] ?? ''))->toBe($taskId)
        ->and($third['summary']['is_error'])->toBeFalse()
        ->and((string) ($third['summary']['structured']['id'] ?? ''))->toBe($taskId)
        ->and((int) DB::table('number_sequences')->where('scope_key', 'task:'.$projectId)->value('next_value'))->toBe(2);
});

it('refuses to run against a database that is not a test database', function () {
    ['token' => $token, 'project_key' => $projectKey, 'title' => $title, 'project' => $projectId] = mcpTakeoverArrange();

    $process = new Process(
        [PHP_BINARY, __DIR__.'/mcp-idempotency-takeover-worker.php', $token, 'create_task', json_encode(['project' => $projectKey, 'title' => $title], JSON_THROW_ON_ERROR), '1'],
        dirname(__DIR__, 2),
        ['APP_ENV' => 'testing', 'DB_DATABASE' => 'scratch_db', 'DB_URL' => ''],
    );
    $process->setTimeout(MCP_TAKEOVER_TIMEOUT_SECONDS);
    $process->run();

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getErrorOutput())->toContain('_test')
        ->and(DB::table('tasks')->where('project_id', $projectId)->count())->toBe(0);
});
