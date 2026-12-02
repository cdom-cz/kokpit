<?php

declare(strict_types=1);

use App\Domain\Identity\Actions\RevokeMcpConnection;
use App\Domain\Identity\Jobs\PruneUnusedOAuthClients;
use App\Domain\Identity\Models\OAuthClient;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Filament\Resources\McpConnectionResource\Pages\ListMcpConnections;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\ApiFixtures;
use Tests\Support\Canary;
use Tests\Support\McpHttp;

/*
 * An OAuth connection (client and Admin) outlives its access tokens: idempotency keys, rate limit buckets and the audit
 * trail are bound to it, the Admin lists and disconnects it in the panel, and unused registrations are pruned. Every
 * value is fictional and assembled at runtime.
 */

/**
 * The id of the OAuth client an access token was issued to, from its claims.
 */
function mcpConnectionsClientId(string $token): string
{
    $claims = json_decode((string) base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);

    return is_array($claims['aud'] ?? null) ? (string) $claims['aud'][0] : (string) ($claims['aud'] ?? '');
}

/**
 * A refresh token row of every access token of the client and one pending authorization code of the user.
 */
function mcpConnectionsAddRefreshTokenAndCode(OAuthClient $client, User $user): void
{
    foreach (DB::table('oauth_access_tokens')->where('client_id', $client->getKey())->where('user_id', $user->id)->pluck('id') as $accessTokenId) {
        DB::table('oauth_refresh_tokens')->insert(['id' => bin2hex(random_bytes(40)), 'access_token_id' => $accessTokenId, 'revoked' => false, 'expires_at' => now()->addDays(30)]);
    }

    DB::table('oauth_auth_codes')->insert(['id' => bin2hex(random_bytes(40)), 'user_id' => $user->id, 'client_id' => $client->getKey(), 'scopes' => '["mcp:use"]', 'revoked' => false, 'expires_at' => now()->addMinutes(10)]);
}

/**
 * The number of not revoked access tokens, refresh tokens and authorization codes of the client and user.
 *
 * @return array{access: int, refresh: int, codes: int}
 */
function mcpConnectionsLive(OAuthClient $client, User $user): array
{
    $access = DB::table('oauth_access_tokens')->where('client_id', $client->getKey())->where('user_id', $user->id);

    return [
        'access' => (clone $access)->where('revoked', false)->count(),
        'refresh' => DB::table('oauth_refresh_tokens')->whereIn('access_token_id', (clone $access)->pluck('id'))->where('revoked', false)->count(),
        'codes' => DB::table('oauth_auth_codes')->where('client_id', $client->getKey())->where('user_id', $user->id)->where('revoked', false)->count(),
    ];
}

function mcpConnectionsArticles(): int
{
    return app(PartnerContext::class)->runAsSystem(static fn (): int => KnowledgeArticle::query()->count());
}

/**
 * The SQLSTATE a raw insert of an idempotency row with these owner columns fails with, or null.
 *
 * @param  array<string, string>  $owner
 */
