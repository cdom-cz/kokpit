<?php

declare(strict_types=1);

use App\Domain\Api\Idempotency\IdempotencyOutcome;
use App\Domain\Api\Idempotency\IdempotencyOwner;
use App\Domain\Api\Idempotency\IdempotencyStore;
use App\Domain\Api\Models\IdempotencyKey;
use App\Domain\Audit\ActivitySource;
use App\Domain\Audit\ActivitySourceLabel;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Http\Middleware\ThrottleMcpCalls;
use App\Mcp\Support\IdempotentToolCall;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\AccessToken;
use Tests\Support\ApiFixtures;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;
use Tests\Support\SecretFixtures;

/*
 * The write channel of the MCP server (Phase 24, MCP-01, MCP-07; D-17, D-19, PD-24-4, PD-24-8): a call of a write tool
 * consumes the write bucket of the OAuth connection and every other request the read bucket, an exhausted bucket answers
 * 429 in Czech, and every activity row written during an MCP request names the OAuth client. Real signed OAuth access
 * tokens; every value is fictional.
 */

/**
 * The id of the OAuth client an access token was issued to, from its claims.
 */
function mcpWriteChannelClientId(string $token): string
{
    $claims = json_decode((string) base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);

    return implode('', (array) ($claims['aud'] ?? ''));
}

/**
 * Puts the Admin into the state the mcp guard leaves: a user holding Passport's access token of a client.
 */
function mcpWriteChannelConnect(User $admin, string $clientId): User
{
    return $admin->withAccessToken(new AccessToken([
        'oauth_access_token_id' => bin2hex(random_bytes(40)),
        'oauth_client_id' => $clientId,
        'oauth_user_id' => $admin->id,
        'oauth_scopes' => ['mcp:use'],
    ]));
}

/**
 * An access token of a fresh Admin; every call registers a client of its own, so it is a separate connection.
 *
 * @return array{0: User, 1: string}
 */
function mcpWriteChannelToken(?User $admin = null): array
{
    $admin ??= ApiFixtures::admin();

    return [$admin, ApiFixtures::mcpToken($admin)];
}

/**
 * A POST /mcp request object with the given JSON body, for the pure limiter choice.
 */
