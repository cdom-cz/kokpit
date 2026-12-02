<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\RoleName;
use App\Domain\Knowledge\Actions\ArticleKindColumns;
use App\Domain\Knowledge\Actions\ChangeIncidentCauses;
use App\Domain\Knowledge\Actions\ChangeIncidentFollowUps;
use App\Domain\Knowledge\Actions\ChangeIncidentTimeline;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Process\Process;
use Tests\Support\ApiFixtures;
use Tests\Support\KnowledgeFixtures;

/*
 * Real parallel PHP processes calling `update_incident_row` over POST /mcp on different fields of one row (Phase 24,
 * MCP-03, D-09, PD-24-13, review WR-03): the tool promises that the fields a call omits keep their stored values, so
 * the stored row must be read and merged under the hub row lock the row Actions take. Before the fix, both calls read
 * the row before that lock, and the call that committed second wrote the old value of the other call's field back.
 *
 * The test makes the race deterministic instead of hoping for a collision: the parent process holds the row lock of the
 * hub, two workers start behind one barrier, each changing one of the two fields, and the parent releases the lock only
 * after both backends are seen waiting for a lock. On the code before the fix both workers had already read the stored
 * row by then (so the second write restored the first field's old value); on the fixed code the read waits for the lock
 * and the second call merges over the first one's committed change.
 *
 * Three rounds, each on one row and two fields: a cause (state and text), a timeline entry (occurred_at and text) and a
 * follow-up (status and title). Every round ends with both new values stored and two audit rows for the row.
 *
 * This suite has no RefreshDatabase wrapper on purpose: the workers are other processes, so only committed rows are
 * visible to them and to the assertions. The test commits an Admin, an OAuth access token, an incident hub with its rows and the
 * counter row of the incident series, and removes all of it again in afterEach (the version table opened inside one
 * transaction like the other knowledge concurrency suites, the counter put back as it was found), then asserts that
 * nothing of it remains. Helpers carry the prefix `mcpIncidentRow`, because Pest loads every test file into one
 * namespace. Every value is fictional.
 */

const MCP_INCIDENT_ROW_BARRIER_SECONDS = 3.0;
const MCP_INCIDENT_ROW_TIMEOUT_SECONDS = 180;
const MCP_INCIDENT_ROW_LOCK_WAIT_SECONDS = 60.0;

/**
 * Bookkeeping for the rows committed by the running test.
 */
function mcpIncidentRowScratch(): ArrayObject
{
    static $scratch = null;

    return $scratch ??= new ArrayObject([
        'admin' => null,
        'token' => null,
        'hub' => null,
        'role_created' => false,
        'counter_existed' => true,
        'counter_start' => null,
    ]);
}

/**
 * Commits an Admin, an OAuth access token and an incident hub with one cause, one timeline entry and one
 * follow-up, written through the Actions of the panel as the Admin.
 *
 * @return array{token: string, hub: string, cause: string, timeline: string, follow_up: string}
 */
