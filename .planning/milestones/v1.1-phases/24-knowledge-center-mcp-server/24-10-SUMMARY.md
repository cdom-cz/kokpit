---
phase: 24-knowledge-center-mcp-server
plan: 10
subsystem: testing
tags: [mcp, laravel-mcp, partner-matrix, audit, canary, arch-test, concurrency, idempotency]

requires:
  - phase: 24-knowledge-center-mcp-server
    provides: the 22 tools and their six registries, KokpitServer::REGISTRIES and toolClasses(), ToolErrors, IdempotentToolCall, McpHttp, PartnerMatrix::mcpEndpoint() (plans 24-01 to 24-09)
provides:
  - PartnerMatrix::mcpTools() with the 22 tool rows (ability, write flag, Admin-only) and mcpToolProblems(), checked by problems()
  - tests/Audit/McpAccessTest.php, the MCP route walk, the refused token states and the per-ability tool walk
  - tests/Audit/McpCanaryAuditTest.php, the canary proof over every tool of two clients
  - tests/Feature/Mcp/ToolErrorsTest.php, the value-free Czech mapping of every exception
  - tests/Arch/McpSeamTest.php, the structural rules of app/Mcp with planted violations
  - tests/Concurrency/McpIdempotencyConcurrencyTest.php and mcp-idempotency-worker.php, eight real processes on one idempotency key
affects: [phase-24-gate, verify-work]

actuals:
  tokens: 35000
  tasks: 3
  commits: 4
plan_head_before: 1098b1f277ce7d7f88aea28159a0c8afec1235bf
plan_head_after: 6f06f9b91a55bb133047c445b11a632a3c4d1a99

tech-stack:
  added: []
  patterns:
    - "A matrix declaration with a pure problems function over the given rows, so a planted row proves the check is not vacuous"
    - "A token-based scan of app/Mcp with one planted-violation case per rule and a count of what the real tree holds"
    - "A run-wide response log (mcpCanaryLog) scanned for every hidden needle after each proof, so a leak is found wherever it surfaces"

key-files:
  created:
    - tests/Audit/McpAccessTest.php
    - tests/Audit/McpCanaryAuditTest.php
    - tests/Feature/Mcp/ToolErrorsTest.php
    - tests/Arch/McpSeamTest.php
    - tests/Concurrency/McpIdempotencyConcurrencyTest.php
    - tests/Concurrency/mcp-idempotency-worker.php
  modified:
    - tests/Support/PartnerMatrix.php

key-decisions:
  - "The per-ability proof walks the registries and the matrix in both directions instead of a route group per ability, as PD-24-1 says"
  - "Only top-level parameter descriptions must be non-empty printable ASCII: the nested section keys of update_article carry the fixed Czech headings of a retrospective on purpose"
  - "The canary audit seeds only the registry fixtures it needs (clients, projects, tasks, knowledge, incident rows), plus its own sensitive hub, archived CRM rows, sensitive retrospective and folder/tag extras, instead of seedAll()"
  - "The worker reports is_error and text beside the plan's fields so the test can tell the in-progress refusal from any other refusal"

patterns-established:
  - "Hidden needles are texts and ids of the hidden canaries; the proof scans the raw answer of every call, errors included"
  - "A write aimed at a hidden canary is proven by an all-table row hash before and after, not by one row"

requirements-completed: [MCP-01, MCP-02, MCP-07, MCP-08]

duration: about 2h
completed: 2026-12-02
status: complete
commits: 4
---

# Phase 24 Plan 10: MCP surface proof Summary

**The 22 MCP tools are declared Admin-only in the Partner matrix and proven against the real server: token states, per-ability tool lists, canary leaks across every tool and error, the structural rules of app/Mcp and idempotency under eight real processes. Every test is written but unrun: the suites run only after the merge in DDEV.**

## Performance

- **Duration:** about 2 h
- **Tasks:** 3 of 3 written and committed; the phase gate of Task 3 is deferred to the post-merge run (see Issues Encountered)
- **Files modified:** 7 (6 created, 1 modified)

## Accomplishments

