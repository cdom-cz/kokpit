<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\RoleName;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Process\Process;
use Tests\Support\ApiFixtures;

/*
 * Real parallel PHP processes calling `create_article` over POST /mcp with one idempotency_key (Phase 24, MCP-03, D-12,
 * PD-24-7): the key is a tool argument and lives in the same store as the Idempotency-Key header of the REST API, so
 * eight simultaneous calls with one key must leave one article, and every answer is the result of the winner, its replay
 * or the refusal that the first call is still running.
 *
 * This suite has no RefreshDatabase wrapper on purpose: the workers are other processes, so only committed rows are
 * visible to them and to the assertions. Every test commits an Admin, an OAuth client and an access token and removes all
 * of it again in afterEach (foreign-key order, the version table opened inside one transaction like the other knowledge
 * concurrency suites), then asserts that nothing of it remains.
 *
 * The run proves, in three rounds with one key each, that 8 distinct processes behind one barrier leave exactly one more
 * article per round and that no answer is an HTTP error. Helpers carry the prefix `mcpIdempotency`, because Pest loads
 * every test file into one namespace. Every value is fictional.
 */

const MCP_IDEMPOTENCY_WORKERS = 8;
const MCP_IDEMPOTENCY_BARRIER_SECONDS = 5.0;
const MCP_IDEMPOTENCY_TIMEOUT_SECONDS = 180;
const MCP_IDEMPOTENCY_ROUNDS = 3;

/**
 * Bookkeeping for the rows committed by the running test.
 */
function mcpIdempotencyScratch(): ArrayObject
{
    static $scratch = null;

    return $scratch ??= new ArrayObject([
        'admin' => null,
        'token' => null,
        'title' => null,
        'role_created' => false,
    ]);
}

/**
 * Commits an Admin, an OAuth client and an access token of the two, the way a system run would.
 *
 * @return array{admin: string, token: string, client_id: string, title: string}
 */
function mcpIdempotencyArrange(): array
{
    $scratch = mcpIdempotencyScratch();

    $scratch['role_created'] = ! Role::query()->where('name', RoleName::Admin->value)->where('guard_name', 'web')->exists();
    Role::findOrCreate(RoleName::Admin->value, 'web');

    $admin = User::factory()->create(['email' => exampleEmail()]);
    $admin->assignRole(RoleName::Admin->value);
    $scratch['admin'] = $admin->id;

    $client = ApiFixtures::mcpClient();
    $clientId = (string) $client->getKey();
    $scratch['token'] = $clientId;
    $plain = ApiFixtures::mcpToken($admin, client: $client);

    // The title of every article of this test: unique to the run, so the count of its articles is the count of the run.
    $title = 'Fictional concurrent article '.bin2hex(random_bytes(4));
    $scratch['title'] = $title;

    return ['admin' => $admin->id, 'token' => $plain, 'client_id' => $clientId, 'title' => $title];
}

/**
 * The number of triggers on the version table that are not enabled. Zero when every guard is in force.
 */
function mcpIdempotencyDisabledTriggers(): int
{
    return (int) DB::selectOne(
        "SELECT count(*) AS n FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid WHERE c.relname = 'knowledge_article_versions' AND NOT t.tgisinternal AND t.tgenabled <> 'O'",
    )->n;
}

/**
 * Removes everything the test committed and returns the number of rows of its own that are left behind plus the number
 * of triggers that are not enabled (zero when the cleanup is complete).
 */
