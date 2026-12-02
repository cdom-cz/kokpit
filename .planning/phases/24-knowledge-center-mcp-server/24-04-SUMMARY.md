---
phase: 24-knowledge-center-mcp-server
plan: 04
subsystem: api
tags: [mcp, laravel-mcp, create_article, activity-log, rate-limit, idempotency]

requires:
  - phase: 24-knowledge-center-mcp-server
    provides: KokpitTool, ToolErrors, lang/cs/mcp.php, McpHttp (24-01); registries, KokpitServer::writeToolNames() (24-02)
provides:
  - create_article tool (general article through SaveArticle, links, tags, mark_sensitive, idempotency_key)
  - ArticleWriteInput, the one builder of ArticleInput and ArticleClassification from MCP arguments (schema, rules, forCreate)
  - activity source mcp (migration, ActivitySourceLabel::Mcp, LabelMcpActivitySource) and token_id in the properties of mcp rows
  - ThrottleMcpCalls, the api-read or api-write bucket per JSON-RPC call, with a Czech 429
  - IdempotentToolCall over IdempotencyStore for create tools
  - Czech secret-guard refusal text (rule and line, never the value)
affects: [24-06, 24-07, 24-08, 24-09, 24-10]

actuals:
  tokens: 31000
  tasks: 3
  commits: 3
plan_head_before: db400af9c54b0ce5f0e28dede646c041ec514d79
plan_head_after: 90dd4cdb8503ccf83913923fc83f588f5d08422a

tech-stack:
  added: []
  patterns:
    - "One input builder (ArticleWriteInput) turns MCP arguments into domain input; the share flag is never named and the manual clear is always false"
    - "One limiter choice per JSON-RPC message (ThrottleMcpCalls::limiterFor), reusing the named limiters of the REST API"
    - "Idempotency key as a tool argument: hash over tool name and sorted arguments, release on any Throwable of the work, never on a failure after the work"

key-files:
  created:
    - database/migrations/2026_12_02_000100_add_mcp_to_activity_log_source_check.php
    - app/Http/Middleware/LabelMcpActivitySource.php
    - app/Http/Middleware/ThrottleMcpCalls.php
    - app/Mcp/Tools/Knowledge/CreateArticleTool.php
    - app/Mcp/Support/ArticleWriteInput.php
    - app/Mcp/Support/IdempotentToolCall.php
    - tests/Feature/Mcp/CreateArticleToolTest.php
    - tests/Feature/Mcp/McpWriteChannelTest.php
  modified:
    - app/Domain/Audit/ActivitySourceLabel.php
    - app/Domain/Audit/KokpitLogActivityAction.php
    - lang/cs/enums.php
    - lang/cs/mcp.php
    - routes/ai.php
    - app/Mcp/Support/ToolErrors.php
    - app/Mcp/Tools/Knowledge/KnowledgeWriteTools.php

key-decisions:
  - "mark_sensitive is read with filter_var(FILTER_VALIDATE_BOOLEAN) instead of === true, because the boolean rule also accepts 1 and \"1\" and a safety flag must not be dropped silently"
  - "IdempotentToolCall reads the token key through a mixed-typed helper with an instanceof PersonalAccessToken check, so a session user or a Sanctum TransientToken never fatals and PHPStan level 8 sees no always-true check"
  - "IdempotentToolCall::requestHash() is public static so the in-progress test claims the key with exactly the hash the wrapper computes"
  - "ThrottleMcpCalls treats a batch (a JSON list) as a write when any message is a write call"

patterns-established:
  - "Write tools wrap their save in IdempotentToolCall::run($actor, $tool, $validated, $closure) and add idempotency_key to their rules and schema"
  - "ToolErrors maps both guard exceptions to mcp.errors.secret_guard; a refusal can never be acknowledged over MCP"

requirements-completed: [MCP-01, MCP-03, MCP-04, MCP-07]