- PartnerMatrix::mcpTools() holds the 22 rows next to mcpEndpoint(); mcpToolProblems() is part of problems() and reports a missing key, an empty reason, a non-boolean write flag, an ability the endpoint does not gate and a row that admits a Partner.
- McpAccessTest walks the /mcp routes (methods, auth:sanctum, the any-of gate, the activity label, the limit), eight refused token states on GET, POST and DELETE with and without an Accept header, an Admin token without MCP abilities (403), the registered tools against the matrix both ways (final, KokpitTool, ability and write flag of the class and of the registry), the tools/list of each single ability, every tool called without its ability (an error that changes no row), the 22 tools on one page, the unsupported methods (-32601), English descriptions and the annotations.
- McpCanaryAuditTest seeds two clients with the registry canaries plus a sensitive incident hub (cause, timeline, a non-sensitive sub-page), archived client, project and task (and live children of archived parents), a project with a sensitive retrospective and a folder and tag holding a visible, a sensitive and an archived article. It runs every read tool with every needle and kind filter and every page, checks exact counts of the visible canaries, aims every write tool at every hidden canary (not found, all-table row hash unchanged), scans the raw answer of every call for hidden texts, ids and the hub id and reference, and proves 401 for a Partner token on all 22 tools.
- ToolErrorsTest maps ModelNotFound, Authorization, SensitiveArticleNotExportable, a two-field ValidationException, ArticleWriteFailed, both guard refusals, both StaleArticle variants, each retrospective reason, a RuntimeException, a QueryException and four other throwables to the exact Czech text, never the exception message, with reporting asserted through Exceptions::fake().
- McpSeamTest pins the registry rules (final, KokpitTool, exactly one registry, every registry in the server) and scans app/Mcp for model column writes, raw DB facade calls, scope removal and archived reads, Markdown renderers, acknowledge set to anything but false, acknowledge false on every article save and row add or update, the share flag column, the internal and non-escalation task comment literals and resource or prompt classes. Each rule has a planted violation, and the real tree is counted (4 saves, 8 row calls, 1 comment call).
- McpIdempotencyConcurrencyTest starts 8 worker processes behind one barrier for 3 rounds on create_article with one key per round: exactly one more article per round, every answer HTTP 200 and either the winner's article or the Czech in-progress refusal, and a full cleanup (versions table opened inside one transaction) asserted to leave nothing.

## Task Commits

1. **Task 1: Tracer, matrix rows and the access audit** - `4812524` (test), `6f06f9b` (test, follow-up that limits the unsupported-method cases to methods naming no tool, prompt or resource)
2. **Task 2: Canaries, error hygiene and the MCP seam** - `6667455` (test)
3. **Task 3: Idempotency under real concurrency** - `00a9613` (test)

**Plan metadata:** the summary commit follows this file.

## Files Created/Modified

- `tests/Support/PartnerMatrix.php` - mcpTools() and mcpToolProblems(), added to problems()
- `tests/Audit/McpAccessTest.php` - routes, token states, per-ability walk, descriptions, annotations
- `tests/Audit/McpCanaryAuditTest.php` - canary proof over every tool
- `tests/Feature/Mcp/ToolErrorsTest.php` - exception to Czech text mapping
- `tests/Arch/McpSeamTest.php` - structural rules of app/Mcp
- `tests/Concurrency/McpIdempotencyConcurrencyTest.php`, `tests/Concurrency/mcp-idempotency-worker.php` - 8 processes on one idempotency key

## Decisions Made

See key-decisions. No production code was changed: no case needed a fix in a tool or a route in the checks that could run here.

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 3 - Blocking] Worker arguments and output fields**
- **Found during:** Task 3
- **Issue:** The plan lists the worker output as pid, status, isError, article_id and error and gives no argument list; the test must tell the in-progress refusal from another refusal and must count the articles of its own run.
- **Fix:** The worker takes `<token> <key> <title> <barrierAt>` and prints pid, status, is_error, article_id, text and error; the title is unique per run, so the cleanup and the per-round count identify the articles.
- **Files modified:** tests/Concurrency/mcp-idempotency-worker.php, tests/Concurrency/McpIdempotencyConcurrencyTest.php
- **Verification:** php -l and Pint; the process run is part of the post-merge gate.
- **Committed in:** 00a9613