function mcpConnectionsKeyInsertState(array $owner): ?string
{
    try {
        DB::transaction(static fn () => DB::table('api_idempotency_keys')->insert([
            ...$owner,
            'key' => 'example-'.Str::random(8),
            'request_hash' => str_repeat('a', 64),
            'locked_at' => now(),
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    } catch (QueryException $exception) {
        return $exception->errorInfo[0] ?? null;
    }

    return null;
}

it('replays an idempotent create across a token rotation and binds the key to the connection', function (): void {
    $admin = ApiFixtures::admin();
    $client = ApiFixtures::mcpClient();
    $arguments = ['title' => 'Ukázkový článek s klíčem', 'idempotency_key' => 'example-rotation-key'];

    $first = McpHttp::call(ApiFixtures::mcpToken($admin, client: $client), 'create_article', $arguments);
    $second = McpHttp::call(ApiFixtures::mcpToken($admin, client: $client), 'create_article', $arguments);

    expect(McpHttp::isError($first))->toBeFalse()
        ->and(McpHttp::structured($second))->toBe(McpHttp::structured($first))
        ->and(mcpConnectionsArticles())->toBe(1);

    $row = DB::table('api_idempotency_keys')->sole();

    expect($row->oauth_client_id)->toBe($client->getKey())
        ->and($row->user_id)->toBe($admin->id)
        ->and($row->token_id)->toBeNull();
});

it('refuses an idempotency row with two owners, with half an owner or with none', function (): void {
    $admin = ApiFixtures::admin();
    $clientId = (string) ApiFixtures::mcpClient()->getKey();
    $tokenId = (string) $admin->createToken('Example tool', ['time:write'])->accessToken->getKey();

    expect(mcpConnectionsKeyInsertState(['token_id' => $tokenId, 'oauth_client_id' => $clientId, 'user_id' => $admin->id]))->toBe('23514')
        ->and(mcpConnectionsKeyInsertState([]))->toBe('23514')
        ->and(mcpConnectionsKeyInsertState(['oauth_client_id' => $clientId]))->toBe('23514')
        ->and(mcpConnectionsKeyInsertState(['token_id' => $tokenId, 'user_id' => $admin->id]))->toBe('23514')
        ->and(mcpConnectionsKeyInsertState(['token_id' => $tokenId]))->toBeNull()
        ->and(mcpConnectionsKeyInsertState(['oauth_client_id' => $clientId, 'user_id' => $admin->id]))->toBeNull();
});

it('counts the calls of one connection in one bucket across token rotation, apart from the REST token', function (): void {
    config(['kokpit.api.rate_limit.read' => 1]);

    $admin = ApiFixtures::admin();
    $client = ApiFixtures::mcpClient();

    McpHttp::list(ApiFixtures::mcpToken($admin, client: $client))->assertOk();
    McpHttp::list(ApiFixtures::mcpToken($admin, client: $client))->assertStatus(429);
    McpHttp::list(ApiFixtures::mcpToken($admin))->assertOk();

    $rest = ApiFixtures::token($admin, ['time:read']);
    Auth::forgetGuards();

    $this->getJson('/api/v1/time-entries', ['Authorization' => 'Bearer '.$rest])->assertOk();
});

it('names the OAuth client in the activity rows of an MCP call', function (): void {
    $token = ApiFixtures::mcpToken(ApiFixtures::admin());

    $created = McpHttp::call($token, 'create_article', ['title' => 'Ukázkový článek v auditu']);

    $properties = DB::table('activity_log')
        ->where('subject_id', McpHttp::structured($created)['article_id'])
        ->where('source', 'mcp')
        ->pluck('properties')
        ->map(static fn (mixed $json): array => (array) json_decode((string) $json, true))
        ->all();

    expect($properties)->not->toBeEmpty();

    foreach ($properties as $row) {
        expect($row['oauth_client_id'] ?? null)->toBe(mcpConnectionsClientId($token))
            ->and($row)->not->toHaveKey('token_id');
    }
});

it('revokes everything of one client for one Admin and logs it once', function (): void {
    $admin = ApiFixtures::admin();
    $other = ApiFixtures::admin();
    $client = ApiFixtures::mcpClient();
    $token = ApiFixtures::mcpToken($admin, client: $client);
    $foreign = ApiFixtures::mcpToken($other, client: $client);
    mcpConnectionsAddRefreshTokenAndCode($client, $admin);
    mcpConnectionsAddRefreshTokenAndCode($client, $other);

    McpHttp::list($token)->assertOk();

    expect(app(RevokeMcpConnection::class)->handle($admin, (string) $client->getKey()))->toBeTrue()
        ->and(mcpConnectionsLive($client, $admin))->toBe(['access' => 0, 'refresh' => 0, 'codes' => 0])
        ->and(mcpConnectionsLive($client, $other))->toBe(['access' => 1, 'refresh' => 1, 'codes' => 1])
        ->and(app(RevokeMcpConnection::class)->handle($admin, (string) $client->getKey()))->toBeFalse()
        ->and(app(RevokeMcpConnection::class)->handle($admin, 'not-a-uuid'))->toBeFalse();

    McpHttp::list($token)->assertUnauthorized();
    McpHttp::list($foreign)->assertOk();

    $row = Activity::query()->where('event', 'mcp_connection.revoked')->sole();

    expect($row->log_name)->toBe('mcp_connection')
        ->and($row->causer_id)->toBe($admin->id)
        ->and($row->properties->toArray())->toEqual(['client_id' => $client->getKey(), 'client_name' => $client->name]);
});

it('refuses a revocation by anybody but an active Admin', function (): void {
    $client = ApiFixtures::mcpClient();

    expect(fn () => app(RevokeMcpConnection::class)->handle(Canary::partnerFor(ApiFixtures::client()->id), (string) $client->getKey()))
        ->toThrow(AuthorizationException::class);
});

it('lists only the clients connected for the signed-in Admin and disconnects one', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $admin = Canary::admin();
    $connected = ApiFixtures::mcpClient();
    $registeredOnly = ApiFixtures::mcpClient();
    $foreign = ApiFixtures::mcpClient();
    $token = ApiFixtures::mcpToken($admin, client: $connected);
    ApiFixtures::mcpToken(Canary::admin(), client: $foreign);

    $this->actingAs($admin);

    $page = Livewire::test(ListMcpConnections::class)
        ->assertCanSeeTableRecords([$connected])
        ->assertCanNotSeeTableRecords([$registeredOnly, $foreign])
        ->assertSee(__('kokpit.mcp_connections.title'))
        ->assertSee('127.0.0.1')
        ->callTableAction('revoke', $connected)
        ->assertNotified(__('kokpit.mcp_connections.toasts.revoked'));

    $page->assertCanNotSeeTableRecords([$connected]);

    McpHttp::list($token)->assertUnauthorized();
});

it('refuses the connections page to a Partner', function (): void {
    $this->actingAs(Canary::partnerFor(ApiFixtures::client()->id));

    $this->get('/admin/mcp-connections')->assertForbidden();
});

it('logs the approval of a client and records when it was approved', function (): void {
    $admin = Canary::admin();
    $client = ApiFixtures::mcpClient();
    $query = [
        'response_type' => 'code',
        'client_id' => $client->getKey(),
        'redirect_uri' => $client->redirect_uris[0],
        'code_challenge' => str_repeat('a', 43),
        'code_challenge_method' => 'S256',
        'state' => 'example-state',
    ];

    $consent = $this->actingAs($admin, 'web')->get(route('passport.authorizations.authorize', $query))->assertOk();

    preg_match('/name="auth_token" value="([^"]+)"/', (string) $consent->getContent(), $matches);

    $this->post(route('passport.authorizations.approve'), ['auth_token' => $matches[1] ?? ''])->assertRedirect();

    $row = Activity::query()->where('event', 'mcp_connection.approved')->sole();

    expect($row->causer_id)->toBe($admin->id)
        ->and($row->properties->toArray())->toEqual(['client_id' => $client->getKey(), 'client_name' => $client->name])
        ->and($client->refresh()->getAttribute('approved_at'))->not->toBeNull();
});

it('shows the consent again to an Admin who already holds a token of the client', function (): void {
    $admin = Canary::admin();
    $client = ApiFixtures::mcpClient();
    ApiFixtures::mcpToken($admin, client: $client);

    $this->actingAs($admin, 'web')->get(route('passport.authorizations.authorize', [
        'response_type' => 'code',
        'client_id' => $client->getKey(),
        'redirect_uri' => $client->redirect_uris[0],
        'code_challenge' => str_repeat('a', 43),
        'code_challenge_method' => 'S256',
    ]))->assertOk()->assertSee(__('mcp.oauth.approve'));
});

it('prunes only the registrations that were never used and are older than a day', function (): void {
    $admin = Canary::admin();
    $abandoned = ApiFixtures::mcpClient();
    $fresh = ApiFixtures::mcpClient();
    $withToken = ApiFixtures::mcpClient();
    $withCode = ApiFixtures::mcpClient();
    $approved = ApiFixtures::mcpClient();
    ApiFixtures::mcpToken($admin, client: $withToken);
    mcpConnectionsAddRefreshTokenAndCode($withCode, $admin);
    // Approved once; its tokens and codes are long purged.
    $approved->forceFill(['approved_at' => now()])->save();

    DB::table('oauth_clients')->where('id', '!=', $fresh->getKey())->update(['created_at' => now()->subHours(25)]);

    (new PruneUnusedOAuthClients)->handle();

    expect(OAuthClient::query()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$fresh, $withToken, $withCode, $approved])->map->getKey()->sort()->values()->all())
        ->and(OAuthClient::query()->whereKey($abandoned->getKey())->exists())->toBeFalse();
});
