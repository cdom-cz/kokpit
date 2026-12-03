<?php

declare(strict_types=1);

use App\Domain\Identity\Models\OAuthClient;
use App\Domain\Identity\Models\User;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Bridge\Client as BridgeClient;
use Laravel\Passport\Bridge\Scope as BridgeScope;
use Laravel\Passport\Bridge\User as BridgeUser;
use Laravel\Passport\ClientRepository;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;
use Tests\Support\ApiFixtures;
use Tests\Support\Canary;

/*
 * PKCE S256 on the authorization endpoint of the MCP sign-in: every other method and a missing challenge are refused
 * for any client type, before anything is written to the session. Approve and deny reach the grant only through a
 * validated request, and approve refuses a pending one without S256. Every value is fictional and assembled at runtime.
 */

/**
 * A loopback redirect as a local client uses it.
 */
function mcpOAuthPkceRedirect(): string
{
    return 'http://127.0.0.1:33418/callback';
}

/**
 * The S256 challenge of a random verifier.
 */
function mcpOAuthPkceChallenge(): string
{
    return rtrim(strtr(base64_encode(hash('sha256', bin2hex(random_bytes(48)), true)), '+/', '-_'), '=');
}

/**
 * The query of an authorization request with the given PKCE part.
 *
 * @param  array<string, mixed>  $pkce
 * @return array<string, mixed>
 */
function mcpOAuthPkceQuery(OAuthClient $client, array $pkce): array
{
    return array_merge([
        'response_type' => 'code',
        'client_id' => (string) $client->getKey(),
        'redirect_uri' => mcpOAuthPkceRedirect(),
        'state' => 'example-state',
        'scope' => 'mcp:use',
    ], $pkce);
}

/**
 * The refusal: the 400 answer with the hint, no redirect, no consent and no pending request in the session.
 */
function mcpOAuthPkceAssertRefused(TestResponse $response): void
{
    $response->assertStatus(400)
        ->assertJsonPath('error', 'invalid_request')
        ->assertJsonPath('hint', 'Only PKCE with code_challenge_method S256 is accepted.')
        ->assertDontSee(__('mcp.oauth.approve'))
        ->assertSessionMissing('authToken')
        ->assertSessionMissing('authRequest');

    expect($response->headers->get('Location'))->toBeNull();
}

/**
 * A pending authorization request, built the way league builds it, as the session of the consent screen holds it.
 */
function mcpOAuthPkcePending(OAuthClient $client, User $admin, ?string $challenge, ?string $method): AuthorizationRequest
{
    $pending = new AuthorizationRequest;
    $pending->setGrantTypeId('authorization_code');
    $pending->setClient(new BridgeClient((string) $client->getKey(), $client->name, $client->redirect_uris));
    $pending->setUser(new BridgeUser((string) $admin->getAuthIdentifier()));
    $pending->setScopes([new BridgeScope('mcp:use')]);
    $pending->setRedirectUri(mcpOAuthPkceRedirect());
    $pending->setState('example-state');

    if ($challenge !== null) {
        $pending->setCodeChallenge($challenge);
    }

    if ($method !== null) {
        $pending->setCodeChallengeMethod($method);
    }

    return $pending;
}

/**
 * The recorded approvals, counted in system context so that no read scope can hide a row.
 */
function mcpOAuthPkceApprovals(): int
{
    return app(PartnerContext::class)->runAsSystem(
        static fn (): int => Activity::query()->where('event', 'mcp_connection.approved')->count(),
    );
}

/**
 * Nothing came out of a refused path: no approval of the client, no activity row and no authorization code.
 */
function mcpOAuthPkceAssertNothingIssued(OAuthClient $client): void
{
    expect($client->refresh()->approved_at)->toBeNull()
        ->and(mcpOAuthPkceApprovals())->toBe(0)
        ->and(DB::table('oauth_auth_codes')->count())->toBe(0);
}

it('refuses an authorization request without PKCE S256', function (Closure $pkce): void {
    $client = ApiFixtures::mcpClient();

    $response = $this->actingAs(Canary::admin(), 'web')
        ->get(route('passport.authorizations.authorize', mcpOAuthPkceQuery($client, $pkce())));

    mcpOAuthPkceAssertRefused($response);
})->with([
    'the plain method' => [fn (): array => ['code_challenge' => bin2hex(random_bytes(32)), 'code_challenge_method' => 'plain']],
    'no method' => [fn (): array => ['code_challenge' => mcpOAuthPkceChallenge()]],
    'an empty method' => [fn (): array => ['code_challenge' => mcpOAuthPkceChallenge(), 'code_challenge_method' => '']],
    'a lowercase method' => [fn (): array => ['code_challenge' => mcpOAuthPkceChallenge(), 'code_challenge_method' => 's256']],
    'the method as a list' => [fn (): array => ['code_challenge' => mcpOAuthPkceChallenge(), 'code_challenge_method' => ['S256']]],
    'S256 without a challenge' => [fn (): array => ['code_challenge_method' => 'S256']],
    'no PKCE at all' => [fn (): array => []],
]);

