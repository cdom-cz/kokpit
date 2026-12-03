---
phase: 24-knowledge-center-mcp-server
plan: 01
subsystem: api
tags: [mcp, laravel-mcp, sanctum, knowledge, get_article]

requires:
  - phase: 23-knowledge-center-ai-export
    provides: App\Domain\Knowledge\Export\ArticleMarkdownExport (canonical export)
provides:
  - laravel/mcp ^1.3 (MIT) locked, the only lock change
  - POST/GET/DELETE /mcp behind auth:sanctum, the any-of gate of four MCP abilities and throttle:api-read
  - ApiAbility knowledge:read, knowledge:write, crm:read, crm:write with Czech labels and descriptions on the token screen
  - KokpitServer (tools only), KokpitTool (one ability per tool), ToolErrors, ArticleReader (PD-24-15 visibility base)
  - get_article tool over the canonical export with article_id, kind, version, redaction_no
  - Tests\Support\McpHttp helper for every later MCP HTTP test
affects: [24-02, 24-03, 24-04, 24-05, 24-06, 24-07, 24-08, 24-09, 24-10]

actuals:
  tokens: 22000
  tasks: 3
  commits: 2
plan_head_before: 8529ea9b929a4265fbcc82d0f9e18c071941e9bb
plan_head_after: cc59404d6ffe90fdc6fd7787de89c546ad195179

tech-stack:
  added: [laravel/mcp v1.3.0]
  patterns:
    - "One /mcp endpoint, the tool is the authorisation unit (shouldRegister + re-check in final handle())"
    - "Every exception mapped to a Czech answer by ToolErrors, never the exception message"
    - "ArticleReader::base() is the single visibility base of MCP knowledge access"

key-files:
  created:
    - routes/ai.php
    - app/Mcp/Servers/KokpitServer.php
    - app/Mcp/Support/KokpitTool.php
    - app/Mcp/Support/ToolErrors.php
    - app/Mcp/Support/ArticleReader.php
    - app/Mcp/Tools/Knowledge/GetArticleTool.php
    - lang/cs/mcp.php
    - tests/Support/McpHttp.php
    - tests/Feature/Mcp/GetArticleToolTest.php
  modified:
    - composer.json
    - composer.lock
    - app/Domain/Identity/ApiAbility.php
    - bootstrap/app.php
    - lang/cs/kokpit.php
    - tests/Feature/Api/ApiTokenScreenTest.php

key-decisions:
  - "laravel/mcp v1.3.0 approved by the owner on the enumerated delta (1 install, 0 updates, 0 removals, MIT) before any Composer command ran in the repository"
  - "KokpitTool::handle() and run() return Response|ResponseFactory, because the structured-content answer is a ResponseFactory in v1.3.0"
  - "completion/complete removed from the server method map next to resources/* and prompts/*, since it only serves those two"

requirements-completed: [MCP-01, MCP-02]

coverage:
  - id: D1
    description: "laravel/mcp ^1.3 added as the only lock change, MIT, owner-approved"
    requirement: MCP-01
    verification:
      - kind: other
        ref: "lock gate (php -r diff of composer.lock against the phase base) printed [[\"laravel/mcp:MIT\"],[],[]]"
        status: pass
      - kind: unit
        ref: "tests/Feature/Mcp/GetArticleToolTest.php#locks laravel/mcp under the MIT license"
        status: unknown
    human_judgment: false
  - id: D2
    description: "/mcp endpoint: guest, Partner and wrong-ability handling; tools only; per-tool ability"
    requirement: MCP-01
    verification: []
    human_judgment: true
    rationale: "Pest tests are written but run only after the merge into the HEAD branch in DDEV (worktree rule); no worktree run was possible"
  - id: D3
    description: "get_article returns the canonical export byte for byte with version metadata and hides sensitive, archived, unknown and malformed ids behind one Czech text"
    requirement: MCP-02
    verification: []
    human_judgment: true
    rationale: "Pest tests are written but run only after the merge into the HEAD branch in DDEV (worktree rule); no worktree run was possible"
  - id: D4
    description: "Admin issues the four MCP abilities on the API token screen with Czech labels and descriptions"
    requirement: MCP-01
    verification: []
    human_judgment: true
    rationale: "ApiTokenScreenTest is rewritten to nine abilities but runs only after the merge in DDEV"

duration: 40min
completed: 2026-12-02
status: complete
---