function mcpIncidentRowArrange(): array
{
    $scratch = mcpIncidentRowScratch();

    $scratch['role_created'] = ! Role::query()->where('name', RoleName::Admin->value)->where('guard_name', 'web')->exists();
    Role::findOrCreate(RoleName::Admin->value, 'web');

    $admin = User::factory()->create(['email' => exampleEmail()]);
    $admin->assignRole(RoleName::Admin->value);
    $scratch['admin'] = $admin->id;

    $oauthClient = ApiFixtures::mcpClient();
    $scratch['token'] = (string) $oauthClient->getKey();
    $plain = ApiFixtures::mcpToken($admin, client: $oauthClient);

    $value = DB::table('number_sequences')->where('scope_key', ArticleKindColumns::INCIDENT_SEQUENCE)->value('next_value');
    $scratch['counter_existed'] = $value !== null;
    $scratch['counter_start'] = $value === null ? 1 : (int) $value;

    // The Actions and the model scope want a signed-in Admin, like a request of the panel.
    auth()->setUser($admin);

    $hub = KnowledgeFixtures::incident(['title' => 'Fictional concurrent incident '.bin2hex(random_bytes(4))], $admin);
    $scratch['hub'] = (string) $hub->getKey();

    $cause = app(ChangeIncidentCauses::class)->add($admin, $hub, 'hypothesis', 'Fictional original hypothesis.');
    $timeline = app(ChangeIncidentTimeline::class)->add($admin, $hub, CarbonImmutable::parse('2026-11-30 20:20:00', 'UTC'), 'Fictional original event.');
    $followUp = app(ChangeIncidentFollowUps::class)->add($admin, $hub, 'Fictional original task', 'Fictional original details.', '2026-12-05');

    return [
        'token' => $plain,
        'hub' => $scratch['hub'],
        'cause' => (string) $cause->getKey(),
        'timeline' => (string) $timeline->getKey(),
        'follow_up' => (string) $followUp->getKey(),
    ];
}

/**
 * The number of triggers on the version table that are not enabled. Zero when every guard is in force.
 */
function mcpIncidentRowDisabledTriggers(): int
{
    return (int) DB::selectOne(
        "SELECT count(*) AS n FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid WHERE c.relname = 'knowledge_article_versions' AND NOT t.tgisinternal AND t.tgenabled <> 'O'",
    )->n;
}

/**
 * Removes everything the test committed and returns the number of rows of its own that are left behind plus the number
 * of triggers that are not enabled (zero when the cleanup is complete).
 */
