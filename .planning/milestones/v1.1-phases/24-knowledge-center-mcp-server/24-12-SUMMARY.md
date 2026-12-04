---
phase: 24-knowledge-center-mcp-server
plan: 12
subsystem: api
tags: [mcp, idempotency, transaction, concurrency, gap-closure, wr-01]
status: complete

requires:
  - phase: 24-knowledge-center-mcp-server
    provides: IdempotentToolCall, IdempotencyStore, the six idempotent create tools, McpIdempotencyConcurrencyTest (plans 24-01 to 24-10)
provides:
  - IdempotentToolCall::run() runs the guarded work and the completion of the claim in one DB transaction
  - IdempotencyStore::complete() returns bool (claim still owned)
  - tests/Feature/Mcp/IdempotentToolCallTest.php (9 cases)
  - tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php and mcp-idempotency-takeover-worker.php (real-process stale-lock takeover proof)
affects: [phase-24-gate, verify-work]

actuals:
  tokens: 11000
  tasks: 3
  commits: 3
plan_head_before: 14913f53e30ceb87901d02a1f7d8259c8c47085a
plan_head_after: 838b72beabbfff7dbb9fe6668edf6850f5277fa6

tech-stack:
  added: []
  patterns:
    - "Work and claim completion in one transaction; a false complete() throws inside it and rolls the work back"
    - "A deterministic slow call: the parent holds the board advisory lock while a retry takes the claim over"

key-files:
  created:
    - tests/Feature/Mcp/IdempotentToolCallTest.php
    - tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php
    - tests/Concurrency/mcp-idempotency-takeover-worker.php
  modified:
    - app/Mcp/Support/IdempotentToolCall.php
    - app/Domain/Api/Idempotency/IdempotencyStore.php

key-decisions:
  - "R-24-12-1: IdempotencyStore::complete() returns true only when it updated exactly one owned row; release() unchanged in code"
  - "R-24-12-2: claimed path = DB::transaction(work, complete); a false complete() throws the existing Czech in-progress refusal; any throwable releases the key through a guarded release whose own failure is reported"
  - "R-24-12-3: the class comment states the exact guarantee and its limits; the overclaiming sentence is gone"

patterns-established:
  - "Idempotent MCP create: the claim insert stays outside the transaction, the claim completion is inside it"

requirements-completed: [MCP-03, MCP-06]

duration: 25min
completed: 2026-12-02
---

# Phase 24 Plan 12: Exactly-once MCP creates (WR-01) Summary

**An idempotent MCP create now commits its database writes and its stored result in one transaction, so a crash, a late throwable or a stale-lock takeover can no longer produce a duplicate entity.**

## What changed

- `IdempotencyStore::complete()` returns `bool`: true when the owned row was updated, false when the claim was completed or taken over meanwhile. The REST middleware ignores the answer. `release()` is unchanged in code; its docblock now says a completed claim is never released.
- `IdempotentToolCall::run()` (claimed path): `DB::transaction()` runs the work, encodes the result as before, calls `complete()`, and on false throws the existing `mcp.errors.idempotency_in_progress` ValidationException, which rolls the work back. Around it a catch of any Throwable calls `release()` in its own try (a failing release goes to `report()`) and rethrows the original throwable. The claim, replay, mismatch, in-progress, no-key, no-token and `$row === null` paths are unchanged. No new lang key.
- The class comment states what holds (work and stored result commit together or not at all, across throwables, crashes and takeovers; a completed key is never released) and what does not (effects outside the database before the commit, a call without a key, a call without a personal access token, the REST middleware).
- Effects outside the database reached by the six create closures: none (no file, mail or network call in the Actions they call; the image-storing Actions are not on these paths). Task notifications are queued after commit (`afterCommit()` in TaskNotification, `after_commit` in config/queue.php), so a rolled-back call sends none.

## Tests

- `tests/Feature/Mcp/IdempotentToolCallTest.php` (9 top-level cases): precondition (real PersonalAccessToken, claim row carries its id), write-then-throw rolls back and frees the key, retry runs once and the third call replays (closure counter stays at 1), no-key path has no transaction wrapper and no key row, keyed work has its own transaction level, lost claim rolls back and answers the in-progress refusal and leaves the takeover's claim, store failure while storing rolls back and frees the key, a completed claim is never released (store level), a failing release is reported and the original error surfaces.
- `tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php` with `mcp-idempotency-takeover-worker.php`: the parent holds `TaskBoard::LOCK_KEY` so worker A (stale lock 1 s) stays in flight; B starts 3 s after A is seen waiting, takes the claim over and waits too; the parent commits; exactly one of A and B succeeds, the other answers the in-progress refusal, exactly one task exists, the key row is completed with a body naming that task, a third worker replays the same task id, and the project's number sequence advanced by exactly one. The header comment states that on the code before this plan the same run leaves two tasks. A second case proves the worker refuses a database whose name does not end in `_test`.

## Owner decision: REST crash window (recorded)

- Decision: `accept-rest-window`
- accepted_by: the user, in chat
- accepted_at: 2026-12-02
- Reason: the fix covers /mcp only, and the REST crash window stays as it is.

`app/Http/Middleware/EnsureIdempotency.php` is unchanged (`git diff 849653f4` on it is empty). The REST middleware keeps its crash window: its request work commits before the claim is completed in a separate statement.

## Deviations from Plan

None - the plan was executed as written. Notes:

- The feature tests for Task 2 were written together with Task 1's file and committed with the Task 1 commit (one test file, one commit); Task 2's commit holds the class comment. The Task 1 and Task 2 acceptance greps pass.
- The takeover test counts waiting backends with `wait_event = 'advisory'` in addition to `wait_event_type = 'Lock'`, so an unrelated row-lock wait cannot satisfy the poll.
- The plan-head ledger file could not be written (git-dir expansion refused by the sandbox); `plan_head_before` is the dispatch base commit 14913f53, and `commits: 3` is the measured `rev-list --count` of the three code commits (the SUMMARY commit follows).

## Known Stubs

None.

## Threat Flags

None - no new network endpoint, auth path or schema change; T-24-52 and T-24-53 are mitigated, T-24-54, T-24-55 and T-24-SC accepted as planned.

## Unverified in this worktree (post-merge, DDEV)

Per the project rules nothing was run through Pest, PHPStan or the database here. Verified: `php -l` on every touched file, Pint `--test` (passed), `scripts/check-sensitive.sh` (clean), lefthook hooks (sensitive-content, gitleaks), the greps of all three tasks, REST middleware unchanged. To run after the merge, one process at a time, never `--parallel`:

1. `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Mcp tests/Feature/Api/IdempotencyTest.php tests/Arch/McpSeamTest.php`
2. `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php tests/Concurrency/McpIdempotencyConcurrencyTest.php tests/Concurrency/IdempotencyConcurrencyTest.php`
3. the full gate, `ddev composer stan`, `ddev composer lint`.

Risk worth watching in the first run: PHPStan on the closure return type and on the anonymous store subclasses in the feature test; the takeover test's timing (3 s hold, 60 s poll timeouts).

## Self-Check: PASSED

- FOUND: app/Mcp/Support/IdempotentToolCall.php, app/Domain/Api/Idempotency/IdempotencyStore.php, tests/Feature/Mcp/IdempotentToolCallTest.php, tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php, tests/Concurrency/mcp-idempotency-takeover-worker.php
- FOUND commits: 20e0cd35, 1f030233, 838b72be
