---
phase: 24-knowledge-center-mcp-server
plan: 15
subsystem: mcp
tags: [mcp, tasks, optimistic-concurrency, fingerprint, gap-closure]
requires:
  - phase: 24-knowledge-center-mcp-server
    provides: update_task, get_task, PlainTextToHtml (plans 24-05, 24-07), the canary audit edited by 24-11
provides:
  - update_task description writes guarded by the panel's UpdateTaskDescription fingerprint, in one transaction with UpdateTask
  - get_task answering the plain-text description and description_fingerprint
  - App\Mcp\Support\PlainTextFromHtml
affects: []
tech-stack:
  added: []
  patterns: [one stored-text fingerprint shared by the Partner editor and the MCP client, re-keyed field error for a stale guard]
key-files:
  created:
    - app/Mcp/Support/PlainTextFromHtml.php
    - tests/Unit/Mcp/PlainTextFromHtmlTest.php
  modified:
    - app/Mcp/Tools/Crm/UpdateTaskTool.php
    - app/Mcp/Tools/Crm/GetTaskTool.php
    - lang/cs/mcp.php
    - tests/Feature/Mcp/TaskWriteToolsTest.php
    - tests/Feature/Mcp/CrmReadToolsTest.php
    - .planning/REQUIREMENTS.md
key-decisions:
  - "Owner decision expose-text (answered by the user in chat on 2026-12-02): get_task returns the description as plain text plus description_fingerprint; update_task requires description_based_on with every description change"
  - "Overturned: PD-24-12 (blind description replace), and PD-24-11 plus the no-new-projection clause of D-23, for get_task only; list_tasks and every other CRM read keep the REST fields"
  - "R-24-15-2: UpdateTask first (board lock, then row), then UpdateTaskDescription, in one DB::transaction; the stale description error is re-keyed to description_based_on"
  - "Rejected: fingerprint-only (client replaces text it never saw), append-only (description could no longer be replaced or cleared), keeping the blind replace with a warning, description changes as comments, a guard inside UpdateTask itself"
status: complete
completed: 2026-12-02
commits: 2
plan_head_before: e479dc7b209d0537db5d59a33848f155786a6974
plan_head_after: 7e300ee70bb00b05263401b30219b9fdb6c324e2
actuals:
  tokens: 14000
  tasks: 2
  commits: 2
---

# Phase 24 Plan 15: Guarded task description writes over MCP Summary

update_task can no longer overwrite a task description that changed after the client read it: the description goes only through the panel's fingerprint-guarded UpdateTaskDescription, and get_task hands the client the plain-text description and the fingerprint to base its change on (review finding WR-04).

## Accomplishments

- **update_task** takes a new `description_based_on` (rules `sometimes|string|regex:/\A[0-9a-f]{64}\z/`). A `description` key (text or null) without it is a Czech field error before any write. `description` no longer reaches UpdateTask; in one `DB::transaction()` UpdateTask runs first with the remaining keys (skipped when only a description was sent), then `UpdateTaskDescription::handle()` on the already held row. A stale-fingerprint ValidationException whose messages equal the Action's `description_stale` text is re-thrown keyed `description_based_on` with `mcp.errors.task_description_stale`; every other exception passes unchanged and the transaction rolls back every change of the call. A call with no `description` behaves as before.
- **get_task** answers the REST task fields in REST order, then `description` (`PlainTextFromHtml::convert()` of the stored description, empty when none) and `description_fingerprint` (`UpdateTaskDescription::fingerprint()`). list_tasks and the other CRM reads are unchanged; the English tool description lists exactly the returned fields.
- **PlainTextFromHtml** (pure PHP, R-24-15-4): breaks, list items and block ends become newlines, then `strip_tags`, then entity decoding (escaped markup stays visible text), trailing spaces removed, blank-line runs collapsed, trimmed. Round trip with PlainTextToHtml gives the text with paragraphs separated by one blank line.
- **lang/cs/mcp.php**: `task_description_stale` and `task_description_based_on_required` (Czech, no value named).
- **REQUIREMENTS.md** MCP-05 now says get_task also returns the description as plain text and its fingerprint (owner decision on review WR-04).
- **Tests**: TaskWriteToolsTest 22 to 26 cases (read-then-write, stale with whole-call rollback of title and status, missing and malformed fingerprint, null clears and no fingerprint without a description, one `description_changed` row with source mcp and token id and no text and no notification); the existing description and activity cases now send the fingerprint. CrmReadToolsTest: get_task parity extended to the two extra keys, an empty-description case, the leak case split (list tools and get_project still never carry the description; get_task carries plain text but no date or billing value). New tests/Unit/Mcp/PlainTextFromHtmlTest.php (8 cases).

## Task Commits

1. Task 1 (tracer): `77c8d583` fix(mcp): guard update_task description writes with a fingerprint
2. Task 2: `7e300ee7` feat(mcp): return the task description as plain text from get_task

## Deviations from Plan

None - plan executed as written. Notes:
- The tracer feedback gate could not re-run `<verify>` end-to-end in the worktree (no Pest, no DB per project rules); only the worktree-mode checks ran. The post-merge Pest commands of both tasks are the real gate.
- Stale-case test uses the Admin as the interfering writer through UpdateTaskDescription (the plan allows "the same Action as the Admin"), not a Partner, because the Partner fixture could not be run in the worktree.
- tests/Support/PartnerMatrix.php was not changed (as planned); its `reason` text for get_task still says "without descriptions, dates or people" and is now stale prose only (not asserted on).
- tests/Audit/McpCanaryAuditTest.php not touched; the canary task fixtures there set no description, so the extra get_task fields add no needle hit. Unverified until the audit suite runs.

## Known Stubs

None.

## Threat Flags

None. The new data flow (description text to the AI client, T-24-62) is the one named in the plan's threat model.

## Verification status

Run in the worktree: `php -l` on every touched PHP file, Pint `--test` on every touched file (passed), the plan's grep acceptance checks, `scripts/check-sensitive.sh` (clean), lefthook sensitive-content and gitleaks on both commits, and a pure-PHP check of PlainTextFromHtml against the unit-test expectations (8 of 8 as expected).

Not run (post-merge, in DDEV, one process at a time, never `--parallel`): the Pest files of both tasks, `--testsuite=Audit`, the phase gate, `ddev composer stan`, `ddev composer lint`, `ddev composer check-licenses`.

## Self-Check: PASSED

- FOUND: app/Mcp/Support/PlainTextFromHtml.php, tests/Unit/Mcp/PlainTextFromHtmlTest.php
- FOUND commits: 77c8d583, 7e300ee7 (ancestors of HEAD)
