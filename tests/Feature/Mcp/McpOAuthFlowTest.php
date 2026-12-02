<?php

declare(strict_types=1);

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\OAuthClient;
use App\Domain\Identity\Models\User;
use App\Mcp\Servers\KokpitServer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Tests\Support\ApiFixtures;
use Tests\Support\Canary;
use Tests\Support\McpHttp;

/*
 * The OAuth sign-in of an MCP client from end to end: discovery from the URL alone, dynamic registration, the panel
 * login and consent, the PKCE code exchange, the tool list and a call, refresh rotation and every refusal at the
 * consent screen and at the endpoint. Every value is fictional and assembled at runtime.
 */

/**
 * A loopback redirect as a local client uses it.
 */
function mcpOAuthFlowRedirect(): string
{
    return 'http://127.0.0.1:33418/callback';
}

/**
 * @param  list<string>  $redirectUris
 */
function mcpOAuthFlowRegister(array $redirectUris, string $name = 'Example MCP client'): TestResponse
{
    return test()->postJson('/oauth/register', ['client_name' => $name, 'redirect_uris' => $redirectUris]);
}

/**
 * A random PKCE verifier and its S256 challenge.
 *
 * @return array{verifier: string, challenge: string}
 */
function mcpOAuthFlowPkce(): array
{
    $verifier = bin2hex(random_bytes(48));

    return [
        'verifier' => $verifier,
        'challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
    ];
}

/**
 * The authorization URL a client opens in the browser.
 */
function mcpOAuthFlowAuthorizeUrl(string $clientId, string $challenge, string $state): string
{
    return route('passport.authorizations.authorize', [
        'response_type' => 'code',
        'client_id' => $clientId,
        'redirect_uri' => mcpOAuthFlowRedirect(),
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
        'state' => $state,
        'scope' => 'mcp:use',
    ]);
}

/**
 * @param  array<string, string>  $parameters
 */
function mcpOAuthFlowToken(array $parameters): TestResponse
{
    Auth::forgetGuards();

    return test()->post(route('passport.token'), $parameters, ['Accept' => 'application/json']);
}

/**
 * The names of all tools of the server, sorted.
 *
 * @return list<string>
 */
function mcpOAuthFlowAllToolNames(): array
{
    $names = [];

    foreach (KokpitServer::REGISTRIES as $registry) {
        foreach ($registry::CLASSES as $class) {
            $names[] = app($class)->name();
        }
    }

    sort($names);

    return $names;
}

it('points an unauthenticated client at the discovery documents', function (): void {
    $response = McpHttp::list(null);

    $response->assertUnauthorized();

    $metadataUrl = url('/.well-known/oauth-protected-resource/mcp');

    expect((string) $response->headers->get('WWW-Authenticate'))->toContain('resource_metadata="'.$metadataUrl.'"');

    $this->getJson($metadataUrl)
        ->assertOk()
        ->assertJsonPath('resource', url('/mcp'))
        ->assertJsonPath('authorization_servers', [url('/')])
        ->assertJsonPath('scopes_supported', ['mcp:use']);

    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonPath('authorization_endpoint', url('/oauth/authorize'))
        ->assertJsonPath('token_endpoint', url('/oauth/token'))
        ->assertJsonPath('registration_endpoint', url('/oauth/register'))
        ->assertJsonPath('code_challenge_methods_supported', ['S256'])
        ->assertJsonPath('scopes_supported', ['mcp:use']);
});

