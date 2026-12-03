<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Passport\Client;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Scope;

/**
 * Passport's authorization endpoint with the silent approval switched off: the consent screen is shown on every
 * authorization request.
 *
 * Passport would otherwise issue a code without asking whenever the Admin already holds an unexpired token of the
 * client. Every MCP client is a public client with a self-chosen name, so whoever knows its id could obtain a code
 * through the Admin's browser unnoticed (RFC 6749 section 10.2, RFC 8252 section 8.6). A client normally renews itself
 * with its refresh token and never comes back here.
 */
final class McpAuthorizationController extends AuthorizationController
{
    /**
     * @param  Scope[]  $scopes
     */
    protected function hasGrantedScopes(Authenticatable $user, Client $client, array $scopes): bool
    {
        return false;
    }
}
