---
phase: 24-knowledge-center-mcp-server
plan: 07
subsystem: api
tags: [mcp, laravel-mcp, tasks, crm-write, idempotency, plain-text]

requires:
  - phase: 24-knowledge-center-mcp-server
    provides: KokpitTool, ToolErrors, McpHttp (24-01); CrmWriteTools registry (24-02); IdempotentToolCall and the mcp activity source (24-04); task lookup tools (24-05)
provides:
  - create_task, update_task and add_task_comment tools behind crm:write, each a thin call of CreateTask, UpdateTask and AddTaskComment as the token's Admin
  - PlainTextToHtml, the plain-text to escaped-paragraphs converter for MCP text arguments
  - CrmWriteTools::CLASSES with the three task tools
affects: [24-06, 24-08, 24-09, 24-10]

actuals:
  tokens: 14000
  tasks: 3
  commits: 3
plan_head_before: 037ffdb1d14ebd805ee3377865f5222829611395
plan_head_after: 2853ab487e673d47f9356d6c021e4b69708ac178

tech-stack:
  added: []
  patterns:
    - "Plain text in, escaped paragraphs out (PlainTextToHtml), then the Action's own RichText cleaning: two layers"
    - "update_task validates only the FIELDS allowlist, so unknown keys never reach the Action (mass-assignment guard)"
    - "Literal flags (internal: true, escalation: false) instead of arguments for a safety property"

key-files:
  created:
    - app/Mcp/Support/PlainTextToHtml.php
    - app/Mcp/Tools/Crm/CreateTaskTool.php
    - app/Mcp/Tools/Crm/UpdateTaskTool.php
    - app/Mcp/Tools/Crm/AddTaskCommentTool.php
    - tests/Feature/Mcp/TaskWriteToolsTest.php
  modified:
    - app/Mcp/Tools/Crm/CrmWriteTools.php

key-decisions:
  - "create_task passes every TaskData key to CreateTask with null for 'not given', so the data array has a precise shape for PHPStan and the Action's defaults still apply"
  - "update_task builds its data from FIELDS present in the validated input and types it with one @var shape, because absent and null differ (null clears a date or the description)"
  - "The comment result reports internal as a literal true and created_at through toIso8601ZuluString (UTC)"

patterns-established:
  - "Tool tests prefix their global Pest helpers with taskWriteTools; the activity rows are read raw from activity_log"

requirements-completed: [MCP-06, MCP-07]

coverage:
  - id: D1
    description: "create_task creates a task by project key or UUID through CreateTask with gap-free references, escaped plain-text description, subtask support and idempotent retries"
    requirement: MCP-06
    verification: []
    human_judgment: true
    rationale: "TaskWriteToolsTest is written but runs only after the merge into the HEAD branch in DDEV (worktree rule); only php -l, greps and the sensitive-content check ran in the worktree"
  - id: D2
    description: "update_task changes only the sent allowlisted keys, cannot reach prices, estimate, internal note or board flag, and notifies the Partner side as the panel does"
    requirement: MCP-06
    verification: []
    human_judgment: true
    rationale: "TaskWriteToolsTest runs only after the merge in DDEV"
  - id: D3
    description: "add_task_comment writes an always internal, non-escalation comment, invisible to and silent for a Partner, never logged, once per idempotency key"
    requirement: MCP-06
    verification: []
    human_judgment: true
    rationale: "TaskWriteToolsTest runs only after the merge in DDEV"
  - id: D4
    description: "Task create and update activity rows carry source mcp and the token id and hold no description or comment text"
    requirement: MCP-07
    verification: []
    human_judgment: true
    rationale: "TaskWriteToolsTest runs only after the merge in DDEV"

duration: 25min
completed: 2026-12-02
status: complete
---

# Phase 24 Plan 07: Task write tools Summary

**create_task, update_task and add_task_comment behind crm:write, each a thin call of the panel's CreateTask, UpdateTask and AddTaskComment as the token's Admin, with plain-text input escaped by a new PlainTextToHtml converter.**

## Performance

- **Duration:** about 25 min
- **Tasks:** 3 of 3 (one tracer, two auto/TDD)
- **Files:** 5 created, 1 modified

## Accomplishments

- `create_task` resolves the project by key or UUID, optionally a parent task for a subtask, converts the description from plain text, and wraps CreateTask in `IdempotentToolCall` so a retry with the same key returns the first task and uses no second number.
- `update_task` validates only the nine keys of `FIELDS`, so prices, estimate, internal note and the board flag are dropped before the Action; absent keys keep their stored value and `null` clears dates and the description.
- `add_task_comment` calls AddTaskComment with `internal: true, escalation: false` as literals; there is no argument that reaches them. Retries with the same key write one comment.
- `PlainTextToHtml::convert()` escapes every character, splits paragraphs on empty lines, turns single line breaks into `<br>`, renders no Markdown.
- `tests/Feature/Mcp/TaskWriteToolsTest.php` holds 22 tests covering the behavior lists of all three tasks.

## Task Commits

1. Task 1 (tracer): create_task, PlainTextToHtml, registry entry, first tests - `dd2c0350`
2. Task 2: update_task with the field allowlist and tests - `2c6dd51d`
3. Task 3: add_task_comment, tools-list tests - `2853ab48`

## Verification

Run in the worktree (the only checks the project allows there): `php -l` clean on every touched file, all grep acceptance criteria as specified (CreateTask::class 1, ApiAbility::CrmWrite 1, htmlspecialchars( 1, TaskResource 2, UpdateTask::class 1, billing identifiers 0, `internal: true, escalation: false` 1, IdempotentToolCall 3, `^it(` 22), `scripts/check-sensitive.sh` clean, lefthook pre-commit (sensitive-content, gitleaks) passed on each commit.

Not run (rule: tests and migrations only after the merge into the HEAD branch, in DDEV): `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Mcp/TaskWriteToolsTest.php tests/Feature/Tasks/TaskUpdateTest.php tests/Feature/Tasks/TaskCommentsTest.php tests/Feature/Tasks/PartnerTaskCommentsTest.php tests/Arch/KnowledgeSeamTest.php`, then Pint and PHPStan. The first post-merge run is the verdict.

## Deviations from Plan

None - plan executed exactly as written. The `@var` shape annotation on the update data and the all-keys-present create data are implementation choices for static typing, not deviations from the contracts.

## Issues Encountered

None in the worktree. Points to watch at the post-merge run: PHPStan on the `@var` array shape in UpdateTaskTool and on the create data array; exact sanitiser output of escaped text (tests assert on `&lt;` entities and the paragraph count, not on the full string).

## Known Stubs

None.

## Threat Flags

None. The new surface (three tools behind crm:write) is the one the plan's threat model covers (T-24-31 to T-24-35).

## Self-Check: PASSED

- FOUND: app/Mcp/Support/PlainTextToHtml.php, app/Mcp/Tools/Crm/CreateTaskTool.php, app/Mcp/Tools/Crm/UpdateTaskTool.php, app/Mcp/Tools/Crm/AddTaskCommentTool.php, tests/Feature/Mcp/TaskWriteToolsTest.php
- FOUND commits: dd2c0350, 2c6dd51d, 2853ab48