function mcpIdempotencyCleanup(): int
{
    $scratch = mcpIdempotencyScratch();
    $admin = $scratch['admin'];
    $token = $scratch['token'];
    $title = $scratch['title'];

    $articles = $title === null ? [] : DB::table('knowledge_articles')->where('title', $title)->pluck('id')->all();

    if ($articles !== []) {
        DB::transaction(static function () use ($articles): void {
            DB::statement('ALTER TABLE knowledge_article_versions DISABLE TRIGGER USER');

            DB::table('knowledge_article_versions')->whereIn('article_id', $articles)->delete();
            DB::table('activity_log')->where('subject_type', 'knowledge_article')->whereIn('subject_id', $articles)->delete();
            DB::table('knowledge_articles')->whereIn('id', $articles)->delete();

            DB::statement('ALTER TABLE knowledge_article_versions ENABLE TRIGGER USER');
        });
    }

    if ($token !== null) {
        // The delete of the client cascades to its access tokens.
        DB::table('api_idempotency_keys')->where('oauth_client_id', $token)->delete();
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
    $left += $title === null ? 0 : DB::table('knowledge_articles')->where('title', $title)->count();
    $left += $articles === [] ? 0 : DB::table('knowledge_article_versions')->whereIn('article_id', $articles)->count();
    $left += $articles === [] ? 0 : DB::table('activity_log')->where('subject_type', 'knowledge_article')->whereIn('subject_id', $articles)->count();
    $left += $token === null ? 0 : DB::table('api_idempotency_keys')->where('oauth_client_id', $token)->count();
    $left += $token === null ? 0 : DB::table('oauth_access_tokens')->where('client_id', $token)->count();
    $left += $token === null ? 0 : DB::table('oauth_clients')->where('id', $token)->count();
    $left += $admin === null ? 0 : DB::table('users')->where('id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('model_has_roles')->where('model_id', $admin)->count();
    $left += $admin === null ? 0 : DB::table('activity_log')->where('causer_id', $admin)->count();
    $left += mcpIdempotencyDisabledTriggers();

    $scratch['admin'] = $scratch['token'] = $scratch['title'] = null;
    $scratch['role_created'] = false;

    return $left;
}

/**
 * The environment of a worker: the test database of this process and the barrier.
 *
 * @return array<string, string>
 */
function mcpIdempotencyEnv(string $barrier): array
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
 * Starts the workers behind one shared barrier and waits for all of them.
 *
 * @return list<array{exit: int|null, summary: array{pid: int, status: int, is_error: bool, article_id: string|null, text: string, error: string|null}|null, stderr: string}>
 */
function mcpIdempotencyRun(string $token, string $key, string $title, int $workers): array
{
    expect(DB::transactionLevel())->toBe(0, 'the parent must not hold a transaction while workers run');

    $barrier = number_format(microtime(true) + MCP_IDEMPOTENCY_BARRIER_SECONDS, 6, '.', '');
    $env = mcpIdempotencyEnv($barrier);

    $processes = [];
    for ($i = 0; $i < $workers; $i++) {
        $process = new Process(
            [PHP_BINARY, __DIR__.'/mcp-idempotency-worker.php', $token, $key, $title, $barrier],
            dirname(__DIR__, 2),
            $env,
        );
        $process->setTimeout(MCP_IDEMPOTENCY_TIMEOUT_SECONDS);
        $process->start();
        $processes[] = $process;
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

    return $results;
}

beforeEach(function () {
    Artisan::call('migrate', ['--force' => true]);
});

afterEach(function () {
    $left = mcpIdempotencyCleanup();

    expect($left)->toBe(0, 'the concurrency test left rows of its own behind');
});

it('creates exactly one article when 8 processes call create_article with the same idempotency_key at the same moment', function () {
    ['token' => $token, 'client_id' => $clientId, 'title' => $title] = mcpIdempotencyArrange();

    for ($round = 1; $round <= MCP_IDEMPOTENCY_ROUNDS; $round++) {
        $key = "mcp-concurrent-key-{$round}";
        $results = mcpIdempotencyRun($token, $key, $title, MCP_IDEMPOTENCY_WORKERS);

        foreach ($results as $result) {
            expect($result['summary'])->not->toBeNull("round {$round}: worker produced no summary: {$result['stderr']}")
                ->and($result['exit'])->toBe(0, "round {$round}: worker failed: {$result['stderr']} ".json_encode($result['summary']));
        }

        // Every worker really ran: eight distinct processes.
        $summaries = collect($results)->pluck('summary');
        expect($summaries->pluck('pid')->unique()->count())->toBe(MCP_IDEMPOTENCY_WORKERS);

        // No answer is an HTTP error: a refusal of a tool is a successful JSON-RPC answer that is flagged as an error.
        foreach ($summaries as $summary) {
            expect($summary['status'])->toBe(200, "round {$round}: unexpected answer ".json_encode($summary));
        }

        $succeeded = $summaries->where('is_error', false);
        $refused = $summaries->where('is_error', true);

        // At least the winner succeeded, and every success names the one article of the key.
        expect($succeeded->count())->toBeGreaterThanOrEqual(1, "round {$round}: nobody created the article")
            ->and($succeeded->count() + $refused->count())->toBe(MCP_IDEMPOTENCY_WORKERS)
            ->and($succeeded->pluck('article_id')->unique()->count())->toBe(1, "round {$round}: the answers name more than one article");

        // Every refusal is the Czech text that the first call is still running, and nothing else.
        foreach ($refused as $summary) {
            expect(str_contains($summary['text'], __('mcp.errors.idempotency_in_progress')))->toBeTrue("round {$round}: unexpected refusal ".json_encode($summary));
        }

        $articleId = (string) $succeeded->first()['article_id'];

        // One article per key, so the run holds exactly as many as it has finished rounds, and the winner is one of them.
        expect(DB::table('knowledge_articles')->where('title', $title)->count())->toBe($round, "round {$round}: one article per key")
            ->and(DB::table('knowledge_articles')->where('id', $articleId)->where('title', $title)->count())->toBe(1)
            ->and(DB::table('knowledge_article_versions')->where('article_id', $articleId)->count())->toBe(1)
            ->and(DB::table('api_idempotency_keys')->where('oauth_client_id', $clientId)->where('key', $key)->whereNotNull('completed_at')->count())->toBe(1);
    }
});

it('refuses to run against a database that is not a test database', function () {
    ['token' => $token, 'title' => $title] = mcpIdempotencyArrange();

    $process = new Process(
        [PHP_BINARY, __DIR__.'/mcp-idempotency-worker.php', $token, 'refused-key', $title, number_format(microtime(true), 6, '.', '')],
        dirname(__DIR__, 2),
        ['APP_ENV' => 'testing', 'DB_DATABASE' => 'scratch_db', 'DB_URL' => ''],
    );
    $process->setTimeout(MCP_IDEMPOTENCY_TIMEOUT_SECONDS);
    $process->run();

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getErrorOutput())->toContain('_test')
        ->and(DB::table('knowledge_articles')->where('title', $title)->count())->toBe(0);
});