# Phase 24 Plan 01: MCP endpoint and get_article tracer Summary

**One authenticated `/mcp` endpoint on laravel/mcp 1.3.0 where an Admin's knowledge:read token reads an article as the byte-exact Phase 23 export with its version numbers, plus the four MCP abilities on the token screen.**

## Performance

- **Duration:** about 40 min (Task 2 and 3 only; Task 1 was a checkpoint in a previous run)
- **Started:** 2026-12-02T08:25:00Z (approximate, continuation agent)
- **Completed:** 2026-12-02T09:05:00Z
- **Tasks:** 3 of 3 (Task 1 approved checkpoint, Task 2 tracer, Task 3 token screen)
- **Files modified:** 15

## Accomplishments

- `composer require laravel/mcp:^1.3 --no-install --no-scripts --no-plugins` with the host Composer. The lock gate printed exactly `[["laravel/mcp:MIT"],[],[]]` (1 install, 0 updates, 0 removals), `composer.json` carries `"laravel/mcp": "^1.3"`. `vendor/` was not touched.
- `routes/ai.php`: `Mcp::web('/mcp', KokpitServer::class)` inside one group with `auth:sanctum`, the any-of `ability:` gate over the four MCP abilities and `throttle:api-read`; GET and DELETE inherit it. `/mcp` joined the JSON-rendering rule, so a guest gets a JSON 401 without an Accept header too. The OAuth discovery routes are never registered.
- `KokpitServer` advertises tools only (capabilities reduced to `tools`, `resources/*`, `prompts/*` and `completion/complete` removed from the method map), English instructions, pagination 50.
- `KokpitTool` base: one `requiredAbility()` per tool, hidden from `tools/list` and call resolution by `shouldRegister()`, ability re-checked in the final `handle()`, every exception mapped through `ToolErrors` (not found for model-not-found and authorisation, Czech field errors, write failure, general failure with `report()`); the exception message never reaches the client.
- `ArticleReader::base()` is the visibility base of PD-24-15: not sensitive, not archived, an incident sub-page only under a live non-sensitive hub (hub column qualified through the aliased self-relation builder).
- `get_article`: reader check before and after `ArticleMarkdownExport::handle()`, text returned unchanged, structured `article_id`, `kind`, `version`, `redaction_no`.
- Token screen: four enum cases, Czech labels and descriptions per R-24-01-3; the five-ability test became a nine-ability test, plus a create-through-the-screen-then-`tools/list` test and a list-column label test.
- `Tests\Support\McpHttp` helper (call, list, raw, legacyInitialize and the readers) for all later plans.

## Task Commits

