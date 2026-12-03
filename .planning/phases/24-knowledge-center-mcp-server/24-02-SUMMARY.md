---
phase: 24-knowledge-center-mcp-server
plan: 02
subsystem: api
tags: [mcp, laravel-mcp, registries, partner-matrix, get_article]

requires:
  - phase: 24-knowledge-center-mcp-server
    provides: KokpitServer, KokpitTool, ArticleReader, GetArticleTool, McpHttp (plan 24-01)
provides:
  - six ability registries (KnowledgeReadTools, KnowledgeWriteTools, IncidentWriteTools, PageRetrospectiveWriteTools, CrmReadTools, CrmWriteTools) the server takes its tools from
  - KokpitServer::REGISTRIES, ::toolClasses(), ::writeToolNames()
  - PartnerMatrix::mcpEndpoint() and mcpEndpointProblems(), the Admin-only declaration of /mcp
  - kokpit.mcp.max_article_bytes (512000) and kokpit.mcp.page_size (20); the get_article ceiling and mcp.errors.article_too_large
  - legacy 2025-11-25 handshake and tools-only capability tests, MCP abilities issue test
affects: [24-03, 24-04, 24-05, 24-06, 24-07, 24-08, 24-09, 24-10]

actuals:
  tokens: 26000
  tasks: 3
  commits: 3
plan_head_before: 38a7cf256fcaf0f9dcbd39e3cfb2396871843528
plan_head_after: 3a2a630b20b7d12c465b0d0d9c17adfc6dc14ed0

tech-stack:
  added: []
  patterns:
    - "One registry class per ability area (ABILITY, WRITES, CLASSES); tool plans append to CLASSES and change nothing else"
    - "Structural walk test: every registered tool declares its registry's ability and write flag"
    - "PartnerMatrix::mcpEndpointProblems() is pure over a row so a planted row can be tested"

key-files:
  created:
    - app/Mcp/Tools/Knowledge/KnowledgeReadTools.php
    - app/Mcp/Tools/Knowledge/KnowledgeWriteTools.php
    - app/Mcp/Tools/Knowledge/IncidentWriteTools.php
    - app/Mcp/Tools/Knowledge/PageRetrospectiveWriteTools.php
    - app/Mcp/Tools/Crm/CrmReadTools.php
    - app/Mcp/Tools/Crm/CrmWriteTools.php
    - tests/Feature/Mcp/McpServerTest.php
  modified:
    - app/Mcp/Servers/KokpitServer.php
    - app/Mcp/Tools/Knowledge/GetArticleTool.php
    - tests/Support/PartnerMatrix.php
    - config/kokpit.php
    - lang/cs/mcp.php
    - tests/Feature/Mcp/GetArticleToolTest.php
    - tests/Feature/Api/IssueApiTokenTest.php

key-decisions:
  - "ArticleReader needed no change: the PD-24-15 base of 24-01 already hides sub-pages of archived and sensitive hubs (R-24-02-5)"
  - "writeToolNames() is asserted generically (equals the tools of the registries with WRITES true) instead of 'empty', so later waves do not break the test"
  - "The byte ceiling compares strlen of the export text and answers whole-or-error, at the boundary exactly the limit is served"

patterns-established:
  - "Registry owned by one plan per wave; the server spreads CLASSES constants once each"

requirements-completed: [MCP-01, MCP-02, MCP-08]

coverage:
  - id: D1
    description: "Server takes its tools from six ability registries; a single-ability token lists exactly that ability's tools"
    requirement: MCP-01
    verification: []
    human_judgment: true
    rationale: "Pest tests are written (McpServerTest) but run only after the merge into the HEAD branch in DDEV (worktree rule); no worktree run was possible"
  - id: D2
    description: "/mcp declared Admin-only in the Partner matrix (methods and ability list compared with the real route)"
    requirement: MCP-08
    verification: []
    human_judgment: true
    rationale: "McpServerTest and AccessMatrixTest run only after the merge in DDEV"
  - id: D3
    description: "get_article serves all four kinds, answers one not-found for every hidden case including sub-pages of sensitive and archived hubs, and never truncates (ceiling error)"
    requirement: MCP-02
    verification: []
    human_judgment: true
    rationale: "GetArticleToolTest (20 cases) runs only after the merge in DDEV"
  - id: D4
    description: "Legacy 2025-11-25 handshake sees tools only; IssueApiToken stores the four MCP abilities"
    requirement: MCP-01
    verification: []
    human_judgment: true
    rationale: "McpServerTest and IssueApiTokenTest run only after the merge in DDEV"

duration: 35min
completed: 2026-12-02
status: complete
---

# Phase 24 Plan 02: Ability registries, matrix row and hardened get_article Summary

**Six per-ability tool registries that the MCP server spreads into `$tools`, the Admin-only `/mcp` row in the Partner matrix, and get_article with a 512000-byte no-truncation ceiling plus a full refusal-matrix test.**

## Performance

- **Duration:** about 35 min
- **Completed:** 2026-12-02
- **Tasks:** 3 of 3
- **Files modified:** 14 (7 created, 7 modified; the plan listed 15 including the unchanged ArticleReader)

## Accomplishments

