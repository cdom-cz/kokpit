---
phase: 24-knowledge-center-mcp-server
plan: 13
subsystem: mcp
tags: [mcp, incident, concurrency, row-lock, postgres, gap-closure]
status: complete

requires:
  - phase: 24-knowledge-center-mcp-server
    provides: IncidentRows adapter and update_incident_row tool (24-08), ArticleReader visibility base (24-01)
provides:
  - IncidentRows::update() that locks the visible hub, then reads and merges the stored row under that lock
  - sequential proofs that a hub hidden after resolution is not written
  - real-process proof that parallel changes of different fields of one row all survive
affects: [24-verification, mcp]

actuals:
  tokens: 8300
  tasks: 2
  commits: 2
plan_head_before: 14913f53e30ceb87901d02a1f7d8259c8c47085a
plan_head_after: b2290e9804f82d3fecdc00d25d5e8abd7703e2ac

tech-stack:
  added: []
  patterns:
    - "MCP partial update reads and merges under the same hub row lock the panel Actions take (hub first, then row)"
    - "Deterministic race test: the parent holds the row lock, workers queue behind it (pg_stat_activity), then the lock is released"

key-files:
  created:
    - tests/Concurrency/McpIncidentRowConcurrencyTest.php
    - tests/Concurrency/mcp-incident-row-worker.php
  modified:
    - app/Mcp/Support/IncidentRows.php
    - tests/Feature/Mcp/IncidentToolsTest.php

key-decisions:
  - "R-24-13-1: update() opens DB::transaction(), locks the hub via ArticleReader::base() narrowed to kind incident and the hub id with lockForUpdate(), reads the row from the locked hub, merges, calls the row Action with the locked hub"
  - "R-24-13-2: lock order stays hub then row, so no new deadlock pair with the panel Actions"

requirements-completed: [MCP-03]
---

# Phase 24 Plan 13: Incident row update under the hub lock Summary

`update_incident_row` now reads the stored row and merges the omitted fields inside one transaction that holds the hub row lock (taken through the MCP visibility base), closing review finding WR-03.

## Accomplishments

- **Task 1 (tracer, e5e71e15):** `IncidentRows::update()` wraps the read and the merge in `DB::transaction()`. The hub is locked with `ArticleReader::base()->where('knowledge_articles.kind', incident)->whereKey(...)->lockForUpdate()->first()`; null throws `ModelNotFoundException` (the tool answers the one not-found text). The stored row is read from the locked hub, merged exactly as before, and the row Action is called with the locked hub (it re-locks the held hub row and then the row, an inner savepoint). add(), remove(), read(), render(), rekey() and visibleHub() are unchanged. Two new feature tests prove that a hub turned sensitive, and a hub archived, after its resolution answers not found with the stored row and the `incident_entry_changed` activity unchanged. `IncidentToolsTest.php` grows from 31 to 33 cases.
- **Task 2 (b2290e98):** `McpIncidentRowConcurrencyTest.php` and `mcp-incident-row-worker.php`. In three rounds (cause: state and text; timeline entry: occurred_at and text; follow-up: status and title) the parent holds the hub row lock with a raw `select ... for update`, two real worker processes send `update_incident_row` through the HTTP kernel behind one barrier, the parent waits until two backends are seen waiting for a lock in `pg_stat_activity`, then commits. Assertions: both workers 200 and no error, both new values stored, two more audit rows for the row. A third case checks the worker refuses a non-`_test` database. Cleanup removes the Admin, token, hub, rows, versions (trigger idiom) and puts the incident counter back, and afterEach asserts nothing remains.

## Deviations from Plan

None - plan executed as written. Notes:

- The tracer feedback gate: the task's `<verify>` is automated-only (`php -l` and greps in the worktree), re-run and passing; the Pest runs are post-merge by project rule.
- The concurrency test creates the hub through `KnowledgeFixtures::incident()` (author = the test Admin) and the rows through the panel Actions; it takes one number of the real incident series and restores the counter in cleanup, like IncidentNumberConcurrencyTest.

## Verification (worktree)

- `php -l` clean on all four PHP files; Pint `--test` passes (main checkout binary); `scripts/check-sensitive.sh` clean; lefthook sensitive-content and gitleaks passed on both commits.
- Task greps: `lockForUpdate()` 1, `DB::transaction(` 1, `ArticleReader::base()` present in IncidentRows.php; `^it(` count 33; worker has `_test` guard and `update_incident_row`; concurrency test has `for update` and `pg_stat_activity`.
- NOT run (project rule, no DB in a worktree): Pest. Post-merge in DDEV, one process at a time, never `--parallel`: `tests/Feature/Mcp/IncidentToolsTest.php tests/Feature/Knowledge/IncidentEntriesTest.php tests/Arch/McpSeamTest.php`, then `tests/Concurrency/McpIncidentRowConcurrencyTest.php`, then the full gate, PHPStan and lint.

## Known Stubs

None.

## Threat Flags

None. T-24-56, T-24-57 and T-24-58 are mitigated as planned (read and merge under the hub lock; hub locked through the visibility base; hub-then-row lock order).

## Unverified

- The concurrency test has never been executed (needs the test database). Points most worth a look on first run: the `pg_stat_activity` filter (`query ILIKE '%knowledge_articles%' AND '%for update%'`, `wait_event_type = 'Lock'`) must match the workers' blocked lock statements, and the workers' MCP request must not be refused by the throttle or by the token abilities (read and write are granted).
- PHPStan not run (no worktree run by rule); the new code narrows with `instanceof` and adds no ignore or inline `@var`.

## Self-Check: PASSED

- FOUND: app/Mcp/Support/IncidentRows.php, tests/Feature/Mcp/IncidentToolsTest.php, tests/Concurrency/McpIncidentRowConcurrencyTest.php, tests/Concurrency/mcp-incident-row-worker.php
- FOUND commits: e5e71e15, b2290e98 (both ancestors of HEAD)
