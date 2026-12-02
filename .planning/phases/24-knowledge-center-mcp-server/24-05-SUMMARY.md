---
phase: 24-knowledge-center-mcp-server
plan: 05
subsystem: api
tags: [mcp, laravel-mcp, crm, clients, projects, tasks, rest-parity]

requires:
  - phase: 24-knowledge-center-mcp-server
    provides: KokpitTool, ToolErrors, McpHttp, the CrmReadTools registry and kokpit.mcp.page_size (plans 24-01 and 24-02)
provides:
  - six crm:read tools (list_clients, get_client, list_projects, get_project, list_tasks, get_task) registered in CrmReadTools::CLASSES
  - App\Mcp\Support\LookupPage (of, nameFilter, plus the text and pageNumber argument helpers)
  - tests/Feature/Mcp/CrmReadToolsTest.php with a REST parity check per tool
affects: [24-06, 24-07, 24-08, 24-09, 24-10]

actuals:
  tokens: 11000
  tasks: 3
  commits: 3
plan_head_before: db400af9c54b0ce5f0e28dede646c041ec514d79
plan_head_after: a58f587b3201f76d0f06afdbcbe3135ddc981b25

tech-stack:
  added: []
  patterns:
    - "A CRM list tool takes the REST lookup base query and the REST resource, so the two surfaces cannot diverge"
    - "LookupPage::of() is the one paging (page_size, newest first with id tiebreaker) and mapping of every list tool"
    - "Tests compare each MCP answer with the REST answer of the same Admin (two tokens of one user)"

key-files:
  created:
    - app/Mcp/Support/LookupPage.php
    - app/Mcp/Tools/Crm/ListClientsTool.php
    - app/Mcp/Tools/Crm/GetClientTool.php
    - app/Mcp/Tools/Crm/ListProjectsTool.php
    - app/Mcp/Tools/Crm/GetProjectTool.php
    - app/Mcp/Tools/Crm/ListTasksTool.php
    - app/Mcp/Tools/Crm/GetTaskTool.php
    - tests/Feature/Mcp/CrmReadToolsTest.php
  modified:
    - app/Mcp/Tools/Crm/CrmReadTools.php

key-decisions:
  - "Two small argument helpers (LookupPage::text and ::pageNumber) were added next to of() and nameFilter() so the six tools do not repeat the typed extraction of validated input"
  - "A reference argument (project, client, task) carries no length rule, so any malformed value reaches the resolver and gets the one Czech not-found text instead of a field error (D-24)"
  - "A non-UUID client filter of list_projects narrows to nothing with whereRaw('false'), like the REST lookup treats an unknown project key"

patterns-established:
  - "Tool tests prefix their global Pest helpers with crmReadTools; REST comparison forgets the guards first so the earlier MCP token does not stay the current token"

requirements-completed: [MCP-05]

coverage:
  - id: D1
    description: "list_projects and get_project return exactly the REST ProjectResource keys and order, filter by name, client and status, and never an archived project or a project of an archived client"
    requirement: MCP-05
    verification: []
    human_judgment: true
    rationale: "Pest tests are written (CrmReadToolsTest) but run only after the merge into the HEAD branch in DDEV (worktree rule); no worktree run was possible"
  - id: D2
    description: "list_clients and get_client return exactly id and name, never an archived client, and carry no company number, invoice address or rate"
    requirement: MCP-05
    verification: []
    human_judgment: true
    rationale: "CrmReadToolsTest runs only after the merge in DDEV"
  - id: D3
    description: "list_tasks and get_task return exactly the REST TaskResource keys, filter by title, project (UUID or key) and status, page by 20, and hide archived tasks and tasks of archived projects"
    requirement: MCP-05
    verification: []
    human_judgment: true
    rationale: "CrmReadToolsTest runs only after the merge in DDEV"
  - id: D4
    description: "A knowledge-only token cannot see or call any CRM tool and a crm:read-only token cannot see or call a knowledge tool"
    requirement: MCP-05
    verification: []
    human_judgment: true
    rationale: "CrmReadToolsTest runs only after the merge in DDEV"

duration: 25min
completed: 2026-12-02
status: complete
---

# Phase 24 Plan 05: CRM read tools Summary

**Six crm:read MCP tools (clients, projects, tasks) that read through the REST lookup scopes, resolver and resources, so they return exactly the REST fields in the REST order and never an archived record**

## Performance

