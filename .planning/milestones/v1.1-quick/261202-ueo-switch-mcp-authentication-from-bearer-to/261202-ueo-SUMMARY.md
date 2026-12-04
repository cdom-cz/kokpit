---
phase: quick-261202-ueo
plan: 01
subsystem: mcp-authentication
tags: [oauth, passport, mcp, security]
requires: [laravel/mcp 1.3, Sanctum (REST only), Filament panel login and 2FA]
provides: [OAuth 2.1 sign-in for /mcp, MCP connections screen, connection-bound idempotency, limits and audit]
affects: [routes/ai.php, config/auth.php, api_idempotency_keys, production environment]
tech-stack:
  added: [laravel/passport 13.12.0, league/oauth2-server 9.5.0, lcobucci/jwt 5.7.0]
  patterns: [guard with an active-Admin-only user provider, state bound to the OAuth connection, not the token]
key-files:
  created:
    - app/Providers/McpOAuthServiceProvider.php
    - app/Domain/Identity/Auth/ActiveAdminUserProvider.php
    - app/Domain/Identity/OAuth/McpConnection.php
    - app/Domain/Identity/Actions/RevokeMcpConnection.php
    - app/Domain/Identity/Jobs/PruneUnusedOAuthClients.php
    - app/Domain/Api/Idempotency/IdempotencyOwner.php
    - app/Http/Controllers/McpAuthorizationController.php
    - app/Http/Controllers/McpApproveAuthorizationController.php
    - app/Filament/Resources/McpConnectionResource.php
    - database/migrations/2026_12_02_000200_create_oauth_tables.php
    - database/migrations/2026_12_02_000300_bind_idempotency_keys_to_oauth_connections.php
    - resources/views/oauth/authorize.blade.php
  modified:
    - routes/ai.php
    - app/Mcp/Support/IdempotentToolCall.php
    - app/Filament/Support/McpConnectionGuideAction.php
decisions:
  - "L-1 to L-3 and S-1 to S-8 implemented as planned"
  - "The consent screen is shown on every authorization; Passport's silent approval is off"
  - "oauth_clients.approved_at records the last approval; it protects approved clients from pruning and fills the Připojeno column"
metrics:
  completed: 2026-12-02
status: complete
actuals:
  tokens: 80178   # chars/4 of the diff without composer.lock
  tasks: 3
  commits: 4
commits: 4        # measured before this summary commit
plan_head_before: e86dfb7575c585619f8b542b58994a9910a726cf
plan_head_after: 3b00fe67d32b18d11718df158efdd42bcd427ed4
---

# Quick task 261202-ueo: MCP authentication switched to OAuth - Summary

`/mcp` now answers only a Passport access token with the scope `mcp:use` of an active Admin who approved the client in
the browser; the REST API stays on Sanctum.

## Commits

| Commit | Content |
|--------|---------|
| f17c4c29 | Task 1: Passport, tables, guard, consent, routes, production guard, end-to-end test |
| d659a473 | Task 2 RED: failing connection tests (11 of 11 failed) |
| 727dea82 | Task 2 GREEN: connection binding, revocation, panel screen, pruning |
| 3b00fe67 | Task 3: REST token form, guide, test migration, docs |

## Versions and exemptions

Locked: laravel/passport 13.12.0, league/oauth2-server 9.5.0 (declares PHP 8.5), lcobucci/jwt 5.7.0. The lock diff only
adds packages. The license check passes (240 packages).

Schema exemptions added: `oauth_access_tokens.id`, `oauth_auth_codes.id`, `oauth_refresh_tokens.id`,
`oauth_refresh_tokens.access_token_id`.

## Decisions as implemented

- L-1 Passport with `Mcp::oauthRoutes()`; L-2 OAuth only on `/mcp`; L-3 one scope, all four tool areas.
- S-1 active Admin at consent and on every request, 2FA honoured; S-2 uuid v7 tables; S-3 restricted and throttled
  registration; S-4 60 minutes / 30 days with rotation, list and disconnect; S-5 keys from env or ignored files;
  S-6 MCP abilities removed from REST tokens; S-7 idempotency, buckets and audit bound to the connection; S-8 no
  Passport `HasApiTokens` on `User`.

## Deviations from the plan

1. [Rule 1] Added `oauth_clients.approved_at`. As planned, the prune job would delete an approved client once
   `passport:purge` had removed its dead tokens, and `Připojeno` (earliest live token) would always equal the last
   renewal. The column is in the new, not yet applied migration 000200.
2. [Rule 2] Passport silently issues a code when the Admin already holds a live token of the client. All clients are
   public and self-registered, so `McpAuthorizationController` switches that off. The owner may revert it.
3. [Rule 3] Tests outside the plan's file list needed changes: `PanelAccessTest` and `TwoFactorEnforcementTest`
   (a production boot now needs the two key variables), `ScheduleOnOneServerTest`, `IdempotencyTest`.
4. The tool refusal text and the guide's `access.tools` sentence were reworded: both spoke of token abilities (the plan
   called the guide sentence unchanged).
5. `McpCanaryAuditTest`: the former missing-ability call became a malformed task reference.

## Verification run in the worktree

Against a private database `kokpit_ueo_test` (dropped afterwards), with the worktree's own vendor directory. No
migration touched the development database.

- Unit, Arch, Feature, Isolation, Concurrency without the `s3` group: 3 failures. One was a real test bug
  (`McpConnectionGuideTest`), fixed and rerun green. Two come from the worktree setup and must be rerun after the
  merge: `PanelBootTest` expects the database name `kokpit_test`; `ApiDocumentationHygieneTest` needs a git directory
  the container cannot see from a worktree.
- Audit suite: no failure. phpstan, pint, license check, check-sensitive: pass. Route-cache smoke check: `mcp:use`
  known with cached routes.
- Pest reported passing tests as warnings because the worktree has no `.env`.
- Not run: the `s3` group (it would write to the shared development bucket), `artisan migrate`, the human check.

## Open after the merge

1. In the primary checkout: `ddev composer install`, then `ddev exec php artisan passport:keys`, `ddev exec php artisan
   migrate`, and restart DDEV so the queue worker and scheduler load the new package.
2. Run the full suite as CI does, then static analysis.
3. Human check: connect Claude Code to the DDEV `/mcp`, approve, then disconnect under Správa, MCP připojení.
4. Before the production deploy: set `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY` (the guard refuses to boot).

## Residual risk

A token refresh already in flight while the Admin clicks Odpojit can still issue a new token pair. The client then
stays in the list and can be disconnected again.

`composer audit` reports advisories in Filament and Symfony packages that were already locked; none is in the packages
added here.

## Known stubs

None.

## Self-Check: PASSED

The four commits are ancestors of HEAD and the created files are tracked.
