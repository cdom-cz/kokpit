---
phase: quick-261202-ueo
plan: 01
type: execute
wave: 1
depends_on: []
files_modified:
  - composer.json
  - composer.lock
  - config/passport.php
  - config/mcp.php
  - config/auth.php
  - config/kokpit.php
  - .env.example
  - bootstrap/providers.php
  - bootstrap/app.php
  - database/migrations/2026_12_02_000200_create_oauth_tables.php
  - database/migrations/2026_12_02_000300_bind_idempotency_keys_to_oauth_connections.php
  - app/Providers/McpOAuthServiceProvider.php
  - app/Providers/ApiServiceProvider.php
  - app/Providers/AccessServiceProvider.php
  - app/Providers/Filament/AdminPanelProvider.php
  - app/Domain/Identity/Models/User.php
  - app/Domain/Identity/Models/OAuthClient.php
  - app/Domain/Identity/Auth/ActiveAdminUserProvider.php
  - app/Domain/Identity/OAuth/McpConnection.php
  - app/Domain/Identity/Actions/RevokeMcpConnection.php
  - app/Domain/Identity/Actions/IssueApiToken.php
  - app/Domain/Identity/Jobs/PruneUnusedOAuthClients.php
  - app/Domain/Identity/ApiAbility.php
  - app/Domain/Api/Idempotency/IdempotencyOwner.php
  - app/Domain/Api/Idempotency/IdempotencyStore.php
  - app/Domain/Api/Models/IdempotencyKey.php
  - app/Domain/Audit/KokpitLogActivityAction.php
  - app/Http/Middleware/EnsureActiveAdminApprovesMcp.php
  - app/Http/Middleware/EnsureIdempotency.php
  - app/Http/Middleware/LabelMcpActivitySource.php
  - app/Http/Controllers/McpApproveAuthorizationController.php
  - app/Mcp/Support/KokpitTool.php
  - app/Mcp/Support/IdempotentToolCall.php
  - app/Mcp/Servers/KokpitServer.php
  - app/Support/ProductionConfigGuard.php
  - app/Filament/Resources/McpConnectionResource.php
  - app/Filament/Resources/McpConnectionResource/Pages/ListMcpConnections.php
  - app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php
  - app/Filament/Support/McpConnectionGuideAction.php
  - routes/ai.php
  - routes/console.php
  - resources/views/oauth/authorize.blade.php
  - lang/cs/mcp.php
  - lang/cs/kokpit.php
  - README.md
  - CONTRIBUTING.md
  - .planning/REQUIREMENTS.md
  - .planning/phases/24-knowledge-center-mcp-server/24-CONTEXT.md
  - tests/TestCase.php
  - tests/Support/PassportKeys.php
  - tests/Support/ApiFixtures.php
  - tests/Support/PgSchema.php
  - tests/Support/RouteRules.php
  - tests/Support/PartnerMatrix.php
  - tests/Feature/Mcp/McpOAuthFlowTest.php
  - tests/Feature/Mcp/McpConnectionsTest.php
  - tests/Feature/Schema/OAuthTablesTest.php
  - tests/Feature/Schema/SchemaConventionsTest.php
  - tests/Arch/ModelDeclarationTest.php
  - tests/Arch/JobContractTest.php
  - tests/Unit/Support/ProductionConfigGuardTest.php
  - tests/Feature/Mcp/McpServerTest.php
  - tests/Feature/Mcp/GetArticleToolTest.php
  - tests/Feature/Mcp/KnowledgeReadToolsTest.php
  - tests/Feature/Mcp/CrmReadToolsTest.php
  - tests/Feature/Mcp/CreateArticleToolTest.php
  - tests/Feature/Mcp/UpdateArticleToolTest.php
  - tests/Feature/Mcp/KnowledgeTagToolsTest.php
  - tests/Feature/Mcp/IncidentToolsTest.php
  - tests/Feature/Mcp/PageRetrospectiveToolsTest.php
  - tests/Feature/Mcp/TaskWriteToolsTest.php
  - tests/Feature/Mcp/IdempotentToolCallTest.php
  - tests/Feature/Mcp/McpWriteChannelTest.php
  - tests/Feature/Api/McpConnectionGuideTest.php
  - tests/Feature/Api/IssueApiTokenTest.php
  - tests/Feature/Api/ApiTokenScreenTest.php
  - tests/Audit/McpAccessTest.php
  - tests/Audit/McpCanaryAuditTest.php
  - tests/Concurrency/McpIdempotencyConcurrencyTest.php
  - tests/Concurrency/mcp-idempotency-worker.php
  - tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php
  - tests/Concurrency/mcp-idempotency-takeover-worker.php
  - tests/Concurrency/McpIncidentRowConcurrencyTest.php
  - tests/Concurrency/IdempotencyConcurrencyTest.php
autonomous: true
requirements: [MCP-01, MCP-07, MCP-08]

estimate:
  tokens: 450000
  raw_tokens: 450000
  tasks: 3
  confidence: low

must_haves:
  truths:
    - "An MCP client that is given only the URL of /mcp gets a 401 whose WWW-Authenticate header points at the protected-resource metadata, registers itself dynamically, sends the Admin through the Filament login (with 2FA when required) to a Czech consent screen, exchanges the code with PKCE and then lists and calls all 22 tools with the access token (L-1, L-3)"
    - "/mcp accepts only Passport access tokens: an active Admin's Sanctum token gets 401 there while the same token still works on /api/v1; an OAuth token of a Partner, a role-less user or a deactivated Admin gets 401 on every request; a token without the mcp:use scope gets 403 (L-2, S-1)"
    - "Only a signed-in active Admin sees the consent screen and can approve; a Partner or deactivated session gets 403 and an Admin without 2FA (while 2FA is required) is sent to the panel instead (S-1)"
    - "Dynamic client registration accepts only loopback http redirects and the configured https domains (claude.ai and claude.com by default, MCP_REDIRECT_DOMAINS overrides), custom schemes only when listed in MCP_CUSTOM_SCHEMES, production refuses a wildcard; register, token and discovery endpoints are rate limited (S-3)"
    - "The Admin sees connected MCP clients under Správa, MCP připojení, and can disconnect one, after which its token gets 401; approval and revocation are in the activity log; access tokens live 60 minutes and refresh tokens 30 days with rotation (S-4)"
    - "Idempotency keys, read/write rate-limit buckets and the mcp activity rows are bound to the OAuth connection (client and Admin), so they survive the hourly access-token rotation (S-7)"
    - "Passport keys never enter git: production refuses to boot without PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY, tests and local development use git-ignored storage/oauth-*.key files, and the deployment step is documented (S-5)"
    - "The in-app guide 'Připojení AI klienta přes MCP' describes the OAuth sign-in with no token placeholder or header, and the REST token form offers only the five REST abilities (S-6)"
  artifacts:
    - path: routes/ai.php
      provides: "OAuth authorize, token, register and discovery routes; the /mcp group on the passport guard with the mcp:use scope gate"
      contains: "auth:mcp"
    - path: app/Providers/McpOAuthServiceProvider.php
      provides: "Passport wiring: own routes, no device grant, mcp:use scope and default scope, token lifetimes, consent view, client model, active-admin user provider, OAuth rate limiters"
      contains: "Passport::ignoreRoutes"
    - path: database/migrations/2026_12_02_000200_create_oauth_tables.php
      provides: "oauth_clients, oauth_access_tokens, oauth_auth_codes, oauth_refresh_tokens on the project key and timestamp conventions"
      contains: "uuidv7()"
    - path: app/Domain/Identity/Auth/ActiveAdminUserProvider.php
      provides: "The user provider of the mcp guard that resolves only active Admins"
      contains: "isActiveAdmin"
    - path: app/Domain/Identity/OAuth/McpConnection.php
      provides: "The one seam that reads the OAuth connection (client, user, token, scope) of the request user"
      contains: "Laravel\\Passport\\AccessToken"
    - path: app/Http/Middleware/EnsureActiveAdminApprovesMcp.php
      provides: "Consent gate: active Admin only, 2FA set up when required"
    - path: resources/views/oauth/authorize.blade.php
      provides: "Czech consent screen without external assets or client logo"
      contains: "passport.authorizations.approve"
    - path: app/Domain/Api/Idempotency/IdempotencyOwner.php
      provides: "Owner of an idempotency key: a personal access token or an OAuth connection"
      contains: "oauthConnection"
    - path: app/Domain/Identity/Actions/RevokeMcpConnection.php
      provides: "Server-side revocation of one Admin's tokens for one OAuth client, logged"
    - path: app/Filament/Resources/McpConnectionResource.php
      provides: "Admin-only list of connected MCP clients with a disconnect action"
      contains: "RevokeMcpConnection"
    - path: app/Filament/Support/McpConnectionGuideAction.php
      provides: "The OAuth connection guide modal"
    - path: tests/Feature/Mcp/McpOAuthFlowTest.php
      provides: "End-to-end proof of discovery, registration, consent, token exchange, refresh, tool calls and every refusal"
  key_links:
    - from: routes/ai.php
      to: app/Domain/Identity/Auth/ActiveAdminUserProvider.php
      via: "guard mcp (config/auth.php: driver passport, provider mcp_admins, driver kokpit-active-admins)"
      pattern: "auth:mcp"
    - from: app/Mcp/Support/KokpitTool.php
      to: app/Domain/Identity/OAuth/McpConnection.php
      via: "tokenMayUse() asks McpConnection::of(user)->grants(requiredAbility())"
      pattern: "McpConnection::of"
    - from: app/Mcp/Support/IdempotentToolCall.php
      to: app/Domain/Api/Idempotency/IdempotencyOwner.php
      via: "the key is claimed for IdempotencyOwner::oauthConnection(clientId, userId)"
      pattern: "oauthConnection"
    - from: app/Providers/ApiServiceProvider.php
      to: app/Domain/Identity/OAuth/McpConnection.php
      via: "bucketKey() uses the connection key before the Sanctum token id"
      pattern: "McpConnection"
    - from: app/Domain/Audit/KokpitLogActivityAction.php
      to: app/Domain/Identity/OAuth/McpConnection.php
      via: "rows of source mcp get properties.oauth_client_id"
      pattern: "oauth_client_id"
    - from: app/Providers/McpOAuthServiceProvider.php
      to: resources/views/oauth/authorize.blade.php
      via: "Passport::authorizationView('oauth.authorize')"
      pattern: "authorizationView"
    - from: app/Filament/Resources/McpConnectionResource.php
      to: app/Domain/Identity/Actions/RevokeMcpConnection.php
      via: "row action Odpojit"
      pattern: "RevokeMcpConnection"