it('refuses a confidential client that sends no PKCE or plain', function (): void {
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
        name: 'Example confidential client',
        redirectUris: [mcpOAuthPkceRedirect()],
        confidential: true,
    );

    expect($client->confidential())->toBeTrue();

    $this->actingAs(Canary::admin(), 'web');

    mcpOAuthPkceAssertRefused($this->get(route('passport.authorizations.authorize', mcpOAuthPkceQuery($client, []))));

    mcpOAuthPkceAssertRefused($this->get(route('passport.authorizations.authorize', mcpOAuthPkceQuery($client, [
        'code_challenge' => bin2hex(random_bytes(32)),
        'code_challenge_method' => 'plain',
    ]))));
});

it('keeps the consent for an S256 request', function (): void {
    $client = ApiFixtures::mcpClient();

    $this->actingAs(Canary::admin(), 'web')
        ->get(route('passport.authorizations.authorize', mcpOAuthPkceQuery($client, [
            'code_challenge' => mcpOAuthPkceChallenge(),
            'code_challenge_method' => 'S256',
        ])))
        ->assertOk()
        ->assertSee(__('mcp.oauth.approve'))
        ->assertSessionHas('authRequest');
});

it('refuses approve and deny without a validated authorization request', function (): void {
    $client = ApiFixtures::mcpClient();

    $this->actingAs(Canary::admin(), 'web');

    $approved = $this->post(route('passport.authorizations.approve'), ['auth_token' => 'example-token']);
    $approved->assertForbidden();

    $denied = $this->delete(route('passport.authorizations.deny'), ['auth_token' => 'example-token']);
    $denied->assertForbidden();

    // A refused GET leaves nothing behind that a following approve could use.
    $refused = $this->get(route('passport.authorizations.authorize', mcpOAuthPkceQuery($client, [
        'code_challenge' => bin2hex(random_bytes(32)),
        'code_challenge_method' => 'plain',
    ])));
    mcpOAuthPkceAssertRefused($refused);

    $approvedAfterRefusal = $this->post(route('passport.authorizations.approve'), ['auth_token' => 'example-token']);
    $approvedAfterRefusal->assertForbidden();

    foreach ([$approved, $denied, $approvedAfterRefusal] as $response) {
        expect($response->headers->get('Location'))->toBeNull();
    }

    mcpOAuthPkceAssertNothingIssued($client);
});

it('refuses to approve a pending request that is not bound to S256', function (Closure $pkce): void {
    $admin = Canary::admin();
    $client = ApiFixtures::mcpClient();
    $token = bin2hex(random_bytes(20));
    [$challenge, $method] = $pkce();

    $response = $this->actingAs($admin, 'web')
        ->withSession([
            'authToken' => $token,
            'authRequest' => serialize(mcpOAuthPkcePending($client, $admin, $challenge, $method)),
        ])
        ->post(route('passport.authorizations.approve'), ['auth_token' => $token]);

    // The same answer as on the GET, and both session entries are consumed.
    mcpOAuthPkceAssertRefused($response);
    mcpOAuthPkceAssertNothingIssued($client);
})->with([
    'plain' => [fn (): array => [bin2hex(random_bytes(32)), 'plain']],
    'no PKCE' => [fn (): array => [null, null]],
]);

it('approves a pending S256 request seeded the same way', function (): void {
    $admin = Canary::admin();
    $client = ApiFixtures::mcpClient();
    $token = bin2hex(random_bytes(20));

    $response = $this->actingAs($admin, 'web')
        ->withSession([
            'authToken' => $token,
            'authRequest' => serialize(mcpOAuthPkcePending($client, $admin, mcpOAuthPkceChallenge(), 'S256')),
        ])
        ->post(route('passport.authorizations.approve'), ['auth_token' => $token]);

    $response->assertRedirect();

    $location = (string) $response->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $answer);

    expect($location)->toStartWith(mcpOAuthPkceRedirect().'?')
        ->and($answer['code'] ?? '')->toBeString()->not->toBe('')
        ->and($client->refresh()->approved_at)->not->toBeNull()
        ->and(mcpOAuthPkceApprovals())->toBe(1)
        ->and(DB::table('oauth_auth_codes')->count())->toBe(1);
});