**2. [Rule 1 - Bug] Test cases that could not detect what they claim**
- **Found during:** Tasks 1 and 2 (self-review and the scratch run of the scanners)
- **Issue:** `prompts/get` and `resources/read` need a Mcp-Name header, so a missing header, not the missing method, would have refused them; a ValidationException with one field has its field message as its own message, so the message-free check would have failed on a correct answer; an empty exception message is contained in every text.
- **Fix:** Only methods that name nothing are tested for -32601; the validation case uses two fields; the message check runs only for a non-empty message.
- **Files modified:** tests/Audit/McpAccessTest.php, tests/Feature/Mcp/ToolErrorsTest.php
- **Committed in:** 6f06f9b and 6667455

---

**Total deviations:** 2 auto-fixed (1 blocking, 1 bug)
**Impact on plan:** Both keep the plan's contract; no scope change.

## Issues Encountered

- The worktree has no vendor directory and no database, and the project rules forbid the suites, migrations and the DDEV commands inside a worktree. Only `php -l`, Pint (run with the main checkout's binary), `scripts/check-sensitive.sh`, the plan's greps and a scratch PHP script were run. The scratch script loaded the token scanners of McpSeamTest against the real app/Mcp tree and the planted violations: every scanner found nothing in the real tree, reported every planted violation, and found 4 article saves, 8 row calls and 1 task comment call; the reflection part saw 22 tool classes, no registry problem and all 6 registries in KokpitServer::REGISTRIES. Running the Pest file itself from the worktree with the main checkout's vendor does not boot the application (Pest binds TestCase by path), so 5 of 21 McpSeamTest cases could not run that way; those are the ones that read the application path, and they passed in the scratch script.
- Not run, therefore unverified: McpAccessTest, McpCanaryAuditTest, ToolErrorsTest, the concurrency test and the whole phase gate of Task 3 (migrate, the five suites, the Audit suite, PHPStan, Pint over the repository, licenses, the route-cache check, and the end-of-phase manual smoke test with a real MCP client). The orchestrator must run them after the merge, one process at a time, never with --parallel. If a case fails, the case is the authority: fix the tool or route it names, do not weaken the case.
- Assumptions in the unrun tests that the first DDEV run confirms: the knowledge search finds the sub-page of a visible hub for a query (restrictSubPages), list_recent lists no sub-page without the incident_page kind, tags and folders are listed with count 0 when only hidden articles carry them (so only their counts are asserted), CreateRetrospective returns the existing sensitive retrospective without writing, and the three count figures (6 visible knowledge hits per side, 11 recent articles, 6 visible projects) match the seeded rows.

## Known Stubs

None.

## Threat Flags

None. The plan adds tests only and no endpoint, auth path, file access or schema.

## User Setup Required

None - no external service configuration required.

## Next Phase Readiness

- Phase 24 is complete in code. What remains is the post-merge gate of Task 3 and the end-of-phase smoke test: issue a token with the four MCP abilities on the API token screen, add /mcp to Claude Code as a remote HTTP server with the bearer header, list the tools (22 are listed with all four abilities, the plan text says nineteen, which is stale), call get_article, create_article and list_projects.

## Self-Check: PASSED

- All 7 files of the plan exist; the 4 commits (4812524, 6667455, 00a9613, 6f06f9b) are ancestors of HEAD.
- Acceptance greps: `mcpEndpoint()` declared once, 22 tool rows in the matrix, `toolClasses()` named in McpAccessTest, 11 / 15 / 21 `it(` cases in the canary, error and seam files, `_test` and `create_article` in the worker.
- php -l, Pint and scripts/check-sensitive.sh are clean on every touched file. The Pest suites and the phase gate were not run (worktree rule); they are the open item above.

---
*Phase: 24-knowledge-center-mcp-server*
*Completed: 2026-12-02*