function mcpIncidentRowCleanup(): int
{
    $scratch = mcpIncidentRowScratch();
    $admin = $scratch['admin'];
    $token = $scratch['token'];
    $hub = $scratch['hub'];

    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    if ($hub !== null) {
        DB::transaction(static function () use ($hub): void {
            DB::statement('ALTER TABLE knowledge_article_versions DISABLE TRIGGER USER');

            DB::table('incident_causes')->where('incident_id', $hub)->delete();
            DB::table('incident_timeline_entries')->where('incident_id', $hub)->delete();
            DB::table('incident_actions')->where('incident_id', $hub)->delete();
            DB::table('incident_follow_ups')->where('incident_id', $hub)->delete();
            DB::table('knowledge_article_versions')->where('article_id', $hub)->delete();
            DB::table('activity_log')->where('subject_type', 'knowledge_article')->where('subject_id', $hub)->delete();
            DB::table('knowledge_articles')->where('id', $hub)->delete();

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

    if ($token !== null) {
        // The delete of the client cascades to its access tokens.
        DB::table('oauth_clients')->where('id', $token)->delete();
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
    $left += $hub === null ? 0 : DB::table('knowledge_article_versions')->where('article_id', $hub)->count();
    $left += $hub === null ? 0 : DB::table('incident_causes')->where('incident_id', $hub)->count();
    $left += $hub === null ? 0 : DB::table('incident_timeline_entries')->where('incident_id', $hub)->count();
    $left += $hub === null ? 0 : DB::table('incident_follow_ups')->where('incident_id', $hub)->count();
    $left += $hub === null ? 0 : DB::table('activity_log')->where('subject_type', 'knowledge_article')->where('subject_id', $hub)->count();
    $left += $token === null ? 0 : DB::table('oauth_access_tokens')->where('client_id', $token)->count();
    $left += $token === null ? 0 : DB::table('oauth_clients')->where('id', $token)->count();
    $left += $admin === null ? 0 : DB::table('users')->where('id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('model_has_roles')->where('model_id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('activity_log')->where('causer_id', $admin)->count();
    $left += mcpIncidentRowDisabledTriggers();

    $scratch['admin'] = $scratch['token'] = $scratch['hub'] = $scratch['counter_start'] = null;
    $scratch['role_created'] = false;
    $scratch['counter_existed'] = true;

    return $left;
}

/**
 * The environment of a worker: the test database of this process and the barrier.
 *
 * @return array<string, string>
 */
function mcpIncidentRowEnv(string $barrier): array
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
 * The number of other backends of this database that wait for a row lock in a statement that locks an article.
 */
function mcpIncidentRowWaiting(): int
{
    // The parent polls inside its own transaction, which caches the statistics snapshot from the first read on:
    // without clearing it the parent would never see a backend that connected after that first read.
    DB::select('select pg_stat_clear_snapshot()');

    return (int) DB::selectOne(
        "SELECT count(*) AS n FROM pg_stat_activity WHERE datname = current_database() AND pid <> pg_backend_pid() AND wait_event_type = 'Lock' AND query ILIKE '%knowledge_articles%' AND query ILIKE '%for update%'",
    )->n;
}

/**
 * Holds the row lock of the hub in the parent, starts one worker per call behind one barrier, waits until every worker
 * waits for a lock, releases the lock and waits for the workers.
 *
 * @param  list<array<string, mixed>>  $calls  the arguments of each worker's update_incident_row call
 * @return list<array{exit: int|null, summary: array{pid: int, status: int, is_error: bool, row_id: string|null, text: string, error: string|null}|null, stderr: string}>
 */
function mcpIncidentRowRun(string $token, string $hub, array $calls): array
{
    expect(DB::transactionLevel())->toBe(0, 'the parent must not hold a transaction before the run');

    $barrier = number_format(microtime(true) + MCP_INCIDENT_ROW_BARRIER_SECONDS, 6, '.', '');
    $env = mcpIncidentRowEnv($barrier);

    $processes = [];
    $waiting = 0;

    DB::beginTransaction();

    try {
        // Raw on purpose: the parent has no request, and the lock must be the same row lock the Actions take.
        DB::select('select id from knowledge_articles where id = ? for update', [$hub]);

        foreach ($calls as $arguments) {
            $process = new Process(
                [PHP_BINARY, __DIR__.'/mcp-incident-row-worker.php', $token, json_encode($arguments, JSON_THROW_ON_ERROR), $barrier],
                dirname(__DIR__, 2),
                $env,
            );
            $process->setTimeout(MCP_INCIDENT_ROW_TIMEOUT_SECONDS);
            $process->start();
            $processes[] = $process;
        }

        $deadline = microtime(true) + MCP_INCIDENT_ROW_LOCK_WAIT_SECONDS;

        while (microtime(true) < $deadline) {
            $waiting = mcpIncidentRowWaiting();

            if ($waiting >= count($calls)) {
                break;
            }

            usleep(50_000);
        }
    } finally {
        // Releasing the lock is the only way out, also when the workers never queued up.
        DB::commit();
    }

    $results = [];
    foreach ($processes as $process) {
        $process->wait();

        $decoded = json_decode(trim($process->getOutput()), true);

        $results[] = [
            'exit' => $process->getExitCode(),
            'summary' => is_array($decoded) && isset($decoded['pid'], $decoded['status'], $decoded['is_error']) ? $decoded : null,
            'stderr' => $process->getErrorOutput(),
        ];
    }

    expect($waiting)->toBeGreaterThanOrEqual(count($calls), 'the workers never queued up behind the hub lock within '.MCP_INCIDENT_ROW_LOCK_WAIT_SECONDS.' seconds');

    return $results;
}

/**
 * The audit rows of a changed row on the hub.
 */
function mcpIncidentRowChanges(string $hub, string $rowId): int
{
    return DB::table('activity_log')
        ->where('subject_type', 'knowledge_article')
        ->where('subject_id', $hub)
        ->where('event', 'incident_entry_changed')
        ->get()
        ->filter(static fn (object $row): bool => (json_decode((string) $row->properties, true)['entry_id'] ?? null) === $rowId)
        ->count();
}

/**
 * Runs one round and asserts that both calls succeeded and that the round stored two audit rows for the row.
 *
 * @param  array{token: string, hub: string}  $seed
 * @param  array<string, mixed>  $first  the arguments of the first call, without the hub, the list and the row
 * @param  array<string, mixed>  $second  the arguments of the second call, without the hub, the list and the row
 */
function mcpIncidentRowRound(array $seed, string $list, string $rowId, array $first, array $second): void
{
    $before = mcpIncidentRowChanges($seed['hub'], $rowId);
    $base = ['hub_id' => $seed['hub'], 'list' => $list, 'row_id' => $rowId];

    $results = mcpIncidentRowRun($seed['token'], $seed['hub'], [$base + $first, $base + $second]);

    foreach ($results as $result) {
        expect($result['summary'])->not->toBeNull("{$list}: worker produced no summary: {$result['stderr']}")
            ->and($result['exit'])->toBe(0, "{$list}: worker failed: {$result['stderr']} ".json_encode($result['summary']))
            ->and($result['summary']['status'])->toBe(200, "{$list}: unexpected answer ".json_encode($result['summary']))
            ->and($result['summary']['is_error'])->toBeFalse("{$list}: the change was refused: ".json_encode($result['summary']))
            ->and($result['summary']['row_id'])->toBe($rowId);
    }

    expect(collect($results)->pluck('summary.pid')->unique()->count())->toBe(2)
        ->and(mcpIncidentRowChanges($seed['hub'], $rowId))->toBe($before + 2, "{$list}: both changes must be audited");
}

beforeEach(function () {
    Artisan::call('migrate', ['--force' => true]);
});

afterEach(function () {
    $left = mcpIncidentRowCleanup();

    expect($left)->toBe(0, 'the concurrency test left rows or disabled triggers behind');
});

it('keeps both changes when two processes update different fields of one incident row at the same moment', function () {
    $seed = mcpIncidentRowArrange();

    // Round 1: a cause, the state and the text.
    mcpIncidentRowRound($seed, 'causes', $seed['cause'], ['state' => 'confirmed'], ['text' => 'Fictional revised hypothesis.']);
    $cause = DB::table('incident_causes')->where('id', $seed['cause'])->first();

    expect($cause->state)->toBe('confirmed')
        ->and($cause->text)->toBe('Fictional revised hypothesis.');

    // Round 2: a timeline entry, the time and the text.
    mcpIncidentRowRound($seed, 'timeline', $seed['timeline'], ['occurred_at' => '2026-11-30T21:30:00+01:00'], ['text' => 'Fictional revised event.']);
    $entry = DB::table('incident_timeline_entries')->where('id', $seed['timeline'])->first();

    expect(CarbonImmutable::parse($entry->occurred_at, 'UTC')->utc()->format('Y-m-d H:i:s'))->toBe('2026-11-30 20:30:00')
        ->and($entry->text)->toBe('Fictional revised event.');

    // Round 3: a follow-up, the status and the title.
    mcpIncidentRowRound($seed, 'follow_ups', $seed['follow_up'], ['status' => 'done'], ['title' => 'Fictional revised task']);
    $followUp = DB::table('incident_follow_ups')->where('id', $seed['follow_up'])->first();

    expect($followUp->status)->toBe('done')
        ->and($followUp->title)->toBe('Fictional revised task')
        ->and($followUp->details)->toBe('Fictional original details.');
});

it('refuses to run against a database that is not a test database', function () {
    $process = new Process(
        [PHP_BINARY, __DIR__.'/mcp-incident-row-worker.php', 'unused', '{"hub_id":"x"}', number_format(microtime(true), 6, '.', '')],
        dirname(__DIR__, 2),
        ['APP_ENV' => 'testing', 'DB_DATABASE' => 'scratch_db', 'DB_URL' => ''],
    );
    $process->setTimeout(MCP_INCIDENT_ROW_TIMEOUT_SECONDS);
    $process->run();

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getErrorOutput())->toContain('_test');
});
