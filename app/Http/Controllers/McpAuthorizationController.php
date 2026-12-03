<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RequiresS256CodeChallenge;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Laravel\Passport\Client;
use Laravel\Passport\Contracts\AuthorizationViewResponse;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Scope;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Passport's authorization endpoint with the silent approval switched off: the consent screen is shown on every
 * authorization request.
 *
 * Passport would otherwise issue a code without asking whenever the Admin already holds an unexpired token of the
 * client. Every MCP client is a public client with a self-chosen name, so whoever knows its id could obtain a code
 * through the Admin's browser unnoticed (RFC 6749 section 10.2, RFC 8252 section 8.6). A client normally renews itself
 * with its refresh token and never comes back here.
 *
 * A request without PKCE S256 is refused (RequiresS256CodeChallenge) before Passport validates it, because Passport
 * writes the pending authorization request into the session right before the consent screen. A refused request leaves
 * neither a code nor a session entry behind.
 */
final class McpAuthorizationController extends AuthorizationController
{
    use RequiresS256CodeChallenge;

    public function authorize(
        ServerRequestInterface $psrRequest,
        Request $request,
        ResponseInterface $psrResponse,
        AuthorizationViewResponse $viewResponse
    ): Response|AuthorizationViewResponse {
        $this->refuseUnlessS256Requested($psrRequest);

        return parent::authorize($psrRequest, $request, $psrResponse, $viewResponse);
    }

    /**
     * @param  Scope[]  $scopes
     */
    protected function hasGrantedScopes(Authenticatable $user, Client $client, array $scopes): bool
    {
        return false;
    }
}
