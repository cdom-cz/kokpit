<?php

declare(strict_types=1);

use App\Http\Controllers\McpApproveAuthorizationController;
use App\Http\Controllers\McpAuthorizationController;
use App\Http\Middleware\EnsureActiveAdminApprovesMcp;
use App\Http\Middleware\LabelMcpActivitySource;
use App\Http\Middleware\ThrottleMcpCalls;
use App\Mcp\Servers\KokpitServer;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;
use Laravel\Passport\Http\Middleware\CheckTokenForAnyScope;

/*
 * The MCP surface: the one endpoint /mcp and the OAuth 2.1 sign-in of its clients (loaded by the laravel/mcp service
 * provider, with no middleware group of its own).
 *
 * OAuth through Laravel Passport replaces the static bearer token of Phase 24 and the deferred decision PD-24-2 /
 * D-02 (owner decision 2026-12-02). A client given only the URL of /mcp gets a 401 that points at the discovery
 * metadata, registers itself, sends the Admin through the panel login and the consent screen and exchanges the code
 * with PKCE S256. The REST API (routes/api.php) stays on Sanctum, and a Sanctum token does not open /mcp.
 *
 * The one route group of the endpoint carries, in this order:
 * - AddWwwAuthenticateHeader first, so it wraps the guard and the 401 carries resource_metadata (laravel/mcp itself
 *   adds it behind the group middleware, which a refused request never reaches);
 * - auth:mcp, a Passport access token resolved to an active Admin only (App\Domain\Identity\Auth\ActiveAdminUserProvider),
 *   so a Partner, a user without a role and a deactivated Admin get 401 on every request;
 * - the scope gate: a token without mcp:use gets 403;
 * - LabelMcpActivitySource, which gives every activity row written during a request the source "mcp" (PD-24-8);
 * - ThrottleMcpCalls, which counts a call of a write tool against the write bucket of the connection and every other
 *   request against the read bucket (PD-24-4). Buckets, idempotency keys and the audit trail are bound to the
 *   connection (client and Admin), not to the access token, so they survive its hourly rotation.
 *
 * Mcp::web() registers POST, GET and DELETE on the URI; wrapping the call in the group gives all three the same checks,
 * so no /mcp route exists without a credential check, a scope check and a limit (PD-24-1). There is one endpoint, not
 * one group per ability (the rule of routes/api.php), because an MCP client talks to one URL. The tool is the
 * authorisation unit instead: every tool class extends App\Mcp\Support\KokpitTool, declares exactly one ability and
 * re-checks the connection when listed and when called.
 *
 * Passport's own routes are switched off (McpOAuthServiceProvider). Only the authorization code and refresh token
 * routes are registered here: no device grant, no cookie token refresh and no JSON API for tokens or clients.
 */

// The four public discovery documents. Registration is registered below, with its own limit.
Route::middleware('throttle:mcp-oauth-metadata')->group(static function (): void {
    Mcp::oauthRoutes(registration: false);
});

// Open dynamic client registration, limited to the redirect domains of config/mcp.php. The route name keeps the
// registration endpoint in the authorization server metadata.
Route::post('oauth/register', OAuthRegisterController::class)
    ->middleware('throttle:mcp-oauth-register')
    ->name('mcp.oauth.register');

Route::post('oauth/token', [AccessTokenController::class, 'issueToken'])
    ->middleware('throttle:mcp-oauth-token')
    ->name('passport.token');

// The consent screen runs on the panel's web session, with the same session-hash check as the panel. A guest is sent to
// the panel login with the intended URL kept. The two Kokpit controllers show the consent on every request (no silent
// approval) and record an approval. Both refuse an authorization request without PKCE S256 (the plain method, an
// omitted method or no challenge).
Route::middleware([
    'web',
    'Filament\Http\Middleware\SetUpPanel:admin',
    'auth:web',
    AuthenticateSession::class,
    EnsureActiveAdminApprovesMcp::class,
])->group(static function (): void {
    Route::get('oauth/authorize', [McpAuthorizationController::class, 'authorize'])->name('passport.authorizations.authorize');
    Route::post('oauth/authorize', [McpApproveAuthorizationController::class, 'approve'])->name('passport.authorizations.approve');
    Route::delete('oauth/authorize', [DenyAuthorizationController::class, 'deny'])->name('passport.authorizations.deny');
});

Route::middleware([
    AddWwwAuthenticateHeader::class,
    'auth:mcp',
    CheckTokenForAnyScope::using(Registrar::OAUTH_SCOPE),
    LabelMcpActivitySource::class,
    ThrottleMcpCalls::class,
])->group(static function (): void {
    Mcp::web('/mcp', KokpitServer::class);
});