coverage:
  - id: D1
    description: "create_article stores a general article (links, tags, version 1) through SaveArticle and returns article_id, kind, version, redaction_no, sensitive without the share flag"
    requirement: MCP-03
    verification: []
    human_judgment: true
    rationale: "CreateArticleToolTest is written but runs only after the merge into the HEAD branch in DDEV (worktree rule); no worktree run was possible"
  - id: D2
    description: "Unambiguous and ambiguous secret-guard findings refuse the create, name rule and line only, and no argument acknowledges them; mark_sensitive hides the article from every MCP read"
    requirement: MCP-07
    verification: []
    human_judgment: true
    rationale: "CreateArticleToolTest runs only after the merge in DDEV"
  - id: D3
    description: "Activity rows written during an MCP request carry source mcp, the token owner as causer and token_id in properties, with no title or body; the activity_log CHECK accepts mcp"
    requirement: MCP-07
    verification: []
    human_judgment: true
    rationale: "Needs the migration, which runs only after the merge in DDEV; McpWriteChannelTest and ActivitySourceTest run then"
  - id: D4
    description: "A write tool call consumes the api-write bucket and every other MCP request api-read, with a Czech 429 and Retry-After"
    requirement: MCP-01
    verification: []
    human_judgment: true
    rationale: "McpWriteChannelTest runs only after the merge in DDEV"
  - id: D5
    description: "create_article with an idempotency_key replays the first result, refuses a reused, malformed or in-progress key in Czech, and releases the key of a failed create"
    requirement: MCP-03
    verification: []
    human_judgment: true
    rationale: "McpWriteChannelTest runs only after the merge in DDEV"

duration: 40min
completed: 2026-12-02
status: complete
---

# Phase 24 Plan 04: create_article and the MCP write channel Summary

**create_article stores a general article through SaveArticle with links and tags, around a write channel of source mcp with the token id in the activity row, a read or write rate bucket per JSON-RPC call, and an idempotency key argument over the REST idempotency store.**

## Performance

- **Duration:** about 40 min
- **Completed:** 2026-12-02
- **Tasks:** 3 of 3
- **Files:** 15 (8 created, 7 modified), as planned

## Accomplishments

- `create_article` (knowledge:write, a write) builds its input through `ArticleWriteInput::forCreate()` and calls `SaveArticle::create(..., acknowledge: false)`; the result is `article_id`, `kind` general, `version`, `redaction_no`, `sensitive`. The share flag is never named, the manual clear of the sensitive flag is always false.
- `ToolErrors` maps `SecretGuardRefused` and `IncidentEntryGuardRefused` to `mcp.errors.secret_guard`: the Czech rule label and `řádek N` of every finding, never the value, with a note that the finding cannot be confirmed over MCP.
- Activity source `mcp`: migration `2026_12_02_000100` (CHECK list `web, console, job, webhook, api, mcp`, not run), `ActivitySourceLabel::Mcp`, `enums.activity_source_label.mcp`, `LabelMcpActivitySource` on the `/mcp` group, and `KokpitLogActivityAction` adds `token_id` (the string key of the Sanctum personal access token) next to the existing properties of rows of source mcp only.
- `ThrottleMcpCalls::limiterFor()` picks `api-write` for a `tools/call` of a name in `KokpitServer::writeToolNames()` (also inside a batch) and `api-read` for everything else (other methods, unparsable bodies, other HTTP verbs); it calls `ThrottleRequests` with exactly three arguments and turns a `ThrottleRequestsException` into a Czech 429 with the exception headers. `routes/ai.php` no longer names `throttle:api-read`.
- `IdempotentToolCall::run()` over `IdempotencyStore`: key pattern of the REST header, hash over tool name and recursively sorted arguments, replay, mismatch, in-progress, release on a throwing work, completion with the result JSON.
- Tests: `CreateArticleToolTest` (11 cases) and `McpWriteChannelTest` (rate limits 7, activity rows 4, idempotency 8 cases).

## Task Commits

1. **Task 1 (tracer): create_article, mcp source, guard errors** - `8a157048` (feat)
2. **Task 2: throttle per call and token id in activity rows** - `2c71e2ad` (feat)
3. **Task 3: idempotency key for create_article** - `90dd4cdb` (feat)

**Plan metadata:** the SUMMARY commit follows this file (docs).

## Decisions Made