it('registers public clients only for the allowed redirect targets', function (): void {
    $created = mcpOAuthFlowRegister([mcpOAuthFlowRedirect()]);

    $created->assertCreated()->assertJsonPath('token_endpoint_auth_method', 'none')->assertJsonMissingPath('client_secret');

    $client = OAuthClient::query()->findOrFail($created->json('client_id'));

    expect($client->confidential())->toBeFalse()
        ->and($client->redirect_uris)->toBe([mcpOAuthFlowRedirect()]);

    mcpOAuthFlowRegister(['https://client.example.org/callback'])
        ->assertStatus(400)
        ->assertJsonPath('error', 'invalid_redirect_uri');

    mcpOAuthFlowRegister(['https://claude.ai/api/mcp/auth_callback'])->assertCreated();

    mcpOAuthFlowRegister(['example-app://callback/done'])->assertStatus(400);

    config(['mcp.custom_schemes' => ['example-app']]);

    mcpOAuthFlowRegister(['example-app://callback/done'])->assertCreated();
});

it('takes a registered client through login, consent and the code exchange to the tools, and rotates on refresh', function (): void {
    $admin = Canary::admin();
    $clientId = (string) mcpOAuthFlowRegister([mcpOAuthFlowRedirect()], 'Example desktop client')->assertCreated()->json('client_id');
    $pkce = mcpOAuthFlowPkce();
    $state = bin2hex(random_bytes(12));
    $authorizeUrl = mcpOAuthFlowAuthorizeUrl($clientId, $pkce['challenge'], $state);

    // A guest is sent to the panel login, and the authorization request is kept as the intended URL.
    $this->get($authorizeUrl)->assertRedirect(route('filament.admin.auth.login'));

    expect((string) session('url.intended'))->toContain('/oauth/authorize?');

    $consent = $this->actingAs($admin, 'web')->get($authorizeUrl);

    $consent->assertOk()
        ->assertSee(__('mcp.oauth.heading', ['client' => 'Example desktop client']))
        ->assertSee('<strong>127.0.0.1</strong>', escape: false)
        ->assertSee(mcpOAuthFlowRedirect())
        ->assertSee($admin->email)
        ->assertSee(__('mcp.oauth.approve'))
        ->assertSee(__('mcp.oauth.deny'))
        ->assertSee(__('mcp.oauth.warning'));

    foreach (ApiAbility::mcp() as $ability) {
        $consent->assertSee($ability->getLabel());
    }

    preg_match('/name="auth_token" value="([^"]+)"/', (string) $consent->getContent(), $matches);

    $approved = $this->post(route('passport.authorizations.approve'), ['auth_token' => $matches[1] ?? '']);

    $approved->assertRedirect();
    $location = (string) $approved->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $answer);

    expect($location)->toStartWith(mcpOAuthFlowRedirect().'?')
        ->and($answer['state'] ?? null)->toBe($state)
        ->and($answer['code'] ?? '')->toBeString()->not->toBe('');

    $tokens = mcpOAuthFlowToken([
        'grant_type' => 'authorization_code',
        'client_id' => $clientId,
        'redirect_uri' => mcpOAuthFlowRedirect(),
        'code_verifier' => $pkce['verifier'],
        'code' => (string) $answer['code'],
    ]);

    $tokens->assertOk()->assertJsonStructure(['access_token', 'refresh_token', 'expires_in']);

    expect($tokens->json('expires_in'))->toBeGreaterThan(3590)->toBeLessThanOrEqual(3600);

    $access = (string) $tokens->json('access_token');
    $listed = McpHttp::list($access);

    $listed->assertOk();
    $names = McpHttp::toolNames($listed);
    sort($names);

    expect($names)->toHaveCount(22)->toBe(mcpOAuthFlowAllToolNames());

    $call = McpHttp::call($access, 'list_clients');

    $call->assertOk();

    expect(McpHttp::isError($call))->toBeFalse();

    // The refresh grant answers a new pair and revokes the old access token.
    $refreshed = mcpOAuthFlowToken([
        'grant_type' => 'refresh_token',
        'client_id' => $clientId,
        'refresh_token' => (string) $tokens->json('refresh_token'),
    ]);

    $refreshed->assertOk();

    expect($refreshed->json('access_token'))->not->toBe($access)
        ->and($refreshed->json('refresh_token'))->not->toBe($tokens->json('refresh_token'));

    McpHttp::list($access)->assertUnauthorized();
    McpHttp::list((string) $refreshed->json('access_token'))->assertOk();
});