- Six `final class` registries with `ABILITY`, `WRITES` and `CLASSES`; `KnowledgeReadTools` holds `GetArticleTool`, the other five are empty and ready to be filled by waves 3 to 5. `KokpitServer` gains `REGISTRIES`, `toolClasses()` and a once-per-process `writeToolNames()`.
- `PartnerMatrix::mcpEndpoint()` (uri `mcp`, GET/POST/DELETE, four abilities, admin true, partner false, reason) checked by `problems()` through the new pure `mcpEndpointProblems()`; `McpServerTest` compares the real `/mcp` routes (methods and any-of ability list) with the row.
- `kokpit.mcp.max_article_bytes` and `kokpit.mcp.page_size`; `get_article` answers `mcp.errors.article_too_large` when the export is longer than the ceiling, never with any of the text. Tests cover the exact boundary (limit served, limit minus one refused).
- `GetArticleToolTest` grew from 12 to 20 cases: incident hub, incident sub-page, retrospective, upper-case id, and one test walking sensitive, archived, sub-page of an archived hub, non-sensitive sub-page of a sensitive hub, unknown and malformed ids, asserting the one `api.errors.not_found` text and the absence of the title, body line, hub id and hub incident reference.
- `McpServerTest`: registry structure (ability and write flag per class, no duplicate class or name), single-ability and all-ability token tool lists, legacy 2025-11-25 `initialize` plus following `tools/list`, `resources/list` and `prompts/list` method-not-found in both protocol eras, ASCII English descriptions.
- `IssueApiTokenTest`: four MCP abilities stored as exactly four strings; a Partner is still refused.

## Task Commits

1. **Task 1: Tracer - registries, server helpers, matrix row** - `ae363425` (feat)
2. **Task 2: get_article ceiling and refusal matrix** - `9181666` (feat)
3. **Task 3: legacy handshake and issuing the MCP abilities** - `3a2a630b` (test)

**Plan metadata:** the SUMMARY commit follows this file (docs).

## Files Created/Modified

- `app/Mcp/Tools/Knowledge/{KnowledgeReadTools,KnowledgeWriteTools,IncidentWriteTools,PageRetrospectiveWriteTools}.php`, `app/Mcp/Tools/Crm/{CrmReadTools,CrmWriteTools}.php` - the registries
- `app/Mcp/Servers/KokpitServer.php` - REGISTRIES, `$tools` spread, `toolClasses()`, `writeToolNames()`
- `app/Mcp/Tools/Knowledge/GetArticleTool.php` - byte ceiling after the second visibility check
- `config/kokpit.php`, `lang/cs/mcp.php` - `mcp` block, `errors.article_too_large`
- `tests/Support/PartnerMatrix.php` - `mcpEndpoint()`, `mcpEndpointProblems()`
- `tests/Feature/Mcp/McpServerTest.php` (new), `tests/Feature/Mcp/GetArticleToolTest.php`, `tests/Feature/Api/IssueApiTokenTest.php` - tests

## Decisions Made

- `ArticleReader` is unchanged: reading it against the refusal matrix showed every case already hidden by `base()` (sensitive and archived filters, live non-sensitive hub for sub-pages through the soft-delete-scoped `parent` relation).
- `writeToolNames()` is tested against the registries with `WRITES` true rather than asserted empty, so the test stays valid when waves 4 to 5 register write tools.
- Test messages use keyed arrays (`[$class => value]`) because Pest `toBe`/`toContain` take no failure-message argument.

## Deviations from Plan

None - plan executed exactly as written. Task 3 required no server fix (step 2 of its action): from reading `Initialize`, `ValidateMcpHeaders` and `Server::implementsMethod` of laravel/mcp 1.3.0, a legacy request is served and `resources/*`/`prompts/*` answer method-not-found, but this is unproven until the Pest run. The Task 2 commit also carries two small test-message edits to `McpServerTest.php` made after the Task 1 commit.

## Issues Encountered

- No Pest, Pint or PHPStan run was possible: the worktree has no `vendor/` and the project rules run them only after the merge in DDEV. Verified here: `php -l` on every touched file, the plan greps (`KnowledgeReadTools::CLASSES` 1, `writeToolNames()` 1, `mcpEndpoint()` 1, `max_article_bytes` 1, `article_too_large` 1, 20 `it(` cases, `2025-11-25` 6, `ApiAbility::KnowledgeWrite` 1) and `scripts/check-sensitive.sh` (clean); the lefthook hook (sensitive-content, gitleaks) passed on each commit.
- Risks to check first after the merge: `tests/Feature/Mcp/McpServerTest.php` (the legacy `tools/list` request without `Mcp-Method` headers, the `-32601` code for `resources/list`, the `ability:` middleware string and the route method set of `Mcp::web`), `tests/Audit/AccessMatrixTest.php`, then PHPStan on `KokpitServer` (`$registry::CLASSES` over the REGISTRIES constant, the static `$writeToolNames` cache) and the test helper typing.
- The tracer gate could not re-run the Pest `<verify>` in the worktree; the worktree-level verify (lint, greps) passed, the Pest part is for the post-merge gate.

## Known Stubs

None. The five empty registries are intentional (`CLASSES = []`), filled by 24-04 to 24-09.

## Threat Flags

None beyond the plan's threat model (T-24-07 to T-24-10 are mitigated by the registry walk test, the sub-page refusal test, the byte ceiling and the matrix row).

## User Setup Required

None - no external service configuration required.

## Next Phase Readiness

- Tool plans can append classes to their registry's `CLASSES` and rely on the structural tests; the throttle plan can read `KokpitServer::writeToolNames()`; 24-10 adds the tool rows to the matrix.
- After the merge: targeted Pest files of each task, then the full gate in DDEV, one process at a time.

## Self-Check: PASSED

All created files exist, commits `ae363425`, `9181666` and `3a2a630b` are in the branch history, and the acceptance greps printed the expected counts. The Pest commands of the plan are not run (post-merge only).

---
*Phase: 24-knowledge-center-mcp-server*
*Completed: 2026-12-02*
