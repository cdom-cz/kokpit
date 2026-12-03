<?php

declare(strict_types=1);

use App\Domain\Identity\Models\OAuthClient;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;
use Tests\Support\ApiFixtures;
use Tests\Support\Canary;

/*
 * PKCE S256 on the authorization endpoint of the MCP sign-in: every other method and a missing challenge are refused
 * for any client type, before anything is written to the session. Every value is fictional and assembled at runtime.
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
