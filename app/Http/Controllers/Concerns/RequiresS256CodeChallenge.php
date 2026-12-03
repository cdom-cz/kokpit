<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Laravel\Passport\Exceptions\OAuthServerException;
use League\OAuth2\Server\Exception\OAuthServerException as LeagueOAuthServerException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * PKCE with the S256 method is mandatory on the authorization endpoint, for every client type.
 *
 * Kokpit enforces this itself because league/oauth2-server cannot be told to: its authorization code grant always
 * registers the plain verifier next to the S256 one, reads a missing code_challenge_method as plain and lets a
 * confidential client skip PKCE altogether. With plain, the challenge sent through the browser is the verifier itself,
 * so an intercepted code is enough. OAuth 2.1 and the MCP authorization specification require S256, and the discovery
 * metadata advertises only S256. Neither league nor Passport has a switch for plain.
 */
trait RequiresS256CodeChallenge
{
    private const string PKCE_S256_HINT = 'Only PKCE with code_challenge_method S256 is accepted.';

    /**
     * Refuses an authorization request whose query does not ask for PKCE S256.
     *
     * The query is the array league validates. The method is compared as sent, without trimming or case folding. The
     * format of the challenge is left to league, which validates the request right after.
     */
    protected function refuseUnlessS256Requested(ServerRequestInterface $psrRequest): void
    {
        $query = $psrRequest->getQueryParams();
        $challenge = $query['code_challenge'] ?? null;

        if (($query['code_challenge_method'] ?? null) === 'S256' && is_string($challenge) && trim($challenge) !== '') {
            return;
        }

        $this->refuseWithoutS256();
    }

    /**
     * Refuses a pending authorization request that is not bound to PKCE S256.
     *
     * The session of the consent screen outlives a deploy, so it can still hold a request that was validated before
     * the S256 rule.
     */
    protected function refuseUnlessS256Bound(AuthorizationRequestInterface $authRequest): void
    {
        $challenge = $authRequest->getCodeChallenge();

        if ($authRequest->getCodeChallengeMethod() === 'S256' && $challenge !== null && trim($challenge) !== '') {
            return;
        }

        $this->refuseWithoutS256();
    }

    /**
     * The answer of league's own PKCE refusals: 400 invalid_request as JSON, with no redirect.
     */
    private function refuseWithoutS256(): never
    {
        throw new OAuthServerException(
            LeagueOAuthServerException::invalidRequest('code_challenge_method', self::PKCE_S256_HINT),
        );
    }
}
