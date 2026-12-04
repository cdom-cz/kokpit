---
phase: 24-knowledge-center-mcp-server
plan: 08
subsystem: api
tags: [mcp, laravel-mcp, incidents, knowledge, idempotency, secret-guard]

requires:
  - phase: 24-knowledge-center-mcp-server
    provides: KokpitTool, ToolErrors, ArticleReader, McpHttp, GetArticleTool (24-01, 24-02); ArticleWriteInput, IdempotentToolCall and the mcp activity source (24-04); tag-name resolution in ArticleWriteInput (24-06)
provides:
  - create_incident tool: an incident hub with metadata, client, project, tags and optional causes, timeline entries, actions and follow-ups in one transaction
  - add_incident_row, update_incident_row and remove_incident_row tools on top of the ChangeIncident* Actions
  - IncidentRows, the one MCP adapter of the four row Actions (rules, add, update, remove, read, render, rekey, visibleHub)
  - incident_rows in the structured content of get_article for an incident hub
  - IncidentWriteTools::CLASSES with four tools
affects: [24-09, 24-10]

actuals:
  tokens: 19800
  tasks: 3
  commits: 3
plan_head_before: 1a433946395d19300f9394cb28fd1d73bb4e6bda
plan_head_after: 2ca7d04a2b7b41fc5f146d12a7021bfe77514940

tech-stack:
  added: []
  patterns:
    - "One adapter class holds every call of the four row Actions, the acknowledge argument is a literal false"
    - "A row's field error is re-keyed with its list and index (causes.1.state) so the client can find the refused row"
    - "Hub resolved through ArticleReader::visible() plus a kind check; a row is read through the hub's own relation, so a row of another hub is not found"

key-files:
  created:
    - app/Mcp/Support/IncidentRows.php
    - app/Mcp/Tools/Knowledge/CreateIncidentTool.php
    - app/Mcp/Tools/Knowledge/AddIncidentRowTool.php
    - app/Mcp/Tools/Knowledge/UpdateIncidentRowTool.php
    - app/Mcp/Tools/Knowledge/RemoveIncidentRowTool.php
    - tests/Feature/Mcp/IncidentToolsTest.php
  modified:
    - app/Mcp/Tools/Knowledge/IncidentWriteTools.php
    - app/Mcp/Tools/Knowledge/GetArticleTool.php
    - tests/Arch/KnowledgeSeamTest.php

key-decisions:
  - "Instants in every answer are UTC with the +00:00 offset (Y-m-d\\TH:i:sP), so an answer can be sent back to a tool unchanged and passes the same date_format rule"
  - "severity, incident_status and the zone of create_incident are validated by IncidentDetails::from (Czech domain messages), not by an in: rule, so the error text is the panel's"
  - "Partial row rules use sometimes + required for required fields, so an update can omit a field but cannot send it null or empty; details, taken_at and status stay nullable (null clears details and taken_at, a null status keeps the stored one)"
  - "IncidentRows::visibleHub() added so the three row tools share one hub resolution (visible + kind incident)"

patterns-established:
  - "Tool tests seed existing rows through the row Actions with the Admin signed in, then call the tools with a token"

requirements-completed: [MCP-02, MCP-03, MCP-07]

coverage:
  - id: D1
    description: "create_incident creates a hub with metadata, client, project and tags through SaveArticle::createOfKind with the next INC number, a UTC-stored time and the zone, source mcp and the token id in the activity row, no title or system text logged"
    requirement: MCP-03
    verification: []
    human_judgment: true
    rationale: "IncidentToolsTest is written but runs only after the merge into the HEAD branch in DDEV (worktree rule); only php -l, greps, Pint --test and the sensitive-content check ran in the worktree"
  - id: D2
    description: "create_incident carries rows of all four lists in one transaction: a refused row (secret, field error) leaves no hub, no row, no activity row and no consumed number; a retry with the same idempotency_key creates nothing new"
    requirement: MCP-03
    verification: []
    human_judgment: true
    rationale: "IncidentToolsTest runs only after the merge in DDEV"
  - id: D3
    description: "get_article of a visible incident hub returns incident_rows beside the unchanged export, never a task id; other kinds gain no such key"
    requirement: MCP-02
    verification: []
    human_judgment: true
    rationale: "IncidentToolsTest runs only after the merge in DDEV"
  - id: D4
    description: "add, update and remove of a cause, timeline entry, action or follow-up on a visible hub through ChangeIncident*; update keeps omitted fields; every row text passes the guard without acknowledgment; hidden hubs, non-hubs and foreign or malformed row ids answer not found"
    requirement: MCP-03
    verification: []
    human_judgment: true
    rationale: "IncidentToolsTest runs only after the merge in DDEV"
  - id: D5
    description: "Every write logs with source mcp and the token id and holds no row text; remove_incident_row is annotated destructive"
    requirement: MCP-07
    verification: []
    human_judgment: true
    rationale: "IncidentToolsTest runs only after the merge in DDEV"

duration: 40min
completed: 2026-12-02
status: complete
---

# Phase 24 Plan 08: Incident tools Summary

**create_incident with its rows in one transaction, incident_rows in get_article, and add, update and remove of causes, timeline entries, actions and follow-ups, all as thin calls of SaveArticle::createOfKind and the panel's ChangeIncident* Actions.**

## Performance