---

<objective>
Switch authentication of the one MCP endpoint `/mcp` from Sanctum bearer tokens to OAuth 2.1 served by Laravel Passport and laravel/mcp's OAuth routes, keep the REST API on Sanctum, give the Admin a panel screen to see and disconnect MCP clients, keep idempotency, rate limits and the audit trail working across token rotation, and rewrite the in-app guide "Připojení AI klienta přes MCP" and the project docs for the OAuth sign-in.

Purpose: AI clients such as Claude Code and Claude on the web connect by URL and an approval in the browser, with no long-lived secret copied into a config file, while the security model (active Admin only, Partner never, every request re-checked) stays as strict as before.

Output: Passport installed with project-convention tables, OAuth routes and consent screen, the /mcp guard switch, an MCP connections screen, connection-bound idempotency/limits/audit, migrated tests, updated guide and docs.

Locked decisions (owner, this quick task; they override PD-24-2 and 24-CONTEXT D-02 "OAuth deferred"):
- L-1: Laravel Passport (MIT) is the OAuth server, wired with laravel/mcp's Mcp::oauthRoutes().
- L-2: /mcp accepts OAuth only; Sanctum tokens no longer open it. /api/v1 keeps Sanctum unchanged.
- L-3: An approved connection always gets all four MCP abilities (knowledge read/write, crm read/write) through one scope `mcp:use`; no per-ability consent.

Settlements this plan makes (the "must settle" list of the request):
- S-1: Active Admin only at the consent screen and on every /mcp request (guard user provider + consent middleware); the consent screen runs on the panel's web session and honours the 2FA requirement.
- S-2: Passport tables follow the uuid v7, timestamptz and FK conventions; the 80-character league token identifiers are documented schema exemptions.
- S-3: Dynamic registration is restricted by mcp.redirect_domains (env MCP_REDIRECT_DOMAINS, default loopback plus claude.ai and claude.com), custom schemes are opt-in (env MCP_CUSTOM_SCHEMES), production refuses a wildcard; register, token and discovery endpoints are throttled.
- S-4: Access token 60 minutes, refresh token 30 days with rotation; an "MCP připojení" panel screen lists and disconnects clients; deactivating an Admin cuts access on the next request.
- S-5: Keys only from env (production, guarded) or git-ignored storage files (local, tests); deployment documented.
- S-6: The four MCP abilities are no longer offered or accepted for REST tokens.
- S-7: Idempotency, buckets and activity labelling are bound to the OAuth connection.
- S-8: Passport ^13.12 (illuminate ^12|^13, league/oauth2-server ^9.2 whose 9.4+ releases declare PHP 8.5); Passport's HasApiTokens trait is NOT added to User (its typed $accessToken property is fatal next to Sanctum's, and its tokens() signature clashes); Passport's guard only calls withAccessToken(), which Sanctum's trait already provides.
</objective>

<execution_context>
@~/.claude/gsd-core/workflows/execute-plan.md
@~/.claude/gsd-core/templates/summary.md
</execution_context>

<context>
@.claude/CLAUDE.md
@.planning/STATE.md
@.planning/phases/24-knowledge-center-mcp-server/24-CONTEXT.md
@routes/ai.php
@app/Providers/ApiServiceProvider.php
@app/Mcp/Support/KokpitTool.php
@app/Mcp/Support/IdempotentToolCall.php