it('refuses the consent screen to everybody but an active Admin', function (Closure $user): void {
    $clientId = (string) ApiFixtures::mcpClient()->getKey();
    $url = mcpOAuthFlowAuthorizeUrl($clientId, mcpOAuthFlowPkce()['challenge'], 'example-state');

    $this->actingAs($user(), 'web');

    $this->get($url)->assertForbidden()->assertDontSee(__('mcp.oauth.approve'));
    $this->post(route('passport.authorizations.approve'), ['auth_token' => 'example'])->assertForbidden();
    $this->delete(route('passport.authorizations.deny'), ['auth_token' => 'example'])->assertForbidden();
})->with([
    'a Partner' => [fn (): User => Canary::partnerFor(Canary::twoClients()[0])],
    'a deactivated Admin' => [fn (): User => tap(Canary::admin(), static fn (User $user) => $user->forceFill(['deactivated_at' => now()])->save())],
    'a user without a role' => [fn (): User => Canary::userWithoutRole(null)],
]);

it('sends an Admin who still has to set up two-factor authentication to the panel instead of the consent', function (): void {
    config(['kokpit.require_admin_two_factor' => true]);

    $admin = Canary::admin();
    $url = mcpOAuthFlowAuthorizeUrl((string) ApiFixtures::mcpClient()->getKey(), mcpOAuthFlowPkce()['challenge'], 'example-state');

    $this->actingAs($admin, 'web')->get($url)->assertRedirect(url('admin'));

    $admin->saveAppAuthenticationSecret('EXAMPLE'.'SECRET234567');

    $this->actingAs($admin, 'web')->get($url)->assertOk()->assertSee(__('mcp.oauth.approve'));
});

it('opens the endpoint to no Sanctum token, while the same token still opens the REST API', function (): void {
    $token = ApiFixtures::token(ApiFixtures::admin(), ApiAbility::values());

    McpHttp::list($token)->assertUnauthorized();

    Auth::forgetGuards();

    $this->getJson('/api/v1/time-entries', ['Authorization' => 'Bearer '.$token])->assertOk();
});

it('answers 401 to an access token whose user is not an active Admin', function (Closure $user): void {
    McpHttp::list(ApiFixtures::mcpToken($user()))->assertUnauthorized();
})->with([
    'a Partner' => [fn (): User => Canary::partnerFor(Canary::twoClients()[0])],
    'a user without a role' => [fn (): User => Canary::userWithoutRole(null)],
    'a deactivated Admin' => [fn (): User => tap(Canary::admin(), static fn (User $user) => $user->forceFill(['deactivated_at' => now()])->save())],
]);

it('cuts a working token off on the first request after the Admin is deactivated', function (): void {
    $admin = ApiFixtures::admin();
    $token = ApiFixtures::mcpToken($admin);

    McpHttp::list($token)->assertOk();

    $admin->forceFill(['deactivated_at' => now()])->save();

    McpHttp::list($token)->assertUnauthorized();
});

it('answers 403 to an access token without the scope mcp:use', function (): void {
    McpHttp::list(ApiFixtures::mcpToken(ApiFixtures::admin(), []))->assertForbidden();
});

it('knows the scope from the provider and limits the registration endpoint', function (): void {
    expect(Passport::hasScope('mcp:use'))->toBeTrue();

    foreach (range(1, (int) config('kokpit.mcp.oauth.rate_limit.register_per_minute')) as $attempt) {
        mcpOAuthFlowRegister([mcpOAuthFlowRedirect()])->assertCreated();
    }

    mcpOAuthFlowRegister([mcpOAuthFlowRedirect()])
        ->assertTooManyRequests()
        ->assertJsonPath('error', 'temporarily_unavailable');
});