- **Duration:** about 40 min
- **Tasks:** 3 of 3 (one tracer, two auto/TDD)
- **Files:** 6 created, 3 modified

## Accomplishments

- `create_incident` validates the metadata first (IncidentDetails::from, so a bad zone or severity consumes no number), then runs `createOfKind` and one `IncidentRows::add()` per row inside a single `DB::transaction()` wrapped by `IdempotentToolCall`. A row's field error is re-keyed with its list and index.
- `IncidentRows` is the only MCP code that calls the four row Actions; `acknowledge` is a literal false everywhere, so an unambiguous and an ambiguous finding both refuse the change and no argument can confirm one.
- `get_article` adds `incident_rows` (causes, timeline, actions, follow_ups with ids and values in the panel's order) only for kind incident; the text stays the Phase 23 export and a follow-up's task is never returned.
- `add_incident_row` (idempotency_key), `update_incident_row` (partial, null clears details and taken_at) and `remove_incident_row` (annotated destructive) resolve the hub through `ArticleReader::visible()` plus a kind check; a row is read through the hub's own relation, so a row of another hub, an unknown id and a non-UUID all answer not found.
- `tests/Feature/Mcp/IncidentToolsTest.php` holds 31 tests covering the behavior lists of all three tasks.

## Task Commits

1. Task 1 (tracer): create_incident with metadata, registry entry, first tests - `606b16b5`
2. Task 2: rows in create_incident (one transaction), IncidentRows, incident_rows in get_article - `fc217974`
3. Task 3: add, update and remove row tools, KnowledgeSeamTest review entry - `2ca7d04a`

## Verification

Run in the worktree (the only checks the project allows there): `php -l` clean on every touched file; all grep acceptance criteria as specified (createOfKind( 1, ArticleWriteInput::forCreate( 1, ApiAbility::KnowledgeWrite 1 in CreateIncidentTool, ChangeIncidentCauses 5 and ChangeIncidentFollowUps 5 in IncidentRows, `public static function rekey(` 1, `DB::transaction(` 1, IncidentRows::read( 1 in GetArticleTool, IncidentRows 9 in UpdateIncidentRowTool, IdempotentToolCall 2 in AddIncidentRowTool, `public function update(` 1, `::class` 4 in the registry, `^it(` 31); Pint `--test` (the main checkout's binary, no DB needed) passed on every touched file; `scripts/check-sensitive.sh` clean; lefthook pre-commit (sensitive-content, gitleaks) passed on each commit.

The tracer gate of Task 1 (re-run `<verify>` end to end before expanding) could not run the Pest part in the worktree; the greps and the lint were re-run, and the Pest file is the first thing to run after the wave merge.

Not run (rule: tests and migrations only after the merge into the HEAD branch, in DDEV): `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Mcp/IncidentToolsTest.php tests/Feature/Mcp/GetArticleToolTest.php tests/Feature/Mcp/McpServerTest.php tests/Feature/Knowledge/IncidentEntriesTest.php tests/Feature/Knowledge/IncidentHubSectionsTest.php tests/Feature/Knowledge/IncidentEntryGuardTest.php tests/Arch/KnowledgeSeamTest.php`, then PHPStan and the full suite. The first post-merge run is the verdict.

## Deviations from Plan

None in behavior. Implementation choices and one reviewed list change:

- `tests/Arch/KnowledgeSeamTest.php` was extended: `app/Mcp/Tools/Knowledge/CreateIncidentTool.php` is on the reviewed `redaction_no` list. The tool only reports the counter in its structured answer (like CreateArticleTool, GetArticleTool, UpdateArticleTool); it never writes it. No other new file names a guarded column.
- `IncidentRows::visibleHub()` and `IncidentRows::render()` were added to the adapter beside the methods the plan names, so the three row tools share one hub resolution and one row rendering.
- `remove()` uses a `switch` instead of a `match` over void calls, to avoid PHPStan's "result of void method is used".

## Issues Encountered

None in the worktree. Points to watch at the post-merge run:

- PHPStan on `IncidentRows` (the `match (true)` instanceof narrowing in `update()`, the generics of the relation `firstOrFail()` calls in `stored()`) and on the `rowsOf()` inline `@var`.
- Order of two rows created in one request relies on `created_at` then the time-ordered UUID (the panel's own order); a test that creates two causes in one call expects the order sent.
- The destructive-annotation test reads `annotations.destructiveHint` from tools/list; for add_incident_row it tolerates the key being absent.
- `date_format:Y-m-d\TH:i:sP` with an offset such as `+01:00` is the rule used already by update_article; a bare `Z` suffix is not asserted by any test.

## Known Stubs

None.

## Threat Flags

None. The new surface (four tools behind knowledge:write and the rows in get_article) is the one the plan's threat model covers (T-24-36 to T-24-40).

## Self-Check: PASSED

- FOUND: app/Mcp/Support/IncidentRows.php, app/Mcp/Tools/Knowledge/CreateIncidentTool.php, app/Mcp/Tools/Knowledge/AddIncidentRowTool.php, app/Mcp/Tools/Knowledge/UpdateIncidentRowTool.php, app/Mcp/Tools/Knowledge/RemoveIncidentRowTool.php, tests/Feature/Mcp/IncidentToolsTest.php
- FOUND commits: 606b16b5, fc217974, 2ca7d04a
