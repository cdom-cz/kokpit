---
phase: 261203-r7s-enforce-pkce-s256-on-mcp-oauth-authorize
plan: 261203-r7s
subsystem: auth
tags: [mcp, oauth, pkce, passport, security]
status: complete

requires:
  - phase: 261202-ueo
    provides: OAuth sign-in of MCP clients through Laravel Passport
provides:
  - PKCE S256 enforced on GET and POST /oauth/authorize for every client type
  - closes threat T-261202-ueo-04
affects: [mcp, oauth]

tech-stack:
  added: []
  patterns:
    - controller Concerns trait for a rule shared by two Passport controller overrides

key-files:
  created:
    - app/Http/Controllers/Concerns/RequiresS256CodeChallenge.php
    - tests/Feature/Mcp/McpOAuthPkceTest.php
  modified:
    - app/Http/Controllers/McpAuthorizationController.php
    - app/Http/Controllers/McpApproveAuthorizationController.php
    - routes/ai.php

key-decisions:
  - "Kokpit enforces PKCE S256 in its own Passport controller overrides, because neither league nor Passport can switch the plain method off"
  - "The GET check runs before parent::authorize(), so a refused request writes nothing to the session"
  - "Approve re-checks the pending session request, so a plain request stored before the deploy cannot be approved"

requirements-completed: [MCP-01]

estimate:
  tokens: 55000
  tasks: 2
actuals:
  tokens: 4446
  tasks: 2
  commits: 2
commits: 2
plan_head_before: 952786e988c30f22f76f6dd345b15a237be9d81b
plan_head_after: b5428d4b7d80eb38798e9a0b6946639063f859ba

duration: 5min
completed: 2026-12-03
---

# Quick Task 261203-r7s: Enforce PKCE S256 on MCP OAuth Summary

**GET and POST /oauth/authorize now refuse anything but PKCE S256 with 400 invalid_request, for public and confidential clients. The DB-backed tests have not run yet.**

## Task Commits

1. **Task 1: S256-only refusal on GET /oauth/authorize** - `fb42d3af` (fix)
2. **Task 2: refuse approval of a pending request not bound to S256** - `b5428d4b` (fix)

## Accomplishments

- New trait `RequiresS256CodeChallenge` with one refusal and the fixed hint `Only PKCE with code_challenge_method S256 is accepted.`
- `McpAuthorizationController::authorize()` refuses before Passport validates and writes the session.
- `McpApproveAuthorizationController::approve()` refuses after reading the session request and before approval.
- `routes/ai.php` changed in comments only.
- New `McpOAuthPkceTest.php`: refusal dataset, confidential client, S256 control, approve and deny without a validated GET, seeded plain and PKCE-less requests, seeded S256 control.

## Bypass Analysis

- POST approve and DELETE deny reach `completeAuthorizationRequest()` only through `getAuthRequestFromSession()`.
- That method needs a filled `auth_token` identical to the session `authToken`, which it pulls; otherwise it answers 403.
- The pulled `authRequest` is unserialized against a four-class allow-list.
- The only writer of both session keys is `AuthorizationController::authorize()`, which now runs only after the S256 check and writes only after league's validation.
- Both routes also carry web (CSRF), `auth:web`, AuthenticateSession and `EnsureActiveAdminApprovesMcp`.
- So no request reaches the grant without a validated GET. The one gap was a session written before this deploy that still holds a validated plain request; the approve check closes it.
- Deny is unchanged: it completes with approval false, which league answers with `access_denied` and no code.

This closes **T-261202-ueo-04** (listed as mitigated in 261202-ueo, but not in effect for the method).

The Passport and league facts above were re-read in the main checkout's `vendor/` (read-only), except the deny controller, which rests on the plan's interface notes.

## Verification

Run in the worktree:

- grep and awk gates of both tasks: passed
- `php -l` on all changed PHP files: passed
- `scripts/check-sensitive.sh` and the lefthook hooks (sensitive-content, gitleaks): clean
- Pint `--test` (binary from the main checkout) on the changed files: passed
- The routes comment-only guard was checked by reading `git diff -U0 HEAD -- routes/ai.php`, because the worktree isolation refused the compound command that contained `git`

**Not run (post-merge, on the HEAD branch, in DDEV):**

- `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Mcp/McpOAuthPkceTest.php tests/Feature/Mcp/McpOAuthFlowTest.php tests/Feature/Mcp/McpConnectionsTest.php`
- `ddev exec vendor/bin/phpstan analyse --no-progress --memory-limit=1G app/Http/Controllers routes/ai.php`
- `ddev exec vendor/bin/pint --test app/Http/Controllers routes/ai.php tests/Feature/Mcp/McpOAuthPkceTest.php`
- Final verdict: the full suite (one process, no `--parallel`), `ddev exec composer stan`, `ddev exec composer lint`

The new tests have never been executed. The tracer gate after Task 1 rested on the worktree gates only.

No migration in this task.

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 1 - Bug] Activity assertions could pass vacuously**
- **Found during:** Task 2
- **Issue:** `Activity` denies reads to some contexts (`DeniesPartners`), so a bare "count is 0" could pass for the wrong reason.
- **Fix:** Count approvals in system context (`mcpOAuthPkceApprovals()`). Test F also asserts one activity row and one auth code, as a positive control for both counts.
- **Files modified:** tests/Feature/Mcp/McpOAuthPkceTest.php
- **Commit:** b5428d4b

## Known Stubs

None.

## Self-Check: PASSED

- Both created files exist in the worktree.
- Commits `fb42d3af` and `b5428d4b` are on `worktree-agent-a7b5b169a3dafe6fb`.
- Passing self-check covers existence only, not test results (see Verification).