- **Duration:** about 25 min
- **Started:** 2026-12-02T09:00:00Z
- **Completed:** 2026-12-02T09:25:00Z
- **Tasks:** 3
- **Files modified:** 9 (8 created, 1 modified)

## Accomplishments
- `list_projects` / `get_project`: base `Project::query()->selectable()`, `ReferenceResolver::selectableProject()` and `ProjectResource`; filters name (diacritics ignored), client (UUID) and an MCP-only status; pages of 20, newest first
- `list_clients` / `get_client`: `Client::query()`, `selectableClient()` and `ClientResource` (id and name only)
- `list_tasks` / `get_task`: the REST task base, `projectId()` for the project filter (UUID or key, unknown narrows to nothing), `selectableTask()` and `TaskResource`
- `LookupPage` is the one paging and mapping helper; `CrmReadTools::CLASSES` lists the six tools
- 20 Pest cases in `CrmReadToolsTest` compare each tool with the REST answer of the same Admin and cover hidden records, filters, leak needles, paging and the two-way ability separation

## Task Commits

1. **Task 1: Tracer, list_projects and get_project** - `d4fa83b2` (feat)
2. **Task 2: list_clients and get_client** - `8c0e4dd0` (feat)
3. **Task 3: list_tasks and get_task** - `a58f587b` (feat)

**Plan metadata:** committed with this SUMMARY (docs: complete plan)

_Note: the TDD tasks 2 and 3 carry tests and implementation in one commit each, because the Pest run is only possible after the wave merge in DDEV (worktree rule), so no RED run could be observed in the worktree._

## Files Created/Modified
- `app/Mcp/Support/LookupPage.php` - paging, name filter and validated-argument helpers of the CRM list tools
- `app/Mcp/Tools/Crm/ListProjectsTool.php`, `GetProjectTool.php` - project tools
- `app/Mcp/Tools/Crm/ListClientsTool.php`, `GetClientTool.php` - client tools
- `app/Mcp/Tools/Crm/ListTasksTool.php`, `GetTaskTool.php` - task tools
- `app/Mcp/Tools/Crm/CrmReadTools.php` - registry with the six classes
- `tests/Feature/Mcp/CrmReadToolsTest.php` - REST parity and security tests

## Decisions Made
See key-decisions above. The page size comes from `kokpit.mcp.page_size`; no tool builds a query with `DB::table` and none removes a scope.

## Deviations from Plan

None - plan executed exactly as written (the two extra argument helpers in LookupPage are an addition, not a change of the R-24-05-1 contract).

## Issues Encountered

- The Pest verification of every task, the Pint style check and PHPStan could not run in the worktree (no vendor directory, and the project rule keeps tests and migrations for the HEAD branch after the merge). Only `php -l`, the plan greps and `scripts/check-sensitive.sh` ran, all clean. The first run of the targeted Pest file after the wave merge is the real verdict.
- Post-merge checks to expect: `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Mcp/CrmReadToolsTest.php tests/Feature/Api/LookupTest.php tests/Feature/Mcp/McpServerTest.php`, Pint and PHPStan. Assumptions the tests make that only a run can confirm: the MCP SDK does not validate arguments against the JSON schema (a non-UUID `client` and an invalid `status` reach the tool), `Task` fixtures start as status `planned`, and the REST comparison needs `Auth::forgetGuards()` between an MCP call and a REST call of the same test.

## Known Stubs

None.

## Threat Flags

None - the tools add no endpoint, no auth path and no schema; they read through existing scopes and resources.

## User Setup Required

None - no external service configuration required.

## Next Phase Readiness
- The crm:read registry is complete; `CrmWriteTools` (own ability) is untouched.
- The merge of wave 3 must run the targeted Pest files and the full gate in DDEV before the next wave builds on `LookupPage`.

## Self-Check: PASSED

- FOUND: app/Mcp/Support/LookupPage.php, the six tool files, tests/Feature/Mcp/CrmReadToolsTest.php
- FOUND commits: d4fa83b2, 8c0e4dd0, a58f587b (ancestors of HEAD)
- Plan greps (ProjectResource, selectable(), ApiAbility::CrmRead, AccentInsensitiveSearch::where( once, ClientResource, TaskResource, projectId( once, six ::class, at least 12 it( cases): all pass
- php -l clean on every touched PHP file; scripts/check-sensitive.sh clean

---
*Phase: 24-knowledge-center-mcp-server*
*Completed: 2026-12-02*
