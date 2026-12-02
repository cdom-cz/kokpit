<?php

declare(strict_types=1);

use App\Domain\Audit\ActivitySource;
use App\Domain\Audit\ActivitySourceLabel;
use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Http\Middleware\ThrottleMcpCalls;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\ApiFixtures;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;

/*
 * The write channel of the MCP server (Phase 24, MCP-01, MCP-07; D-17, D-19, PD-24-4, PD-24-8): a call of a write tool
 * consumes the write bucket of the token and every other request the read bucket, an exhausted bucket answers 429 in
 * Czech, and every activity row written during an MCP request names the token. Real Sanctum tokens; every value is
 * fictional.
 */

/**
 * The id of a token from its plain text `<id>|<secret>`.
 */
function mcpWriteChannelTokenId(string $plainText): string
{
    return explode('|', $plainText)[0];
}

/**
 * A token of a fresh Admin with knowledge:read and knowledge:write.
 *
 * @return array{0: User, 1: string}
 */
function mcpWriteChannelToken(?User $admin = null): array
{
    $admin ??= ApiFixtures::admin();

    return [$admin, ApiFixtures::token($admin, [ApiAbility::KnowledgeRead->value, ApiAbility::KnowledgeWrite->value])];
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

describe('rate limits per call', function (): void {
    it('counts a write call against the write bucket and leaves the read bucket of the same token alone', function (): void {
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

    it('counts every other request against the read bucket and leaves the write bucket of the same token alone', function (): void {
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

    it('gives two tokens of the same Admin separate buckets', function (): void {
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
                ->and(array_search('auth:sanctum', $middleware, true))->toBeLessThan(array_search(ThrottleMcpCalls::class, $middleware, true));
        }
    });
});

describe('activity rows of an MCP request', function (): void {
    it('puts the id of the calling token into the properties of the activity row of a create', function (): void {
        [, $token] = mcpWriteChannelToken();

        $id = (string) McpHttp::structured(McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek']))['article_id'];
        $rows = mcpWriteChannelProperties($id, 'created');

        expect($rows)->toHaveCount(1)
            ->and($rows[0]['token_id'])->toBe(mcpWriteChannelTokenId($token));
    });

    it('keeps the properties a row already had when it adds the token id', function (): void {
        $admin = ApiFixtures::admin();
        $created = $admin->createToken('example '.bin2hex(random_bytes(3)), [ApiAbility::KnowledgeWrite->value]);
        $this->actingAs($admin->withAccessToken($created->accessToken));

        app(ActivitySource::class)->as(ActivitySourceLabel::Mcp, static function (): void {
            activity()->withProperties(['example' => 'kept'])->log('Fictional mcp row');
        });

        $row = DB::table('activity_log')->where('description', 'Fictional mcp row')->first();
        $properties = (array) json_decode((string) $row?->properties, true);

        expect($row?->source)->toBe('mcp')
            ->and($properties)->toEqual(['example' => 'kept', 'token_id' => (string) $created->accessToken->getKey()]);
    });

    it('adds no token id to a REST API write, which keeps the source api', function (): void {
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
            ->and($properties)->not->toHaveKey('token_id');
    });

    it('adds no token id to a write in a web context, even for a user who holds an access token', function (): void {
        app()->instance(ActivitySource::class, new ActivitySource(fn (): bool => false));
        $admin = ApiFixtures::admin();
        $created = $admin->createToken('example '.bin2hex(random_bytes(3)), [ApiAbility::KnowledgeWrite->value]);
        $this->actingAs($admin->withAccessToken($created->accessToken));

        activity()->log('Fictional web row');

        $row = DB::table('activity_log')->where('description', 'Fictional web row')->first();
        $properties = (array) json_decode((string) $row?->properties, true);

        expect($row?->source)->toBe('web')
            ->and($properties)->not->toHaveKey('token_id');
    });
});