1. **Task 1: Package legitimacy of laravel/mcp (T-24-SC)** - no commit. The enumeration (1 install, 0 updates, 0 removals; laravel/mcp v1.3.0, MIT, https://github.com/laravel/mcp, ref f63967363cd6a41b50036cb9250beab21ee8b1c4; its requirements laravel/framework v13.43.0, symfony/mime v8.1.10, symfony/process v8.1.10, symfony/yaml v8.1.11 already locked) was made by a dry-run in a scratch copy. The Packagist, GitHub and docs checks were not done by an agent; the owner answered "approved" in chat on that evidence, before any Composer command ran in the repository.
2. **Task 2: Tracer - /mcp with get_article** - `158c3039` (feat)
3. **Task 3: MCP abilities on the API token screen** - `cc59404d` (feat)

**Plan metadata:** SUMMARY commit follows this file (docs).

## Files Created/Modified

- `routes/ai.php` - the one MCP route group
- `app/Mcp/Servers/KokpitServer.php` - tools-only server
- `app/Mcp/Support/KokpitTool.php` - tool base (ability gate, error mapping, result helper)
- `app/Mcp/Support/ToolErrors.php` - exception to Czech answer mapper
- `app/Mcp/Support/ArticleReader.php` - the visibility base of every MCP knowledge read
- `app/Mcp/Tools/Knowledge/GetArticleTool.php` - get_article
- `lang/cs/mcp.php` - Czech tool errors
- `tests/Support/McpHttp.php`, `tests/Feature/Mcp/GetArticleToolTest.php` - HTTP helper and the tracer tests
- `app/Domain/Identity/ApiAbility.php`, `lang/cs/kokpit.php`, `tests/Feature/Api/ApiTokenScreenTest.php` - the four abilities
- `bootstrap/app.php` - JSON rendering for `/mcp`
- `composer.json`, `composer.lock` - laravel/mcp

## Decisions Made

- Followed the plan. The package API was read from the v1.3.0 release tarball in the session scratchpad (R-24-01-2); nothing from it was run.
- `Response|ResponseFactory` is the return type of `handle()`/`run()` (the plan said `Response`), because `Response::make(...)->withStructuredContent(...)` is a `ResponseFactory` in this package version.
- `completion/complete` is removed together with the resources and prompts methods; it only completes arguments of those two.

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 3 - Blocking] Return type of the tool base and the lock-gate base commit**
- **Found during:** Task 2
- **Issue:** R-24-01-6 types `handle()`/`run()`/`result()` as `Response`, but the structured-content answer in laravel/mcp 1.3.0 is a `ResponseFactory`, so the signature as written could not return it. The automated lock gate of the plan reads the base lock from commit `ec2cc1d3`, which is not the base of this worktree.
- **Fix:** Return type `Response|ResponseFactory` (the package's own tool stub allows it). The lock gate was run against the worktree base `8529ea9b` instead; same content, since the phase base did not touch `composer.lock`.
- **Files modified:** app/Mcp/Support/KokpitTool.php, app/Mcp/Tools/Knowledge/GetArticleTool.php
- **Verification:** `php -l` clean; lock gate printed `[["laravel/mcp:MIT"],[],[]]`.
- **Committed in:** 158c3039

**2. [Rule 2 - Missing critical] Extra tests in the tracer file**
- **Found during:** Task 2
- **Issue:** The behavior list did not pin the refusal text for sensitive, archived, unknown and malformed ids, the sensitive-hub sub-page rule (PD-24-15), the tools-only capability and the GET/DELETE credential check, which are the security claims of the plan's truths.
- **Fix:** Added five tests to GetArticleToolTest.php (identical not-found text, sensitive-hub sub-page, live-hub sub-page, capabilities and English descriptions, GET and DELETE 401).
- **Files modified:** tests/Feature/Mcp/GetArticleToolTest.php
- **Committed in:** 158c3039

---

**Total deviations:** 2 auto-fixed (1 blocking, 1 missing critical)
**Impact on plan:** No scope creep; both keep the planned behavior.

## Issues Encountered

- No test, Pint or PHPStan run was possible: the worktree has no `vendor/` and, per the project rules, Pest, migrations and static analysis run only after the merge into the HEAD branch in DDEV. Everything verified here is `php -l`, the plan greps, the lock gate and `scripts/check-sensitive.sh` (all clean). The tracer's end-to-end claim (token reads the article over HTTP) therefore rests on the post-merge Pest run and is not yet proven.
- Risks to check first after the merge: the Pest files `tests/Feature/Mcp/GetArticleToolTest.php` and `tests/Feature/Api/ApiTokenScreenTest.php` (then `tests/Isolation/ApiAccessTest.php`, `tests/Audit/RouteAuditTest.php`); `ddev composer install`, Pint, PHPStan (the `Response|ResponseFactory` types and the `orWhereHas` closure typing), `ddev composer check-licenses`. If `RouteAuditTest` does not recognise `/mcp` it is the `PartnerMatrix::mcpEndpoint()` entry planned for 24-02.
- The `ability:` any-of middleware alias already exists in `bootstrap/app.php`.

## Authentication Gates

Task 1 was the blocking human legitimacy checkpoint (T-24-SC), answered "approved" before any Composer command ran in the repository; it is normal flow, not a deviation.

## Known Stubs

None. `KokpitServer::$tools` lists `GetArticleTool` only on purpose; 24-02 replaces the list with the registries (R-24-01-5).

## Threat Flags

None beyond the plan's threat model (the `/mcp` surface is T-24-01 to T-24-05, the dependency T-24-SC).

## User Setup Required

None - no external service configuration required.

## Next Phase Readiness

- 24-02 can build the ability registries, the body ceiling and the full refusal matrix on this skeleton; the helper and the base classes exist.
- After the merge: `ddev composer install --no-interaction`, the targeted Pest files, then the full gate of PD-24-21.

## Self-Check: PASSED

All nine created files exist, commits `158c3039` and `cc59404d` are in the branch history, and the acceptance greps of Tasks 2 and 3 printed the expected counts. The Pest commands of the plan are not run (post-merge only).

---
*Phase: 24-knowledge-center-mcp-server*
*Completed: 2026-12-02*
