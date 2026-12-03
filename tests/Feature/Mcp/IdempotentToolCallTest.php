<?php

declare(strict_types=1);

use App\Domain\Api\Idempotency\IdempotencyClaim;
use App\Domain\Api\Idempotency\IdempotencyOutcome;
use App\Domain\Api\Idempotency\IdempotencyOwner;
use App\Domain\Api\Idempotency\IdempotencyStore;
use App\Domain\Api\Models\IdempotencyKey;
use App\Domain\Clients\Models\Client;
use App\Domain\Identity\Models\User;
use App\Domain\Shared\Auth\PartnerContext;
use App\Mcp\Support\IdempotentToolCall;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\AccessToken;
use Tests\Support\ApiFixtures;

/*
 * The guarded work of an MCP create call (Phase 24, MCP-03, MCP-06; D-12, D-31, review WR-01): with an idempotency key and
 * an OAuth connection the database writes of the work and the stored result commit in one transaction, so a call that
 * throws anywhere, or that lost its claim to a takeover, leaves nothing behind and frees its key. The work here is a
 * closure that writes one fictional client row, which stands for the row of any of the six create tools. Helpers carry the
 * prefix `idempotentToolCall`, because Pest loads every test file into one namespace. Every value is fictional.
 */

/**
 * An Admin whose current access token is Passport's token of a registered client, the way the mcp guard leaves the
 * actor.
 *
 * @return array{0: User, 1: string} the actor and the id of the OAuth client
 */
function idempotentToolCallActor(): array
{
    $admin = ApiFixtures::admin();
    $clientId = (string) ApiFixtures::mcpClient()->getKey();

    return [$admin->withAccessToken(new AccessToken([
        'oauth_access_token_id' => bin2hex(random_bytes(40)),
        'oauth_client_id' => $clientId,
        'oauth_user_id' => $admin->id,
        'oauth_scopes' => ['mcp:use'],
    ])), $clientId];
}

/**
 * The work: writes one fictional client with this name and returns its id.
 */
function idempotentToolCallWrite(string $name): string
{
    return app(PartnerContext::class)->runAsSystem(static fn (): string => Client::factory()->create(['name' => $name])->id);
}

function idempotentToolCallClients(string $name): int
{
    return DB::table('clients')->where('name', $name)->count();
}

function idempotentToolCallKeyRows(string $clientId): int
{
    return IdempotencyKey::query()->where('oauth_client_id', $clientId)->count();
}

function idempotentToolCallName(): string
{
    return 'Example client '.bin2hex(random_bytes(4));
}

it('resolves the actor of the tests to an OAuth connection and writes the client and the Admin into the claim row', function (): void {
    [$admin, $clientId] = idempotentToolCallActor();

    expect($admin->currentAccessToken())->toBeInstanceOf(AccessToken::class);

    $seen = null;

    (new IdempotentToolCall(app(IdempotencyStore::class)))->run($admin, 'create_example', ['idempotency_key' => 'example-key-1'], static function () use ($clientId, &$seen): array {
        $seen = IdempotencyKey::query()->where('oauth_client_id', $clientId)->where('key', 'example-key-1')->first();

        return ['ok' => true];
    });

    expect($seen)->toBeInstanceOf(IdempotencyKey::class)
        ->and($seen->user_id)->toBe($admin->id)
        ->and($seen->token_id)->toBeNull()
        ->and($seen->completed_at)->toBeNull();
});

it('rolls back a work that wrote a row and then threw and frees the key', function (): void {
    [$admin, $clientId] = idempotentToolCallActor();
    $name = idempotentToolCallName();
    $call = new IdempotentToolCall(app(IdempotencyStore::class));

    $thrown = null;

    try {
        $call->run($admin, 'create_example', ['idempotency_key' => 'example-key-1'], static function () use ($name): array {
            idempotentToolCallWrite($name);

            throw new RuntimeException('Fictional failure after the write');
        });
    } catch (RuntimeException $e) {
        $thrown = $e;
    }

    expect($thrown)->toBeInstanceOf(RuntimeException::class)
        ->and($thrown->getMessage())->toBe('Fictional failure after the write')
        ->and(idempotentToolCallClients($name))->toBe(0)
        ->and(idempotentToolCallKeyRows($clientId))->toBe(0);
});

it('runs the retry as a first call, stores its result and replays it without running the work again', function (): void {
    [$admin, $clientId] = idempotentToolCallActor();
    $name = idempotentToolCallName();
    $call = new IdempotentToolCall(app(IdempotencyStore::class));
    $arguments = ['idempotency_key' => 'example-key-1', 'title' => 'Example'];
    $runs = 0;

    try {
        $call->run($admin, 'create_example', $arguments, static function () use ($name): array {
            idempotentToolCallWrite($name);

            throw new RuntimeException('Fictional failure after the write');
        });
    } catch (RuntimeException) {
    }

    $work = static function () use ($name, &$runs): array {
        $runs++;

        return ['client_id' => idempotentToolCallWrite($name)];
    };

    $first = $call->run($admin, 'create_example', $arguments, $work);
    $row = IdempotencyKey::query()->where('oauth_client_id', $clientId)->firstOrFail();
    $third = $call->run($admin, 'create_example', $arguments, $work);

    expect($runs)->toBe(1)
        ->and($third)->toBe($first)
        ->and(idempotentToolCallClients($name))->toBe(1)
        ->and($row->completed_at)->not->toBeNull()
        ->and((array) json_decode((string) $row->response_body, true))->toBe($first);
});