function mcpWriteChannelRequest(string $body, string $method = 'POST'): Request
{
    return Request::create('/mcp', $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
}

/**
 * The properties of the activity rows of an event, decoded, oldest first.
 *
 * @return list<array<string, mixed>>
 */
function mcpWriteChannelProperties(string $subjectId, string $event): array
{
    return DB::table('activity_log')
        ->where('subject_id', $subjectId)
        ->where('event', $event)
        ->orderBy('created_at')
        ->pluck('properties')
        ->map(static fn (mixed $json): array => (array) json_decode((string) $json, true))
        ->all();
}

/**
 * The number of articles stored, archived ones included.
 */
function mcpWriteChannelArticleCount(): int
{
    return app(PartnerContext::class)->runAsSystem(static fn (): int => KnowledgeArticle::query()->withTrashed()->count());
}

describe('rate limits per call', function (): void {
    it('counts a write call against the write bucket and leaves the read bucket of the same connection alone', function (): void {
        config(['kokpit.api.rate_limit.write' => 1]);
        [, $token] = mcpWriteChannelToken();

        $first = McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek jedna']);
        $second = McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek dva']);
        $read = McpHttp::call($token, 'get_article', ['article_id' => McpHttp::structured($first)['article_id']]);

        $first->assertOk();
        $second->assertStatus(429)->assertHeader('Retry-After')->assertJson(['message' => __('mcp.errors.rate_limited')]);
        $read->assertOk();

        expect(McpHttp::isError($first))->toBeFalse()
            ->and(McpHttp::isError($read))->toBeFalse();
    });

    it('counts every other request against the read bucket and leaves the write bucket of the same connection alone', function (): void {
        config(['kokpit.api.rate_limit.read' => 1]);
        [, $token] = mcpWriteChannelToken();
        $article = KnowledgeFixtures::article(['title' => 'Ukázkový článek ke čtení']);

        McpHttp::call($token, 'get_article', ['article_id' => $article->getKey()])->assertOk();
        McpHttp::call($token, 'get_article', ['article_id' => $article->getKey()])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJson(['message' => __('mcp.errors.rate_limited')]);

        $created = McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek po čtení']);

        $created->assertOk();

        expect(McpHttp::isError($created))->toBeFalse();
    });

    it('counts tools/list against the read bucket', function (): void {
        config(['kokpit.api.rate_limit.read' => 1]);
        [, $token] = mcpWriteChannelToken();

        McpHttp::list($token)->assertOk();
        McpHttp::list($token)->assertStatus(429)->assertHeader('Retry-After');
    });

    it('gives two connections of the same Admin separate buckets', function (): void {
        config(['kokpit.api.rate_limit.write' => 1]);
        [$admin, $first] = mcpWriteChannelToken();
        [, $second] = mcpWriteChannelToken($admin);

        McpHttp::call($first, 'create_article', ['title' => 'Ukázkový článek jedna'])->assertOk();
        McpHttp::call($first, 'create_article', ['title' => 'Ukázkový článek dva'])->assertStatus(429);
        McpHttp::call($second, 'create_article', ['title' => 'Ukázkový článek tři'])->assertOk();
    });

    it('keeps a body that is not JSON, and a write tool named under another method, out of the write bucket', function (): void {
        config(['kokpit.api.rate_limit.write' => 1]);
        [, $token] = mcpWriteChannelToken();

        McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek jedna'])->assertOk();
        McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek dva'])->assertStatus(429);

        $notJson = McpHttp::raw('POST', $token, 'not json', ['Mcp-Method' => 'tools/call']);
        $otherMethod = McpHttp::raw(
            'POST',
            $token,
            (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping', 'params' => ['name' => 'create_article']]),
            ['Mcp-Method' => 'ping', 'Accept' => 'application/json, text/event-stream'],
        );

        expect($notJson->getStatusCode())->not->toBe(429)
            ->and($otherMethod->getStatusCode())->not->toBe(429);
    });

    it('chooses the limiter from the JSON-RPC message, never from the HTTP verb alone', function (): void {
        $write = (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_article']]);
        $read = (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_article']]);
        $list = (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
        $other = (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping', 'params' => ['name' => 'create_article']]);
        $batch = '['.$read.','.$write.']';

        expect(ThrottleMcpCalls::limiterFor(mcpWriteChannelRequest($write)))->toBe('api-write')
            ->and(ThrottleMcpCalls::limiterFor(mcpWriteChannelRequest($batch)))->toBe('api-write')
            ->and(ThrottleMcpCalls::limiterFor(mcpWriteChannelRequest($read)))->toBe('api-read')
            ->and(ThrottleMcpCalls::limiterFor(mcpWriteChannelRequest($list)))->toBe('api-read')
            ->and(ThrottleMcpCalls::limiterFor(mcpWriteChannelRequest($other)))->toBe('api-read')
            ->and(ThrottleMcpCalls::limiterFor(mcpWriteChannelRequest('not json')))->toBe('api-read')
            ->and(ThrottleMcpCalls::limiterFor(mcpWriteChannelRequest('5')))->toBe('api-read')
            ->and(ThrottleMcpCalls::limiterFor(mcpWriteChannelRequest('')))->toBe('api-read')
            ->and(ThrottleMcpCalls::limiterFor(mcpWriteChannelRequest($write, 'GET')))->toBe('api-read')
            ->and(ThrottleMcpCalls::limiterFor(mcpWriteChannelRequest($write, 'DELETE')))->toBe('api-read');
    });

    it('puts the throttle after the credential check on every /mcp route and names no read limiter of its own', function (): void {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(static fn ($route): bool => $route->uri() === 'mcp');

        expect($routes)->not->toBeEmpty();

        foreach ($routes as $route) {
            $middleware = $route->gatherMiddleware();

            expect($middleware)->toContain(ThrottleMcpCalls::class)
                ->and($middleware)->not->toContain('throttle:api-read')
                ->and(array_search('auth:mcp', $middleware, true))->toBeLessThan(array_search(ThrottleMcpCalls::class, $middleware, true));
        }
    });
});

describe('activity rows of an MCP request', function (): void {
    it('puts the id of the calling OAuth client into the properties of the activity row of a create', function (): void {
        [, $token] = mcpWriteChannelToken();

        $id = (string) McpHttp::structured(McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek']))['article_id'];
        $rows = mcpWriteChannelProperties($id, 'created');

        expect($rows)->toHaveCount(1)
            ->and($rows[0]['oauth_client_id'])->toBe(mcpWriteChannelClientId($token));
    });

    it('keeps the properties a row already had when it adds the client id', function (): void {
        $clientId = (string) ApiFixtures::mcpClient()->getKey();
        $this->actingAs(mcpWriteChannelConnect(ApiFixtures::admin(), $clientId));

        app(ActivitySource::class)->as(ActivitySourceLabel::Mcp, static function (): void {
            activity()->withProperties(['example' => 'kept'])->log('Fictional mcp row');
        });

        $row = DB::table('activity_log')->where('description', 'Fictional mcp row')->first();
        $properties = (array) json_decode((string) $row?->properties, true);

        expect($row?->source)->toBe('mcp')
            ->and($properties)->toEqual(['example' => 'kept', 'oauth_client_id' => $clientId]);
    });

    it('adds no client id to a REST API write, which keeps the source api', function (): void {
        app()->instance(ActivitySource::class, new ActivitySource(fn (): bool => false));
        $admin = ApiFixtures::admin();
        $token = ApiFixtures::token($admin, ['time:write']);

        $id = $this->withToken($token)->postJson('/api/v1/time-entries', [
            'client_id' => ApiFixtures::client()->id,
            'started_at' => '2026-10-12T08:00:00Z',
            'duration_seconds' => 1800,
            'description' => 'Fictional import',
        ])->assertCreated()->json('data.id');

        $row = DB::table('activity_log')->where('subject_id', $id)->where('event', 'created')->first();
        $properties = (array) json_decode((string) $row?->properties, true);

        expect($row?->source)->toBe('api')
            ->and($properties)->not->toHaveKey('oauth_client_id');
    });

    it('adds no client id to a write in a web context, even for a user who holds an access token', function (): void {
        app()->instance(ActivitySource::class, new ActivitySource(fn (): bool => false));
        $this->actingAs(mcpWriteChannelConnect(ApiFixtures::admin(), (string) ApiFixtures::mcpClient()->getKey()));

        activity()->log('Fictional web row');

        $row = DB::table('activity_log')->where('description', 'Fictional web row')->first();
        $properties = (array) json_decode((string) $row?->properties, true);

        expect($row?->source)->toBe('web')
            ->and($properties)->not->toHaveKey('oauth_client_id');
    });
});

describe('idempotent create', function (): void {
    it('returns the first result again for the same key and the same arguments without a second article', function (): void {
        [, $token] = mcpWriteChannelToken();
        $arguments = ['title' => 'Ukázkový článek', 'body' => 'Text.', 'tags' => ['ukázka'], 'idempotency_key' => 'example-key-1'];

        $first = McpHttp::call($token, 'create_article', $arguments);
        $second = McpHttp::call($token, 'create_article', $arguments);

        expect(McpHttp::isError($first))->toBeFalse()
            ->and(McpHttp::isError($second))->toBeFalse()
            ->and(McpHttp::structured($second))->toBe(McpHttp::structured($first))
            ->and(McpHttp::structured($second)['article_id'])->toBe(McpHttp::structured($first)['article_id'])
            ->and(mcpWriteChannelArticleCount())->toBe(1);
    });

    it('refuses the same key with other arguments and still holds one article', function (): void {
        [, $token] = mcpWriteChannelToken();

        McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek', 'idempotency_key' => 'example-key-1']);
        $second = McpHttp::call($token, 'create_article', ['title' => 'Jiný ukázkový článek', 'idempotency_key' => 'example-key-1']);

        expect(McpHttp::isError($second))->toBeTrue()
            ->and(McpHttp::errorText($second))->toContain(__('mcp.errors.idempotency_key_reused'))
            ->and(mcpWriteChannelArticleCount())->toBe(1);
    });

    it('refuses a key whose first call is still in progress and creates nothing', function (): void {
        [$admin, $token] = mcpWriteChannelToken();
        $arguments = ['title' => 'Ukázkový článek'];

        $claim = app(IdempotencyStore::class)->claim(
            IdempotencyOwner::oauthConnection(mcpWriteChannelClientId($token), $admin->id),
            'example-key-1',
            IdempotentToolCall::requestHash('create_article', $arguments),
        );

        $response = McpHttp::call($token, 'create_article', [...$arguments, 'idempotency_key' => 'example-key-1']);

        expect($claim->outcome)->toBe(IdempotencyOutcome::Claimed)
            ->and(McpHttp::isError($response))->toBeTrue()
            ->and(McpHttp::errorText($response))->toContain(__('mcp.errors.idempotency_in_progress'))
            ->and(mcpWriteChannelArticleCount())->toBe(0);
    });

    it('refuses a key with a space, an empty key and a key of 256 characters', function (): void {
        [, $token] = mcpWriteChannelToken();

        foreach (['has space', '', str_repeat('a', 256)] as $key) {
            $response = McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek', 'idempotency_key' => $key]);

            expect(McpHttp::isError($response))->toBeTrue()
                ->and(McpHttp::errorText($response))->toContain(__('mcp.errors.idempotency_key_invalid'));
        }

        expect(mcpWriteChannelArticleCount())->toBe(0);
    });

    it('releases the key of a create the secret guard refused, so the corrected call with the same key creates the article', function (): void {
        [, $token] = mcpWriteChannelToken();

        $refused = McpHttp::call($token, 'create_article', [
            'title' => 'Ukázkový článek',
            'body' => SecretFixtures::bodyWith(SecretFixtures::stripeLiveSecret(), 2),
            'idempotency_key' => 'example-key-1',
        ]);

        $stored = IdempotencyKey::query()->where('oauth_client_id', mcpWriteChannelClientId($token))->count();

        $corrected = McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek', 'body' => 'Opravený text.', 'idempotency_key' => 'example-key-1']);

        expect(McpHttp::isError($refused))->toBeTrue()
            ->and($stored)->toBe(0)
            ->and(McpHttp::isError($corrected))->toBeFalse()
            ->and(mcpWriteChannelArticleCount())->toBe(1);
    });

    it('keeps the key of one connection apart from the same key of another connection of the Admin', function (): void {
        [$admin, $first] = mcpWriteChannelToken();
        [, $second] = mcpWriteChannelToken($admin);
        $arguments = ['title' => 'Ukázkový článek', 'idempotency_key' => 'example-key-1'];

        $one = McpHttp::call($first, 'create_article', $arguments);
        $two = McpHttp::call($second, 'create_article', $arguments);

        expect(McpHttp::isError($one))->toBeFalse()
            ->and(McpHttp::isError($two))->toBeFalse()
            ->and(McpHttp::structured($two)['article_id'])->not->toBe(McpHttp::structured($one)['article_id'])
            ->and(mcpWriteChannelArticleCount())->toBe(2);
    });

    it('creates two articles for two calls without a key', function (): void {
        [, $token] = mcpWriteChannelToken();

        McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek']);
        McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek']);

        expect(mcpWriteChannelArticleCount())->toBe(2);
    });

    it('does not let the order of the arguments or an ignored extra argument change the request hash', function (): void {
        expect(IdempotentToolCall::requestHash('create_article', ['title' => 'A', 'body' => 'B', 'idempotency_key' => 'x']))
            ->toBe(IdempotentToolCall::requestHash('create_article', ['body' => 'B', 'title' => 'A', 'idempotency_key' => 'y']))
            ->not->toBe(IdempotentToolCall::requestHash('create_article', ['title' => 'A', 'body' => 'C']))
            ->not->toBe(IdempotentToolCall::requestHash('update_article', ['title' => 'A', 'body' => 'B']));
    });
});