- `mark_sensitive` is read with `filter_var(FILTER_VALIDATE_BOOLEAN)` rather than `=== true` as R-24-04-5 wrote it. The `boolean` validation rule also accepts `1` and `"1"`, and with `=== true` those would validate and then silently leave the article not sensitive, which fails open on a safety flag. Behaviour for a JSON `true` and `false` is identical.
- The token key in `IdempotentToolCall` is read by a helper that takes `mixed` and checks `instanceof PersonalAccessToken`, so a user without a token, or a Sanctum `TransientToken` from `Sanctum::actingAs`, runs the work without idempotency instead of fataling, and PHPStan level 8 cannot prove the check redundant.
- `IdempotentToolCall::requestHash()` is public static (not in the plan's fixed API) so the in-progress test claims the key with the exact hash the wrapper computes instead of duplicating the formula.
- A failure after the work succeeded (while the result is stored) does not release the key, so a retry cannot create the article twice.

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 1 - Bug] mark_sensitive read as a truthy boolean, not `=== true`**
- **Found during:** Task 1
- **Issue:** the plan's `forCreate` formula with `=== true` drops `1` and `"1"`, which the `boolean` rule accepts, so the sensitive request is silently ignored.
- **Fix:** `filter_var($validated['mark_sensitive'] ?? false, FILTER_VALIDATE_BOOLEAN)`.
- **Files modified:** app/Mcp/Support/ArticleWriteInput.php
- **Commit:** 8a157048

**2. [Rule 3 - Blocking] `rate_limited` text added in Task 2, not Task 3**
- **Found during:** Task 2
- **Issue:** the throttle answers with `mcp.errors.rate_limited`, which the plan lists with the Task 3 texts.
- **Fix:** added that one key to `lang/cs/mcp.php` in the Task 2 commit; the three idempotency keys followed in Task 3.
- **Files modified:** lang/cs/mcp.php
- **Commit:** 2c71e2ad

**Total deviations:** 2 auto-fixed (1 bug, 1 blocking). **Impact:** none on scope or contracts.

## Issues Encountered

- No Pest, Pint, PHPStan or migration run was possible: the worktree has no `vendor/` and the project rules run them only after the merge in DDEV. Verified here: `php -l` on every touched file, every acceptance grep of the three tasks (the counts match the plan), `scripts/check-sensitive.sh` clean, and the lefthook hook (sensitive-content, gitleaks) passed on each commit. The plan-head ledger file of the commit protocol could not be written from the worktree sandbox, so `commits: 3` was measured against the known base `db400af9` with `git rev-list --count`.
- Risks to check first after the merge, in this order: `ddev exec php artisan migrate --no-interaction`; `tests/Feature/Mcp/CreateArticleToolTest.php` and `tests/Feature/Operations/ActivitySourceTest.php`; `McpWriteChannelTest` (the 429 body assertions use `assertJson`, the batch and verb cases of `limiterFor`, the `properties` JSON key order is compared with `toEqual`); `IdempotencyTest`, `RateLimitTest`, `ApiActivitySourceTest`, `tests/Arch`; then Pint and PHPStan (the `array_merge(...array_values($e->findings))` typing in `ToolErrors`, the `CLASSES` spread, the `Auth::user()` ternary in `KokpitLogActivityAction`).
- The tracer gate could not re-run the Pest `<verify>` in the worktree; the worktree-level verify (lint, greps) passed and the Pest part is for the post-merge gate.

## Known Stubs

None.

## Threat Flags

None beyond the plan's threat model (T-24-15 to T-24-20 are mitigated by the acknowledge constant, the input builder, the label and token id, the unchanged allowlist, the idempotency store and the per-call throttle).

## User Setup Required

None - no external service configuration required. The migration runs after the merge on the HEAD branch.

## Next Phase Readiness

- 24-06 can add update methods to `ArticleWriteInput` and reuse `IdempotentToolCall`; later write tools inherit the source label, the token id and the write bucket from the route group.
- After the merge: migrate, the targeted Pest files of each task, then the full gate in DDEV, one process at a time, never `--parallel`.

## Self-Check: PASSED

All created files exist, commits `8a157048`, `2c71e2ad` and `90dd4cdb` are in the branch history, and the acceptance greps printed the expected counts. The Pest and migrate commands of the plan are not run (post-merge only).

---
*Phase: 24-knowledge-center-mcp-server*
*Completed: 2026-12-02*