it('runs a call without a key without a transaction wrapper and without a key row', function (): void {
    [$admin, $clientId] = idempotentToolCallActor();
    $before = DB::transactionLevel();
    $inside = null;

    (new IdempotentToolCall(app(IdempotencyStore::class)))->run($admin, 'create_example', [], static function () use (&$inside): array {
        $inside = DB::transactionLevel();

        return ['ok' => true];
    });

    expect($inside)->toBe($before)
        ->and(idempotentToolCallKeyRows($clientId))->toBe(0);
});

it('wraps a keyed work in a transaction of its own', function (): void {
    [$admin] = idempotentToolCallActor();
    $before = DB::transactionLevel();
    $inside = null;

    (new IdempotentToolCall(app(IdempotencyStore::class)))->run($admin, 'create_example', ['idempotency_key' => 'example-key-1'], static function () use (&$inside): array {
        $inside = DB::transactionLevel();

        return ['ok' => true];
    });

    expect($inside)->toBe($before + 1);
});

it('rolls back a call that lost its claim, answers the in-progress refusal and leaves the claim to the call that took it', function (): void {
    [$admin, $clientId] = idempotentToolCallActor();
    $name = idempotentToolCallName();

    // What a takeover by another process does to the claim of a call that went stale: it commits outside the work of this
    // call, so the change must not sit inside the transaction of the work (that one is rolled back).
    $store = new class extends IdempotencyStore
    {
        public function claim(IdempotencyOwner $owner, string $key, string $requestHash): IdempotencyClaim
        {
            $claim = parent::claim($owner, $key, $requestHash);

            IdempotencyKey::query()->where($owner->columns())->update(['locked_at' => now()->addMinute()]);

            return $claim;
        }
    };

    $thrown = null;

    try {
        (new IdempotentToolCall($store))->run($admin, 'create_example', ['idempotency_key' => 'example-key-1'], static function () use ($name): array {
            idempotentToolCallWrite($name);

            return ['ok' => true];
        });
    } catch (ValidationException $e) {
        $thrown = $e;
    }

    $row = IdempotencyKey::query()->where('oauth_client_id', $clientId)->first();

    expect($thrown)->toBeInstanceOf(ValidationException::class)
        ->and($thrown->errors())->toBe(['idempotency_key' => [__('mcp.errors.idempotency_in_progress')]])
        ->and(idempotentToolCallClients($name))->toBe(0)
        ->and($row)->toBeInstanceOf(IdempotencyKey::class)
        ->and($row->completed_at)->toBeNull();
});

it('rolls back the work and frees the key when the store fails while storing the result', function (): void {
    [$admin, $clientId] = idempotentToolCallActor();
    $name = idempotentToolCallName();

    $store = new class extends IdempotencyStore
    {
        public function complete(IdempotencyKey $row, int $status, string $body): bool
        {
            throw new RuntimeException('Fictional store failure');
        }
    };

    $thrown = null;

    try {
        (new IdempotentToolCall($store))->run($admin, 'create_example', ['idempotency_key' => 'example-key-1'], static function () use ($name): array {
            idempotentToolCallWrite($name);

            return ['ok' => true];
        });
    } catch (RuntimeException $e) {
        $thrown = $e;
    }

    expect($thrown)->toBeInstanceOf(RuntimeException::class)
        ->and($thrown->getMessage())->toBe('Fictional store failure')
        ->and(idempotentToolCallClients($name))->toBe(0)
        ->and(idempotentToolCallKeyRows($clientId))->toBe(0);
});

it('never releases a completed claim', function (): void {
    [$admin, $clientId] = idempotentToolCallActor();
    $store = app(IdempotencyStore::class);

    $claim = $store->claim(IdempotencyOwner::oauthConnection($clientId, $admin->id), 'example-key-1', 'example-hash');
    $row = $claim->row;

    expect($claim->outcome)->toBe(IdempotencyOutcome::Claimed)
        ->and($row)->toBeInstanceOf(IdempotencyKey::class)
        ->and($store->complete($row, 200, '{"ok":true}'))->toBeTrue();

    $store->release($row);

    $stored = IdempotencyKey::query()->whereKey($row->id)->first();

    expect($stored)->toBeInstanceOf(IdempotencyKey::class)
        ->and($stored->completed_at)->not->toBeNull()
        ->and($store->complete($row, 200, '{"ok":false}'))->toBeFalse();
});

it('reports a release that fails and lets the original error of the work surface', function (): void {
    Exceptions::fake();

    [$admin] = idempotentToolCallActor();

    $store = new class extends IdempotencyStore
    {
        public function release(IdempotencyKey $row): void
        {
            throw new LogicException('Fictional release failure');
        }
    };

    $thrown = null;

    try {
        (new IdempotentToolCall($store))->run($admin, 'create_example', ['idempotency_key' => 'example-key-1'], static function (): array {
            throw new RuntimeException('Fictional original failure');
        });
    } catch (Throwable $e) {
        $thrown = $e;
    }

    expect($thrown)->toBeInstanceOf(RuntimeException::class)
        ->and($thrown->getMessage())->toBe('Fictional original failure');

    Exceptions::assertReported(static fn (LogicException $e): bool => $e->getMessage() === 'Fictional release failure');
});