Working rules (from .claude/CLAUDE.md and the owner's memory notes):
- Work on the main working tree, sequentially. Tests, migrations and static analysis run in DDEV only: `ddev exec php -d memory_limit=1G vendor/bin/pest ...`, never `--parallel`. Migrations: `ddev exec php artisan migrate`.
- Fictional data only in code, tests, docs and planning files: `example.com`, `kokpit.example.com`, company ID `12345678`, paths like `/Users/example/`. Never a real host, token or key. The public vendor domains claude.ai and claude.com are allowed as config defaults because the request names them.
- Before every commit: `git status`, `git diff --staged`, `scripts/check-sensitive.sh`. Never bypass lefthook (`--no-verify`, `LEFTHOOK=0`). Stage only the files of the task by path.
- Commit messages follow the owner's Conventional Commits prompt; the branch `feature/CERP-11` carries the key, so add the footer `Refs: CERP-11`.
- Planning docs and code comments are English; every UI string is Czech and lives in lang/cs.

Package legitimacy (no RESEARCH.md for a quick task): laravel/passport is the owner-named first-party Laravel package [VERIFIED: packagist laravel/passport v13.12.0 published 2026-11-17, MIT, requires illuminate/* ^12.0|^13.0, league/oauth2-server ^9.2, firebase/php-jwt ^6.4|^7.0, phpseclib/phpseclib ^4.0.1, symfony/psr-http-message-bridge ^7.1|^8.0, php-http/discovery ^1.20; league/oauth2-server 9.5.0 is MIT and declares PHP ~8.5.0]. php-http/discovery is already in composer.json allow-plugins. `composer check-licenses` gates the transitive set.

<interfaces>
Read from laravel/mcp v1.3.0 (vendor/laravel/mcp) and laravel/passport v13.12.0 source. After installing, confirm against vendor/laravel/passport.

laravel/mcp:
- `Laravel\Mcp\Server\Registrar::OAUTH_SCOPE` is the string `mcp:use`.
- `Mcp::oauthRoutes(string $oauthPrefix = 'oauth', bool $registration = true)`: calls ensureMcpScope() (adds mcp:use to Passport::$scopes), registers GET `/.well-known/oauth-protected-resource` (name mcp.oauth.protected-resource, only when no exact GET route exists), GET `/.well-known/oauth-authorization-server` (mcp.oauth.authorization-server, same rule), GET `/.well-known/oauth-protected-resource/{path}` (mcp.oauth.protected-resource.nested), GET `/.well-known/oauth-authorization-server/{path}` (mcp.oauth.authorization-server.nested) and, when $registration, POST `{prefix}/register` (mcp.oauth.register). The authorization-server metadata calls route('passport.authorizations.authorize') and route('passport.token') and lists registration_endpoint only when Router::has('mcp.oauth.register').
- `Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController`: validates redirect_uris against config `mcp.redirect_domains` ('*' allows all; an entry whose host is localhost, 127.0.0.1 or [::1] allows any http loopback URI on any port; any other entry is a prefix match after a trailing slash is appended) and `mcp.custom_schemes`; creates a public client with `Laravel\Passport\ClientRepository::createAuthorizationCodeGrantClient(name, redirectUris, confidential: false, enableDeviceFlow: false)`; answers 201 with client_id, or 400 invalid_redirect_uri / invalid_client_metadata.
- `Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader`: on a 401 of a route that lists it, sets `WWW-Authenticate` with `resource_metadata` = route('mcp.oauth.protected-resource.nested', path = request path) when that route exists. Mcp::web() puts it on the POST route only, after the group middleware, so it must also be the first group middleware to wrap the guard's 401.
- routes/ai.php is loaded by the laravel/mcp provider inside `Route::group([], ...)`: no middleware group applies by default.

laravel/passport 13:
- `Passport::ignoreRoutes()` (call in a provider's register()), `Passport::$deviceCodeGrantEnabled` (public static bool, default true; PurgeCommand touches oauth_device_codes while it is true), `Passport::tokensCan(array)`, `Passport::setDefaultScope(array|string)`, `Passport::hasScope(string)`, `Passport::tokensExpireIn(DateInterval)`, `Passport::refreshTokensExpireIn(DateInterval)`, `Passport::authorizationView(string|Closure)`, `Passport::useClientModel(string)`, `Passport::keyPath(string)`, `Passport::token()`, `Passport::refreshToken()`, `Passport::authCode()`. `$revokeRefreshTokenAfterUse` defaults to true (rotation). Default access token lifetime is one year, so it must be set.
- Keys: config passport.private_key / passport.public_key (a literal backslash-n in the value becomes a newline); when empty, the files storage/oauth-private.key and storage/oauth-public.key. `php artisan passport:keys [--force] [--length=4096]` writes the files.
- Guard driver `passport` (Laravel\Passport\Guards\TokenGuard): validates the JWT through the ResourceServer (signature, expiry, token row not revoked), rejects a revoked client, then `$provider->retrieveById(oauth_user_id)` and `$user->withAccessToken(Laravel\Passport\AccessToken::fromPsrRequest($psr))`. It also reports every rejected bearer (`report($e)` of League\OAuth2\Server\Exception\OAuthServerException) and accepts a `laravel_token` cookie with a TransientToken that can() every scope (only issued by CreateFreshApiToken, which Kokpit never uses).
- `Laravel\Passport\AccessToken`: `can(string $scope)`, attributes `oauth_access_token_id`, `oauth_client_id`, `oauth_user_id`, `oauth_scopes` readable as properties.
- `Laravel\Passport\Http\Middleware\CheckTokenForAnyScope::using(string ...$scopes): string` yields `Laravel\Passport\Http\Middleware\CheckTokenForAnyScope:mcp:use`; a missing scope throws MissingScopeException (403).
- Controllers (namespace Laravel\Passport\Http\Controllers): `AuthorizationController@authorize` (GET, renders the authorization view with client, user, scopes, request, authToken; auto-approves when the user already holds an unexpired token of that client with the scopes), `ApproveAuthorizationController@approve` (POST, needs auth_token equal to the session value), `DenyAuthorizationController@deny` (DELETE), `AccessTokenController@issueToken` (POST /oauth/token). Passport's own routes/web.php names them passport.authorizations.authorize, passport.authorizations.approve, passport.authorizations.deny, passport.token.
- `Laravel\Passport\Client` uses HasUuids, table oauth_clients, casts redirect_uris and grant_types to arrays, relation tokens(). `Laravel\Passport\Token` table oauth_access_tokens, string key, relation refreshToken().
- Passport's HasApiTokens trait declares `protected ?ScopeAuthorizable $accessToken = null` and `tokens(): HasMany`; Sanctum's trait declares an untyped `$accessToken` and `tokens()` MorphMany. They cannot share a class.
- Bridge for the test fixture: `new Laravel\Passport\Bridge\AccessToken(?string $userIdentifier, array $scopes, ClientEntityInterface $client)`, then setIdentifier(string), setExpiryDateTime(DateTimeImmutable), setPrivateKey(League\OAuth2\Server\CryptKey), toString(); `Laravel\Passport\Bridge\ClientRepository::getClientEntity(string)`, `new Laravel\Passport\Bridge\Scope(string)`, `Laravel\Passport\Bridge\AccessTokenRepository::persistNewAccessToken(entity)`; `new League\OAuth2\Server\CryptKey(string $keyPathOrContent, ?string $passPhrase = null, bool $keyPermissionsCheck = true)`.
- `passport:purge [--revoked] [--expired] [--hours=168]`.

Kokpit seams touched:
- `App\Providers\ApiServiceProvider`: Sanctum::authenticateAccessTokensUsing (active Admin check), limiters api-read / api-write keyed by private static bucketKey(Request).
- `App\Mcp\Support\KokpitTool::tokenMayUse(mixed $user): bool` (private), used by shouldRegister() and handle().
- `App\Mcp\Support\IdempotentToolCall::run(User $actor, string $tool, array $arguments, Closure $work): array`, private static tokenId(mixed $user): ?string.
- `App\Domain\Api\Idempotency\IdempotencyStore::claim(string $tokenId, string $key, string $requestHash): IdempotencyClaim`, private insert() with insertOrIgnore (ON CONFLICT DO NOTHING without a target).
- `App\Domain\Audit\KokpitLogActivityAction::addTokenId(Model $activity)` for source mcp.
- `App\Http\Middleware\ThrottleMcpCalls::limiterFor(Request): string` picks api-read or api-write.
- Test helpers: `Tests\Support\ApiFixtures::admin()`, `::token(User, list<string>, ?CarbonInterface)` (Sanctum), `Tests\Support\McpHttp::call/list/raw/legacyInitialize` (send a bearer string), `Tests\Support\Canary::partnerFor(?string)`, `::userWithoutRole(?string)`.
</interfaces>
</context>

<source_coverage_audit>
| Source | Item | Covered by |
|--------|------|------------|
| GOAL | /mcp authenticates with OAuth 2.1 instead of Sanctum bearer tokens | Task 1 |
| GOAL | In-app guide "Připojení AI klienta přes MCP" updated | Task 3 |
| GOAL | Other docs describing MCP sign-in updated (README, CONTRIBUTING, routes and server texts, requirements) | Task 3 |
| CONTEXT | L-1 Passport + Mcp::oauthRoutes() | Task 1 |
| CONTEXT | L-2 /mcp OAuth only, REST on Sanctum | Task 1 (guard switch, REST regression check), Task 3 (suite) |
| CONTEXT | L-3 all four abilities through one mcp:use scope, no per-ability consent | Task 1 (McpConnection::grants, default scope, consent screen), Task 3 (tests) |
| CONTEXT | S-1 active Admin only at consent and on every request, Filament session and 2FA | Task 1 |
| CONTEXT | S-2 uuid v7 Passport tables and schema tests | Task 1 |
| CONTEXT | S-3 restricted dynamic registration, env config, defaults, custom schemes opt-in, rate limits | Task 1 |
| CONTEXT | S-4 lifetimes, panel list and revocation, deactivation cuts access | Task 1 (lifetimes, provider), Task 2 (panel, revoke) |
| CONTEXT | S-5 keys never committed, env or storage, deploy documented | Task 1 (guard, test keys), Task 3 (docs) |
| CONTEXT | S-6 MCP abilities on the REST token form | Task 3 |
| CONTEXT | S-7 buckets, idempotency, activity labelling with Passport tokens | Task 2 |
| CONTEXT | S-8 Laravel 13 / PHP 8.5 compatibility, HasApiTokens conflict | Task 1 |
| REQ | MCP-01 (endpoint authentication), MCP-07 (audit of the credential), MCP-08 (Admin-only proof) | Tasks 1, 2, 3; wording updated in Task 3 |
| RESEARCH | none for a quick task | n/a |

Deferred ideas: none. Excluded on purpose: device-code grant, password grant, implicit grant, Passport JSON API routes, per-ability scopes (L-3), CORS for browser-based MCP clients, Client ID Metadata Documents.
</source_coverage_audit>

<tasks>

<task type="tracer">
  <name>Task 1: End-to-end OAuth: an MCP client registers, an active Admin approves, the access token lists the tools</name>
  <files>composer.json, composer.lock, config/passport.php, config/mcp.php, config/auth.php, config/kokpit.php, .env.example, bootstrap/providers.php, bootstrap/app.php, database/migrations/2026_12_02_000200_create_oauth_tables.php, app/Providers/McpOAuthServiceProvider.php, app/Providers/ApiServiceProvider.php, app/Providers/AccessServiceProvider.php, app/Providers/Filament/AdminPanelProvider.php, app/Domain/Identity/Models/User.php, app/Domain/Identity/Models/OAuthClient.php, app/Domain/Identity/Auth/ActiveAdminUserProvider.php, app/Domain/Identity/OAuth/McpConnection.php, app/Http/Middleware/EnsureActiveAdminApprovesMcp.php, app/Mcp/Support/KokpitTool.php, app/Support/ProductionConfigGuard.php, routes/ai.php, resources/views/oauth/authorize.blade.php, lang/cs/mcp.php, tests/TestCase.php, tests/Support/PassportKeys.php, tests/Support/ApiFixtures.php, tests/Support/PgSchema.php, tests/Support/RouteRules.php, tests/Feature/Mcp/McpOAuthFlowTest.php, tests/Feature/Schema/OAuthTablesTest.php, tests/Feature/Schema/SchemaConventionsTest.php, tests/Arch/ModelDeclarationTest.php, tests/Unit/Support/ProductionConfigGuardTest.php</files>
  <read_first>routes/ai.php, app/Providers/ApiServiceProvider.php, config/sanctum.php, config/auth.php, app/Mcp/Support/KokpitTool.php, app/Domain/Identity/Models/User.php, app/Domain/Identity/Models/PersonalAccessToken.php (package-model subclass precedent), database/migrations/2026_10_07_151910_create_personal_access_tokens_table.php, database/migrations/2026_10_14_000300_create_api_idempotency_keys_table.php (constraint style), resources/views/pay/show.blade.php and routes/public.php (standalone page with SetUpPanel), app/Http/Middleware/EnsureAdminHasTwoFactor.php, app/Support/ProductionConfigGuard.php, bootstrap/app.php, app/Providers/Filament/AdminPanelProvider.php, tests/Support/ApiFixtures.php, tests/Support/McpHttp.php, tests/Support/PgSchema.php, tests/Support/RouteRules.php, tests/Feature/Schema/SchemaConventionsTest.php, tests/TestCase.php, vendor/laravel/mcp/src/Server/Registrar.php, vendor/laravel/mcp/src/Server/Http/Controllers/OAuthRegisterController.php, vendor/laravel/mcp/config/mcp.php, and after step 1 vendor/laravel/passport/src/PassportServiceProvider.php, vendor/laravel/passport/routes/web.php, vendor/laravel/passport/src/Guards/TokenGuard.php, vendor/laravel/passport/database/migrations/</read_first>
  <action>
Wire one path through every layer: dependency, config, schema, guard, consent, routes, tool check and a test that runs the whole OAuth flow. Write it production-quality; later tasks only expand it.

1. Dependency (L-1, S-8). Run `ddev composer require laravel/passport:^13.12`. If composer cannot resolve, retry with `--update-with-dependencies` (only the new package's dependency tree; never a blanket update). Confirm with `ddev composer show laravel/passport league/oauth2-server lcobucci/jwt` that league/oauth2-server is 9.4 or newer (first line declaring PHP 8.5), then run `ddev exec composer check-licenses`. Do not run `passport:install` and do not publish Passport's migrations: they create bigint user columns and clients.

2. Config.
- New config/passport.php, written by hand in the project comment style: guard `web` (the panel session approves clients), middleware empty, private_key from env PASSPORT_PRIVATE_KEY, public_key from env PASSPORT_PUBLIC_KEY, no connection key. Comment: production sets both as secrets (ProductionConfigGuard enforces it); local and test keys are the git-ignored files storage/oauth-private.key and storage/oauth-public.key.
- New config/mcp.php (S-3): redirect_domains parsed from env MCP_REDIRECT_DOMAINS (split on commas, trimmed, empty entries dropped, list re-indexed), default `http://localhost,https://claude.ai,https://claude.com`. Comment that the localhost entry lets laravel/mcp accept any http loopback host and port, which Claude Code uses, and the two https entries are the callbacks of Claude on the web and desktop. custom_schemes parsed the same way from MCP_CUSTOM_SCHEMES with an empty default (opt-in, for example cursor or vscode). authorization_server null. tool_search copied from the vendor file. clients an empty array: Kokpit makes no outbound MCP calls, and the vendor examples read env keys that tests/Feature/Repo/EnvExampleTest.php would then require.
- config/auth.php: add guard `mcp` with driver `passport` and provider `mcp_admins`; add provider `mcp_admins` with driver `kokpit-active-admins` and model User::class. Keep `web` first and the defaults unchanged.
- config/kokpit.php, inside the existing `mcp` block, add `oauth`: access_token_minutes 60, refresh_token_days 30, rate_limit register_per_minute 5, register_per_day 50, token_per_minute 30, metadata_per_minute 60. Document each key in the block comment as a literal starting point.
- .env.example: add commented lines for PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY (production secrets, leave unset locally) and for MCP_REDIRECT_DOMAINS and MCP_CUSTOM_SCHEMES with their defaults, so EnvExampleTest passes in both directions.

3. Schema (S-2). New migration database/migrations/2026_12_02_000200_create_oauth_tables.php with the four tables in FK order and down() dropping them in reverse:
- oauth_clients: uuid id primary with default uuidv7(); nullableUuidMorphs owner; string name; string secret nullable; string provider nullable; text redirect_uris; text grant_types; boolean revoked default false; timestampsTz.
- oauth_access_tokens: char(80) id primary (the league identifier, also the JWT jti); foreignUuid user_id nullable, constrained to users, cascade on delete; foreignUuid client_id constrained to oauth_clients, cascade on delete; string name nullable; text scopes nullable; boolean revoked default false; timestampsTz; timestampTz expires_at NOT NULL (every credential expires); composite index (client_id, user_id).
- oauth_auth_codes: char(80) id primary; foreignUuid user_id NOT NULL constrained to users, cascade; foreignUuid client_id constrained to oauth_clients, cascade; text scopes nullable; boolean revoked default false; timestampTz expires_at NOT NULL.
- oauth_refresh_tokens: char(80) id primary; char(80) access_token_id with an FK to oauth_access_tokens.id, cascade on delete, indexed; boolean revoked default false; timestampTz expires_at NOT NULL.
- No oauth_device_codes table: step 4 switches the device grant off.
- tests/Support/PgSchema.php EXEMPT gains oauth_access_tokens.id, oauth_auth_codes.id, oauth_refresh_tokens.id and oauth_refresh_tokens.access_token_id. Reason: league/oauth2-server generates the 80-character identifier, which is the JWT jti or the id inside the encrypted code or refresh payload, and Passport looks rows up by it. Update the exact-list expectation and its test title in tests/Feature/Schema/SchemaConventionsTest.php.
- New tests/Feature/Schema/OAuthTablesTest.php, modeled on an existing per-table schema test. It asserts the uuid client keys with the uuidv7() default, the FKs with cascade, NOT NULL expires_at on the three token tables, and that oauth_device_codes does not exist.
- Run `ddev exec php artisan migrate`.

4. Wiring (L-1, L-3, S-1, S-4, S-8). New app/Providers/McpOAuthServiceProvider.php, registered in bootstrap/providers.php after ApiServiceProvider.
- register(): call Passport::ignoreRoutes(), because step 6 registers only the needed routes with Kokpit middleware. Set Passport::$deviceCodeGrantEnabled to false.
- boot(), part 1: Passport::useClientModel(OAuthClient::class). Passport::tokensCan with Registrar::OAUTH_SCOPE and an English description (never shown), and Passport::setDefaultScope([Registrar::OAUTH_SCOPE]), so a client that sends no scope still gets the one scope (L-3).
- Comment that these scope calls must stay in the provider. Production runs `php artisan optimize`, a cached route file never executes routes/ai.php, and without them Mcp::oauthRoutes() would never add the scope, so every authorization would fail with invalid_scope.
- boot(), part 2: Passport::tokensExpireIn and refreshTokensExpireIn from config kokpit.mcp.oauth (CarbonInterval minutes and days). Refresh rotation stays on, the Passport default. Passport::authorizationView('oauth.authorize').
- boot(), part 3: Auth::provider('kokpit-active-admins', ...) returning a new ActiveAdminUserProvider over the app hasher and User::class.
- boot(), part 4: named limiters. mcp-oauth-register has two limits per client IP, per minute and per day. mcp-oauth-token and mcp-oauth-metadata are per minute per IP. Values come from kokpit.mcp.oauth.rate_limit, and the 429 answers JSON.
- bootstrap/app.php: dontReport League\OAuth2\Server\Exception\OAuthServerException. Passport's guard reports every rejected bearer, so an expired token or an old API token sent to /mcp would fill the log. Passport's token endpoint converts league errors into its own exception class, so server errors there stay visible.
- New app/Domain/Identity/Models/OAuthClient.php extends Laravel\Passport\Client and carries #[NotPartnerScoped] with a reason (an OAuth client registration, Admin-only infrastructure, read before any MCP user exists). AccessServiceProvider: Gate::policy(OAuthClient::class, AdminOnlyPolicy::class). tests/Arch/ModelDeclarationTest.php: add OAuthClient to the "finds every model" list and to the authentication-models attribute test.
- User model, part 1: add a public isActiveAdmin() (deactivated_at null and the Admin role). Use it in ApiServiceProvider's Sanctum callback, whose behaviour is unchanged.
- User model, part 2: pin spatie's guard with a protected guard_name property set to `web`. Comment why: the mcp guard calls Auth::shouldUse('mcp'), and spatie would otherwise resolve a User's role guard to mcp, because the mcp provider names the same model.
- User model, part 3: do not add Passport's HasApiTokens trait or the OAuthenticatable interface. Its typed $accessToken property is a fatal conflict with Sanctum's trait, and the interface's tokens() signature clashes with Sanctum's relation. Passport's guard only calls withAccessToken(), which Sanctum's trait provides, so currentAccessToken() returns Passport's AccessToken during an /mcp request. Put this reasoning in the class docblock.
- New app/Domain/Identity/Auth/ActiveAdminUserProvider.php extends EloquentUserProvider. retrieveById, retrieveByToken and retrieveByCredentials return the user only when it is a User and isActiveAdmin(), otherwise null. It is the single choke point of the mcp guard, like Sanctum::authenticateAccessTokensUsing for the REST API, so a Partner, a role-less user and a deactivated Admin get 401 on every request (S-1, S-4).
- New app/Domain/Identity/OAuth/McpConnection.php, a final readonly class.
  - Static of(mixed $user): ?self returns a connection only when the user is a User whose currentAccessToken() is an instance of Laravel\Passport\AccessToken. Never accept Passport's TransientToken (the cookie path that can() every scope). It also needs non-empty oauth_client_id and oauth_access_token_id, and oauth_user_id equal to the user's key.
  - Public properties: clientId, userId, accessTokenId.
  - grants(ApiAbility $ability): bool is true when the ability is one of ApiAbility::mcp() and the token can Registrar::OAUTH_SCOPE (L-3: an approved connection holds all four).
  - bucketKey(): string returns `mcp:` followed by the client id, a colon and the user id.
- KokpitTool: tokenMayUse() returns McpConnection::of($user)?->grants(static::requiredAbility()) === true. Rewrite the class docblock in terms of the OAuth connection: the route checks the scope, the tool re-checks it.

5. Consent (S-1).
- New app/Http/Middleware/EnsureActiveAdminApprovesMcp.php for the three authorize routes. The web-guard user must be a User and isActiveAdmin(); otherwise abort 403 with __('mcp.oauth.forbidden').
- When config kokpit.require_admin_two_factor is true and getAppAuthenticationSecret() of the user is blank, redirect to the admin panel URL instead of showing consent. There the panel's EnsureAdminHasTwoFactor forces the set-up, and the MCP client simply starts the sign-in again.
- New resources/views/oauth/authorize.blade.php, a standalone Czech page modeled on resources/views/pay/show.blade.php: Filament styles and theme, no external font, no client logo, no script.
- It shows the client name (escaped, chosen by the client), the redirect host in bold and the full redirect URI. Take the URI from the request query redirect_uri, which league has already matched against the registered list, else the client's first redirect URI. It also shows the signed-in Admin's e-mail.
- It lists the four abilities with the existing kokpit.api_tokens.abilities and ability_descriptions keys, as everything the connection may do (L-3), and warns the Admin to approve only a connection they started themselves just now.
- The approve form POSTs to route('passport.authorizations.approve'). The deny form uses the method DELETE to route('passport.authorizations.deny'). Each has the CSRF field and hidden client_id, state (empty) and auth_token fields.
- Strings go in lang/cs/mcp.php under `oauth`: title, heading with the client name, redirect line, signed-in line, grants line, warning, approve, deny, forbidden.
- Add `'*/oauth/*'` to spaUrlExceptions in app/Providers/Filament/AdminPanelProvider.php, so the intended redirect after the Filament login is a full page load and not an SPA swap.

6. Routes. Rewrite the header comment of routes/ai.php: OAuth replaces the deferred decision PD-24-2 / D-02 by owner decision 2026-12-02; explain the guard, the scope gate and why the header middleware comes first. Register:
- Mcp::oauthRoutes(registration: false) inside a Route::middleware('throttle:mcp-oauth-metadata') group, for the four discovery routes.
- POST oauth/register to Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController, named mcp.oauth.register so the metadata keeps registration_endpoint, with middleware throttle:mcp-oauth-register.
- POST oauth/token to Passport's AccessTokenController@issueToken, named passport.token, with middleware throttle:mcp-oauth-token.
- GET, POST and DELETE oauth/authorize to Passport's AuthorizationController@authorize, ApproveAuthorizationController@approve and DenyAuthorizationController@deny, named passport.authorizations.authorize, .approve and .deny.
- All three authorize routes get the middleware list: web, `Filament\Http\Middleware\SetUpPanel:admin`, auth:web, Filament\Http\Middleware\AuthenticateSession (the same session-hash check as the panel), EnsureActiveAdminApprovesMcp. A guest is redirected to the panel login with the intended URL kept.
- Do not register token/refresh (cookie tokens), device, or Passport's JSON API routes.
- The /mcp group middleware becomes, in this order: AddWwwAuthenticateHeader::class (first, so the guard's 401 carries resource_metadata), auth:mcp, CheckTokenForAnyScope::using(Registrar::OAUTH_SCOPE), LabelMcpActivitySource, ThrottleMcpCalls. Mcp::web() stays as is.
- The Sanctum guard and the old any-of ability gate leave this group (L-2). routes/api.php stays untouched.
- tests/Support/RouteRules.php publicRoutes gains:
  - passport.token: means token (an authorization code with the PKCE verifier, or a refresh token), throttled.
  - mcp.oauth.register: means none (open dynamic registration limited to the configured redirect domains), throttled.
  - The four mcp.oauth discovery route names: means none (public OAuth metadata), throttled.
  - The authorize routes carry auth:web and need no entry.

7. Keys and production guard (S-3, S-5).
- ProductionConfigGuard refuses to boot in production when passport.private_key or passport.public_key is empty. Explain in the message that several containers must sign and verify with one key pair, and storage files are per container.
- It also refuses when mcp.redirect_domains contains `*`. Extend tests/Unit/Support/ProductionConfigGuardTest.php for both checks.
- New tests/Support/PassportKeys.php with ensure(): when config passport.private_key is empty and Passport::keyPath('oauth-private.key') is missing, run Artisan passport:keys with length 2048. Call it from tests/TestCase.php createApplication() after the database-name check. The concurrency worker scripts boot the plain application and read the same files.
- The files are ignored by the /storage/*.key rule of .gitignore; never stage them.
- tests/Support/ApiFixtures.php: keep token() for Sanctum (REST) and add two helpers.
  - mcpClient(): OAuthClient creates a public authorization-code client through Laravel\Passport\ClientRepository::createAuthorizationCodeGrantClient with a fictional loopback redirect and confidential false.
  - mcpToken(User $user, array $scopes = [Registrar::OAUTH_SCOPE], ?CarbonInterface $expiresAt = null, ?OAuthClient $client = null): string mints a real signed access token. Build a Bridge AccessToken for the user's key with Bridge Scope entities and the client entity from Bridge ClientRepository. Give it a random 80-hex identifier, an expiry (default now plus one hour) and a CryptKey from config passport.private_key or the key file, with the permission check off. Persist it with Bridge AccessTokenRepository::persistNewAccessToken and return toString().

8. Tracer test: new tests/Feature/Mcp/McpOAuthFlowTest.php. Use fictional values only, a random PKCE verifier with its S256 challenge, and helpers prefixed `mcpOAuthFlow`.
- (a) Discovery. POST /mcp without a token answers 401 JSON, and its WWW-Authenticate header contains resource_metadata ending in /.well-known/oauth-protected-resource/mcp. That document names resource url('/mcp') and the authorization server. /.well-known/oauth-authorization-server lists the authorize, token and registration endpoints, S256 and the scope mcp:use.
- (b) Registration. POST /oauth/register with a loopback redirect answers 201 with a public client. An https redirect outside the configured domains answers 400 invalid_redirect_uri. The claude.ai callback path answers 201. A custom scheme answers 400 until it is listed in config mcp.custom_schemes.
- (c) Authorization:
  - GET /oauth/authorize (response_type code, client_id, redirect_uri, code_challenge, S256, state, scope mcp:use) as a guest redirects to the panel login.
  - As an active Admin on the web guard it answers 200 with the Czech consent page, which names the client and the redirect host.
  - POST approve with the auth_token from the page redirects to the loopback URI with a code and the same state.
  - POST /oauth/token with the code and the verifier returns access_token, refresh_token and expires_in 3600.
- (d) Use. McpHttp::list with the access token lists all 22 tools, and a read tool call succeeds.
- (e) Rotation. The refresh grant returns a new pair, and the old access token now answers 401.
- (f) Consent refusals: a Partner session gets 403 on GET and POST authorize, a deactivated Admin's session gets 403, and an Admin without app authentication while require_admin_two_factor is on is redirected to the panel with no consent shown.
- (g) Resource refusals, part 1: a Sanctum token of an active Admin carrying all nine abilities answers 401 at /mcp, while the same token still answers 200 on GET /api/v1/time-entries (L-2).
- (g) Resource refusals, part 2: mcpToken of a Partner, of a role-less user and of a deactivated Admin answers 401. mcpToken with an empty scope list answers 403.
- (h) Passport::hasScope('mcp:use') is true, and a burst of POST /oauth/register over the per-minute limit answers 429.
  </action>
  <verify>
    <automated>ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Mcp/McpOAuthFlowTest.php tests/Feature/Schema/OAuthTablesTest.php tests/Feature/Schema/SchemaConventionsTest.php tests/Audit/RouteAuditTest.php tests/Arch/ModelDeclarationTest.php tests/Unit/Support/ProductionConfigGuardTest.php tests/Feature/Api/AuthenticationTest.php tests/Feature/Repo/EnvExampleTest.php && ddev exec composer check-licenses</automated>
    <automated>test "$(grep -v '^\s*\*\|^\s*//\|^\s*/\*' routes/ai.php | grep -c 'auth:sanctum')" -eq 0   [HEAD=1 EXPECT==0]</automated>
    <automated>test "$(grep -v '^\s*\*\|^\s*//\|^\s*/\*' routes/ai.php | grep -c 'auth:mcp')" -ge 1   [HEAD=0 EXPECT>=1]</automated>
    <automated>test "$(grep -v '^\s*\*\|^\s*//\|^\s*/\*' routes/ai.php | grep -c 'oauthRoutes')" -eq 1   [HEAD=0 EXPECT==1]</automated>
    <automated>test "$(grep -c '"laravel/passport"' composer.json)" -eq 1   [HEAD=0 EXPECT==1]</automated>
    <automated>git check-ignore -q storage/oauth-private.key && git check-ignore -q storage/oauth-public.key   (invariant: both ignored at HEAD and after)</automated>
  </verify>
  <done>Passport ^13.12 is locked with league/oauth2-server 9.4 or newer and a clean license check. The four OAuth tables follow the key conventions, with documented exemptions. The full flow test passes: discovery, registration limits, consent, PKCE exchange, tool list and call, refresh rotation, every consent and resource refusal, Sanctum still on /api/v1. The route audit, model declaration, env example and production guard tests pass. The task is committed.</done>
  <reversibility rating="costly">Adds a dependency and four tables and changes how /mcp authenticates. The owner settled it in this request, so no checkpoint; rollback is the migration's down() plus a revert.</reversibility>
</task>

<task type="auto" tdd="true">
  <name>Task 2: The connection survives token rotation, and the Admin sees and disconnects it</name>
  <files>database/migrations/2026_12_02_000300_bind_idempotency_keys_to_oauth_connections.php, app/Domain/Api/Idempotency/IdempotencyOwner.php, app/Domain/Api/Idempotency/IdempotencyStore.php, app/Domain/Api/Models/IdempotencyKey.php, app/Http/Middleware/EnsureIdempotency.php, app/Mcp/Support/IdempotentToolCall.php, app/Providers/ApiServiceProvider.php, app/Domain/Audit/KokpitLogActivityAction.php, app/Http/Middleware/LabelMcpActivitySource.php, app/Domain/Identity/Actions/RevokeMcpConnection.php, app/Domain/Identity/Jobs/PruneUnusedOAuthClients.php, app/Http/Controllers/McpApproveAuthorizationController.php, app/Filament/Resources/McpConnectionResource.php, app/Filament/Resources/McpConnectionResource/Pages/ListMcpConnections.php, routes/ai.php, routes/console.php, lang/cs/kokpit.php, tests/Feature/Mcp/McpConnectionsTest.php, tests/Feature/Mcp/IdempotentToolCallTest.php, tests/Feature/Mcp/McpWriteChannelTest.php, tests/Concurrency/McpIdempotencyConcurrencyTest.php, tests/Concurrency/mcp-idempotency-worker.php, tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php, tests/Concurrency/mcp-idempotency-takeover-worker.php, tests/Concurrency/McpIncidentRowConcurrencyTest.php, tests/Concurrency/IdempotencyConcurrencyTest.php, tests/Support/PartnerMatrix.php, tests/Arch/JobContractTest.php</files>
  <read_first>app/Domain/Api/Idempotency/IdempotencyStore.php, app/Domain/Api/Models/IdempotencyKey.php, app/Http/Middleware/EnsureIdempotency.php, app/Mcp/Support/IdempotentToolCall.php, app/Domain/Audit/KokpitLogActivityAction.php, app/Http/Middleware/ThrottleMcpCalls.php, app/Domain/Identity/Actions/RevokeApiToken.php, app/Filament/Resources/ApiTokenResource.php (revoke action, AccessRule, query scoping), app/Domain/Api/Jobs/PurgeExpiredIdempotencyKeys.php, routes/console.php, tests/Arch/JobContractTest.php, tests/Support/PartnerMatrix.php (resources list), tests/Feature/Mcp/IdempotentToolCallTest.php, tests/Concurrency/McpIdempotencyConcurrencyTest.php, vendor/laravel/passport/src/Http/Controllers/ApproveAuthorizationController.php, vendor/laravel/passport/src/Http/Controllers/RetrievesAuthRequestFromSession.php, app/Domain/Identity/OAuth/McpConnection.php (Task 1)</read_first>
  <behavior>
    - A create tool called with one idempotency_key before and after a refresh (new access token, same client and Admin) creates one row, and the second call replays the stored result.
    - An api_idempotency_keys row of an MCP call carries oauth_client_id and user_id and no token_id; a REST row is unchanged; the database refuses a row with both owners or with neither.
    - MCP calls of one connection share one read and one write bucket across token rotation; a REST token of the same Admin has its own bucket.
    - An activity row of source mcp carries properties.oauth_client_id equal to the connection's client id.
    - Správa, MCP připojení lists only the clients holding a non-revoked access token of the signed-in Admin. Odpojit revokes that Admin's access tokens, refresh tokens and auth codes of the client and logs mcp_connection.revoked; the next /mcp call with the old token answers 401. A Partner gets 403 on the page.
    - Approving a client logs mcp_connection.approved with the client id and name.
    - PruneUnusedOAuthClients deletes clients older than 24 hours that never got an auth code or an access token and keeps every other client.
  </behavior>
  <action>
Write the tests of the behavior block first in a new tests/Feature/Mcp/McpConnectionsTest.php (helpers prefixed `mcpConnections`), and the idempotency cases in the migrated tests, then implement until they pass.

1. Idempotency owner (S-7). The key binds to the stable connection, not to the access token, because tokens rotate every hour and a retry across a refresh must replay, not create twice.
- New migration database/migrations/2026_12_02_000300_bind_idempotency_keys_to_oauth_connections.php:
  - Make token_id nullable.
  - Add foreignUuid oauth_client_id, nullable, constrained to oauth_clients with cascade on delete, and foreignUuid user_id, nullable, constrained to users with cascade on delete.
  - Add CHECK api_idempotency_keys_owner_check: exactly token_id, or oauth_client_id together with user_id.
  - Add a partial unique index api_idempotency_keys_connection_key_unique on (oauth_client_id, user_id, key) where oauth_client_id is not null.
  - down() deletes the connection rows, then reverses everything.
  - Expand-only, so it stays compatible with the previous release.
- New app/Domain/Api/Idempotency/IdempotencyOwner.php, a final readonly class: static personalToken(string $tokenId), static oauthConnection(string $clientId, string $userId), and columns(): array of column name to value.
- IdempotencyStore::claim(IdempotencyOwner $owner, string $key, string $requestHash). insert() writes the owner columns; insertOrIgnore stays, because ON CONFLICT DO NOTHING without a target covers both unique indexes. The lookup filters by the owner columns. Update the class docblock.
- EnsureIdempotency passes IdempotencyOwner::personalToken with the current token id; REST behaviour is unchanged.
- IdempotentToolCall claims for IdempotencyOwner::oauthConnection with the clientId and userId of McpConnection::of($actor). Without a connection the work runs without a key, as before. Remove the Sanctum import and rewrite the docblock: binding to the connection, and the rotation reason.
- IdempotencyKey docblock properties.
- Update every caller and test double of claim(); grep IdempotencyStore under app and tests, including the double without the lock in tests/Concurrency/IdempotencyConcurrencyTest.php.

2. Limits (S-7). ApiServiceProvider::bucketKey() returns McpConnection::of($request->user())?->bucketKey() first, then the Sanctum token id, then the IP. Update the docblocks of ApiServiceProvider and ThrottleMcpCalls if they say "token".

3. Audit (S-7, MCP-07). In KokpitLogActivityAction, a row of source mcp gets properties oauth_client_id from McpConnection::of(Auth::user()) instead of the Sanctum token key. Remove the Sanctum import. Update the docblocks of the class and of LabelMcpActivitySource: the connection, client and Admin, tells two AI clients of one Admin apart.

4. Revocation and approval (S-4).
- New app/Domain/Identity/Actions/RevokeMcpConnection.php with handle(User $actor, string $clientId): bool. It throws AuthorizationException unless the actor isActiveAdmin(), and returns false for a non-uuid. In a DB transaction it:
  - locks the client row;
  - collects the actor's non-revoked access-token ids of that client;
  - marks those tokens revoked, then the refresh tokens whose access_token_id is among them, then the actor's auth codes of that client;
  - when anything was revoked, logs activity with log name mcp_connection, event mcp_connection.revoked, the actor as causer, properties client_id and client_name, and no subject (no morph alias needed);
  - returns whether anything was revoked.
  The client row stays, and a reconnect shows the consent screen again, because no active token remains.
- New app/Http/Controllers/McpApproveAuthorizationController.php extends Passport's ApproveAuthorizationController. Its approve() does the parent's steps (read the auth request from the session, mark it approved, complete it through withErrorHandling and convertResponse). After completion returns without throwing, it logs mcp_connection.approved (causer the web user, properties client_id from the auth request's client identifier and client_name from OAuthClient).
- routes/ai.php: point the POST authorize route at the new controller; the name stays the same.

5. Panel (S-4). New app/Filament/Resources/McpConnectionResource.php, following app/Filament/Resources/ApiTokenResource.php:
- #[AccessRule(Audience::AdminOnly, reason)] with EnforcesResourceAccessRule, model OAuthClient, navigation group Správa next to API tokeny, label MCP připojení, canCreate false.
- Eloquent query: the clients that have a non-revoked access token whose user_id is the signed-in Admin, with withMin and withMax of those tokens' created_at as connected_at and last_refreshed_at.
- Columns: name, redirect host(s) from redirect_uris, Připojeno, Naposledy obnoveno.
- Row action Odpojit: danger, Czech confirmation that the client loses access at once and must be approved again. It calls RevokeMcpConnection with the record key and shows success and already-gone toasts.
- Czech empty state that points to the guide.
- New Pages/ListMcpConnections.php: header action McpConnectionGuideAction::make().
- lang/cs/kokpit.php: an mcp_connections block (navigation, title, subheading, columns, empty, revoke, toasts) and activity event labels mcp_connection approved and revoked, next to api_token.
- tests/Support/PartnerMatrix.php: a resources row for McpConnectionResource with admin true, partner false and a reason.

6. Housekeeping (S-3).
- New app/Domain/Identity/Jobs/PruneUnusedOAuthClients.php, modeled on PurgeExpiredIdempotencyKeys and satisfying tests/Arch/JobContractTest.php (add it there if the test lists jobs). It deletes oauth_clients created more than 24 hours ago with no access token and no auth code: abandoned or abusive dynamic registrations.
- routes/console.php: schedule the job daily and Schedule::command('passport:purge') daily, both onOneServer like the neighbouring entries. Update any test that inventories the schedule.

7. Migrate the touched tests to OAuth tokens:
- tests/Feature/Mcp/IdempotentToolCallTest.php: bind the actor to a Passport AccessToken. Either mint ApiFixtures::mcpToken and read its row, or call withAccessToken with a Laravel\Passport\AccessToken whose oauth_access_token_id, oauth_client_id and oauth_user_id are set and whose oauth_scopes is mcp:use. Assert on oauth_client_id and user_id instead of token_id.
- tests/Feature/Mcp/McpWriteChannelTest.php: properties.oauth_client_id, plus the bucket expectations.
- tests/Concurrency/McpIdempotencyConcurrencyTest.php and its worker, McpIdempotencyTakeoverConcurrencyTest.php and its worker, McpIncidentRowConcurrencyTest.php: the workers receive an mcpToken string.
- Keep the REST idempotency tests green with no change in behaviour.
  </action>
  <verify>
    <automated>ddev exec php artisan migrate && ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Mcp/McpConnectionsTest.php tests/Feature/Mcp/IdempotentToolCallTest.php tests/Feature/Mcp/McpWriteChannelTest.php tests/Feature/Mcp/McpOAuthFlowTest.php tests/Feature/Api/IdempotencyTest.php tests/Feature/Api/TransactionIdempotencyTest.php tests/Feature/Api/RateLimitTest.php tests/Feature/Api/PurgeIdempotencyKeysTest.php tests/Concurrency/McpIdempotencyConcurrencyTest.php tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php tests/Concurrency/McpIncidentRowConcurrencyTest.php tests/Concurrency/IdempotencyConcurrencyTest.php tests/Arch/JobContractTest.php tests/Arch/McpSeamTest.php</automated>
    <automated>test "$(grep -rh -v '^\s*\*\|^\s*//\|^\s*/\*' app/Mcp | grep -c 'PersonalAccessToken\|tokenCan(')" -eq 0   [HEAD=3 EXPECT==0] (2 after Task 1, 0 after Task 2)</automated>
    <automated>test "$(grep -c 'Laravel\\Sanctum' app/Domain/Audit/KokpitLogActivityAction.php)" -eq 0   [HEAD=1 EXPECT==0]</automated>
  </verify>
  <done>An idempotent MCP create replays across a refresh. Keys, buckets and mcp activity rows are bound to the connection, and the DB owner check holds. The MCP connections screen lists and disconnects the Admin's clients, with both events logged. Unused registrations are pruned and Passport rows are purged daily. All listed tests pass, REST idempotency is unchanged, and the task is committed.</done>
</task>

<task type="auto">
  <name>Task 3: The rest of the suite, the REST token form, the in-app guide and the docs speak OAuth</name>
  <precondition>The owner's uncommitted refactor that moves the MONOSPACE constant to CopyToClipboardAction, which was present before planning in app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php, app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php, app/Filament/Resources/TaskResource/Pages/ViewTask.php, app/Filament/Support/CopyToClipboardAction.php and app/Filament/Support/McpConnectionGuideAction.php, is committed: `git diff --quiet HEAD -- app/Filament/Support/CopyToClipboardAction.php app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php app/Filament/Resources/TaskResource/Pages/ViewTask.php` succeeds. Otherwise halt and ask the owner. This task edits two of those files, and staging them alone would commit code that references a constant whose definition stays uncommitted.</precondition>
  <files>app/Domain/Identity/ApiAbility.php, app/Domain/Identity/Actions/IssueApiToken.php, app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php, app/Filament/Support/McpConnectionGuideAction.php, app/Mcp/Servers/KokpitServer.php, routes/ai.php, lang/cs/kokpit.php, README.md, CONTRIBUTING.md, .planning/REQUIREMENTS.md, .planning/phases/24-knowledge-center-mcp-server/24-CONTEXT.md, tests/Support/PartnerMatrix.php, tests/Feature/Mcp/McpServerTest.php, tests/Feature/Mcp/GetArticleToolTest.php, tests/Feature/Mcp/KnowledgeReadToolsTest.php, tests/Feature/Mcp/CrmReadToolsTest.php, tests/Feature/Mcp/CreateArticleToolTest.php, tests/Feature/Mcp/UpdateArticleToolTest.php, tests/Feature/Mcp/KnowledgeTagToolsTest.php, tests/Feature/Mcp/IncidentToolsTest.php, tests/Feature/Mcp/PageRetrospectiveToolsTest.php, tests/Feature/Mcp/TaskWriteToolsTest.php, tests/Audit/McpAccessTest.php, tests/Audit/McpCanaryAuditTest.php, tests/Feature/Api/McpConnectionGuideTest.php, tests/Feature/Api/IssueApiTokenTest.php, tests/Feature/Api/ApiTokenScreenTest.php</files>
  <read_first>app/Filament/Support/McpConnectionGuideAction.php, lang/cs/kokpit.php (api_tokens block, mcp_guide), tests/Feature/Api/McpConnectionGuideTest.php, app/Domain/Identity/ApiAbility.php, app/Domain/Identity/Actions/IssueApiToken.php, app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php, tests/Audit/McpAccessTest.php, tests/Feature/Mcp/McpServerTest.php, tests/Support/PartnerMatrix.php (mcpEndpoint, mcpEndpointProblems, mcp tool rows), app/Mcp/Servers/KokpitServer.php (instructions), README.md, CONTRIBUTING.md (REST API bullet near line 102, Zerops env list near line 289), .planning/REQUIREMENTS.md (MCP-01, MCP-07, MCP-08)</read_first>
  <action>
1. REST token form (S-6). The four MCP abilities are no longer offered or accepted for REST tokens; the OAuth connection grants them through mcp:use.
- Add ApiAbility::rest(), returning the five REST cases in declaration order. Rewrite the enum docblock: the last four cases are the MCP tool areas, granted together to an approved OAuth connection and never issued on a token. mcp() is unchanged.
- ListApiTokens: the create form's CheckboxList options come from rest() as value-to-label pairs.
- IssueApiToken refuses any ability outside rest() with a new Czech error kokpit.api_tokens.errors.ability_not_rest, raised as a ValidationException on the abilities field.
- Existing tokens keep rendering the labels of legacy MCP abilities.
- Change the subheading of the token page to say the tokens are for the REST API and that AI clients connect over MCP with OAuth (MCP připojení).
- Update tests/Feature/Api/IssueApiTokenTest.php and ApiTokenScreenTest.php: the form offers exactly the five abilities, the action refuses an MCP ability, and a token row with a legacy MCP ability still renders its label.

2. Guide. Rewrite McpConnectionGuideAction and lang/cs/kokpit.php api_tokens.mcp_guide; the button stays on the API token page and is also on ListMcpConnections (Task 2).
- Delete the token placeholder and variable constants. The CLI snippet is `claude mcp add --transport http kokpit` followed by url('mcp'). The .mcp.json snippet has type http and url only, with no headers key.
- Sections: server (unchanged), access, CLI, JSON, limits.
- The access section has five texts plus the four ability entries (label and description as today):
  - oauth: the client opens the browser, the Admin signs in to Kokpit with the verification code and approves; nothing is copied anywhere.
  - who: only an active Admin can approve, and an approved connection may use all MCP tools, followed by the four ability entries (L-3).
  - lifetime: rendered from config kokpit.mcp.oauth with minutes and days. The access token renews itself, and after the given days without use the client asks for approval again.
  - revoke: connected clients are listed and disconnected under Správa, MCP připojení; deactivating the Admin ends access at once; API tokens do not work for MCP and are for the REST API only.
  - tools: unchanged.
- CLI help: after the command, type /mcp in Claude Code, pick the server and choose sign-in; --scope and claude mcp list as before.
- JSON help: the file holds no secret; in Claude on the web or the desktop app add a custom connector with the same address; another client must support OAuth with dynamic client registration.
- Limits body: limits apply per connection and do not add up with API tokens.
- Error texts. 401: the client is not signed in, access expired or was disconnected, or does not belong to an active Admin; the client offers a new sign-in. 403: the access token lacks the scope mcp:use. 429 and the tool errors are unchanged.
- Remove the access.bearer key and any header wording from the guide strings; the one-time token usage line of the REST token stays.
- Rewrite tests/Feature/Api/McpConnectionGuideTest.php to match:
  - CLI and JSON snippets without a header or a placeholder;
  - no header wording anywhere in the rendered modal;
  - lifetimes and limits taken from config;
  - the four abilities in order and equal to ApiAbility::mcp();
  - the connections screen named;
  - the guide also opens on the MCP connections page;
  - a Partner is refused.

3. Server and route texts. In KokpitServer's instructions (English), replace the sentence about the token ability with: every tool is available to an approved OAuth connection. Finish the comments of routes/ai.php (scope gate, connection binding).

4. Migrate the remaining MCP tests from Sanctum tokens to ApiFixtures::mcpToken: McpServerTest, GetArticleToolTest, KnowledgeReadToolsTest, CrmReadToolsTest, CreateArticleToolTest, UpdateArticleToolTest, KnowledgeTagToolsTest, IncidentToolsTest, PageRetrospectiveToolsTest, TaskWriteToolsTest, tests/Audit/McpAccessTest.php and tests/Audit/McpCanaryAuditTest.php. Grep tests for ApiFixtures::token next to an MCP ability or McpHttp to find any others. Then:
- Per-ability cases: every case that gave a token a subset of the MCP abilities becomes "an approved connection lists and calls every tool".
- The "missing ability" proofs (MCP-08) become two proofs. A token without mcp:use answers 403 at the endpoint. KokpitTool hides and refuses every tool for a user whose current token is a Passport AccessToken without the scope, and for a TransientToken: call shouldRegister() and handle() directly.
- McpAccessTest token states, each 401 on GET, POST and DELETE, with and without an Accept header: guest; malformed bearer; a Sanctum token of an active Admin with all nine abilities; a revoked OAuth token (revoked through RevokeMcpConnection); an expired OAuth token (mcpToken with a past expiry); deactivated Admin; role-less user; Partner without a client; Partner with a client.
- The route walk expects AddWwwAuthenticateHeader, auth:mcp, the scope gate, the label and the limit.
- tests/Support/PartnerMatrix.php: the mcpEndpoint row replaces its abilities key with `scope` (mcp:use), and mcpEndpointProblems and its planted-row tests follow.
- Keep the tool rows (ability = tool area) and the check that the 22 tools split over the four areas.
- CrmReadToolsTest keeps a Sanctum token only for its /api/v1 comparison.

5. Docs (S-5). Use fictional values (kokpit.example.com, example.com) and no real host or key.
- README.md, new section "AI clients (MCP)": the endpoint /mcp and OAuth 2.1 through Passport; connecting Claude Code (the command with kokpit.example.com, then /mcp, sign in, approve); Claude on the web or desktop through a custom connector; MCP_REDIRECT_DOMAINS and MCP_CUSTOM_SCHEMES; lifetimes; the MCP připojení screen; and that REST API tokens no longer open /mcp. Also local development: `ddev exec php artisan passport:keys` once; tests create the keys themselves.
- CONTRIBUTING.md:
  - an MCP bullet next to the REST API bullet: routes/ai.php, guard mcp, provider of active Admins, scope gate, connection binding, consent gate;
  - in the Zerops env list, PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY as secrets required by the guard, and optional MCP_REDIRECT_DOMAINS and MCP_CUSTOM_SCHEMES (a wildcard is refused);
  - a deploy note: set the keys before deploying this release, because the guard refuses to boot without them;
  - key generation outside the repository with openssl: a 4096-bit RSA private key and the public key derived from it, pasted as Zerops secrets; a single-line value may carry literal backslash-n sequences;
  - never commit a key; storage/*.key is ignored.
- .planning/REQUIREMENTS.md:
  - MCP-01 says /mcp answers only an OAuth 2.1 access token (Passport, scope mcp:use) of an active Admin who approved the client; guest, malformed, revoked, expired, Sanctum, deactivated-Admin and Partner tokens get 401; an approved connection gets all four tool areas; registration is limited to loopback and configured redirect domains; limits apply per connection.
  - MCP-07 says "the OAuth client id of the connection" instead of the token id.
  - MCP-08 says missing-scope instead of missing-ability.
- .planning/phases/24-knowledge-center-mcp-server/24-CONTEXT.md: under D-02, an amendment line dated 2026-12-02 (quick 261202-ueo) saying OAuth through Passport replaces the Sanctum bearer for /mcp by owner decision.

6. Final gate on the main working tree: run the full suite as CI does, the Audit suite, static analysis, pint, the license check and the sensitive-data check. Then the route-cache smoke check from the verify block. Commit per CLAUDE.md after reviewing `git diff --staged`.
  </action>
  <verify>
    <automated>ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency && ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Audit && ddev exec composer stan && ddev exec vendor/bin/pint --test && ddev exec composer check-licenses && scripts/check-sensitive.sh</automated>
    <automated>ddev exec php artisan route:cache && ddev exec php artisan tinker --execute="echo json_encode(Laravel\Passport\Passport::hasScope('mcp:use'));" ; ddev exec php artisan route:clear   (must print true while routes are cached)</automated>
    <automated>test "$(grep -v '^\s*\*\|^\s*//\|^\s*/\*' app/Filament/Support/McpConnectionGuideAction.php | grep -c 'Bearer')" -eq 0   [HEAD=2 EXPECT==0]</automated>
    <automated>test "$(grep -c 'Bearer' lang/cs/kokpit.php)" -eq 1   [HEAD=2 EXPECT==1] (only the one-time REST token usage line remains)</automated>
    <human-check>End of phase: in DDEV, run the guide's CLI command against the DDEV URL plus /mcp in a scratch project, type /mcp in Claude Code, sign in with the Admin and approve. Claude Code then lists the kokpit tools, and the client appears under Správa, MCP připojení. After Odpojit, the next tool call asks for a new sign-in.</human-check>
  </verify>
  <done>No MCP test mints a Sanctum token except to prove that it is refused or for an /api/v1 comparison. The REST form offers and accepts only the five REST abilities. The guide and its test describe the OAuth sign-in. README, CONTRIBUTING, REQUIREMENTS and 24-CONTEXT match the code. The full suite, the Audit suite, phpstan, pint, the license check, check-sensitive and the route-cache smoke check pass, and the task is committed.</done>
</task>

</tasks>

<threat_model>
## Trust Boundaries

| Boundary | Description |
|----------|-------------|
| MCP client to /mcp | Untrusted bearer JWT on every request; the user it names must be re-checked each time |
| Internet to /oauth/register, /oauth/token, /.well-known/* | Anonymous, unauthenticated endpoints; registration writes a row |
| Browser session to /oauth/authorize | Panel web session approves a client; the client name and redirect come from an anonymous registration |
| Operator environment to Passport keys | Private signing key shared by all containers |
| Activity log and panel list | Client-chosen names are stored and displayed |

## STRIDE Threat Register

| Threat ID | Category | Component | Severity | Disposition | Mitigation Plan |
|-----------|----------|-----------|----------|-------------|-----------------|
| T-261202-ueo-01 | Spoofing | mcp guard (ActiveAdminUserProvider) | critical | mitigate | The provider returns only an active Admin, so a Partner, role-less or deactivated user's token gets 401 on every request (Task 1 step 4; flow test (g); McpAccessTest states) |
| T-261202-ueo-02 | Elevation of Privilege | /oauth/authorize (EnsureActiveAdminApprovesMcp) | high | mitigate | auth:web plus the consent gate: 403 for a non-active-Admin session, a redirect to the panel when 2FA is required but not set up (Task 1 step 5; flow test (f)) |
| T-261202-ueo-03 | Spoofing | consent screen, client name from registration | high | mitigate | The screen shows the redirect host and full URI, no client logo or external assets, and a warning to approve only a self-started connection; redirects are restricted (T-04) |
| T-261202-ueo-04 | Tampering | redirect_uri / dynamic registration | high | mitigate | mcp.redirect_domains limited to loopback plus configured https domains, custom schemes opt-in, wildcard refused by ProductionConfigGuard; league matches redirect_uri exactly against the registered list; PKCE S256 required for public clients |
| T-261202-ueo-05 | Denial of Service | /oauth/register | medium | mitigate | Throttle per IP (5 per minute, 50 per day) and daily PruneUnusedOAuthClients of registrations with no code or token after 24 hours |
| T-261202-ueo-06 | Spoofing | /oauth/token | medium | mitigate | Throttle per IP (30 per minute); the authorization code needs the PKCE verifier; codes live 10 minutes and are single use |
| T-261202-ueo-07 | Information Disclosure | Passport private key | high | mitigate | Keys only from env secrets in production (guard refuses boot without them), git-ignored storage files locally and in tests, gitleaks and check-sensitive before commit, deployment step documented |
| T-261202-ueo-08 | Elevation of Privilege | legacy Sanctum tokens at /mcp | high | mitigate | The /mcp group uses only the mcp guard; flow test (g) proves an Admin's Sanctum token gets 401 there and still works on /api/v1 |
| T-261202-ueo-09 | Elevation of Privilege | Passport cookie path (TransientToken can every scope) | medium | mitigate | No CreateFreshApiToken and no token/refresh route, so the cookie is never issued; McpConnection::of accepts only a Laravel\Passport\AccessToken, so a TransientToken grants no tool (Task 3 KokpitTool proof) |
| T-261202-ueo-10 | Tampering | approve and deny forms | medium | mitigate | web group CSRF plus Passport's session auth_token check on approve and deny |
| T-261202-ueo-11 | Information Disclosure | stolen access or refresh token | medium | mitigate | 60-minute access tokens, 30-day refresh tokens with rotation (the old access token is revoked on refresh), revocation in MCP připojení, deactivation cuts access on the next request |
| T-261202-ueo-12 | Repudiation | approvals and revocations | medium | mitigate | Activity rows mcp_connection.approved and mcp_connection.revoked with the Admin as causer; mcp tool writes carry oauth_client_id (MCP-07) |
| T-261202-ueo-13 | Elevation of Privilege | spatie role guard under auth:mcp | medium | mitigate | User pins guard_name to web, so role and permission lookups never switch to the mcp guard |
| T-261202-ueo-14 | Denial of Service | scope registration under route cache | medium | mitigate | tokensCan and setDefaultScope run in the provider; the route-cache smoke check in Task 3 proves mcp:use is known with cached routes |
| T-261202-ueo-15 | Spoofing | token audience (RFC 8707 resource ignored by league) | low | accept | Passport issues tokens only for this instance's single protected resource; no other resource server trusts these keys |
| T-261202-ueo-16 | Tampering | idempotency replay across Admins | low | mitigate | Keys bind to (oauth_client_id, user_id) with a DB check and a partial unique index |
| T-261202-ueo-SC | Tampering | composer install of laravel/passport and its dependency tree | high | mitigate | Owner-named first-party package verified on packagist (see context), lock reviewed, composer check-licenses gate, no other new package |
</threat_model>

<verification>
- Task 1, Task 2 and Task 3 automated commands all pass in DDEV on the main working tree, after `ddev exec php artisan migrate`.
- The full suite runs as CI does: `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency`, plus the Audit suite, `ddev exec composer stan`, `ddev exec vendor/bin/pint --test`, `ddev exec composer check-licenses` and `scripts/check-sensitive.sh`.
- Route audit: every new route either carries auth:web or has one RouteRules entry with a reason.
- Schema conventions R1 to R7 pass, with the four documented token-identifier exemptions.
- `git status` shows no storage/oauth-*.key file and no .env change staged.
</verification>

<success_criteria>
- Claude Code connects to /mcp from the URL alone through discovery, dynamic registration, Filament login and consent, PKCE and token exchange; the human check at the end of the phase confirms it.
- /mcp refuses every Sanctum token and every non-active-Admin OAuth token with 401, and a token without mcp:use with 403; /api/v1 behaves exactly as before.
- The Admin lists and disconnects MCP clients in the panel; approvals and revocations are audited.
- Idempotency, rate limits and activity source labelling work across the hourly token rotation.
- No secret, key, real host or personal data enters git; production refuses to boot without the Passport keys or with a wildcard redirect domain.
- The in-app guide, README, CONTRIBUTING, REQUIREMENTS and 24-CONTEXT describe the OAuth sign-in.
</success_criteria>

<output>
Create `.planning/quick/261202-ueo-switch-mcp-authentication-from-bearer-to/261202-ueo-SUMMARY.md` when done. Record the Passport and league/oauth2-server versions locked, the exemptions added, the decisions L-1 to L-3 and S-1 to S-8 as implemented, and any deviation.
</output>
