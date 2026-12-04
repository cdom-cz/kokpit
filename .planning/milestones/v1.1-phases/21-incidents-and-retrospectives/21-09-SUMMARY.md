---
phase: 21-incidents-and-retrospectives
plan: 09
subsystem: knowledge
tags: [laravel, action, row-lock, idempotency, concurrency, tasks]

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "plan 21-04: incident_follow_ups with task_id, task_linked_at and the partial unique index on task_id; plan 21-01: KnowledgeFixtures::incident()"
provides:
  - "CreateTaskFromFollowUp::handle(): one-press, idempotent creation of a Kokpit task from an incident follow-up"
  - "FollowUpTaskResult with created() and alreadyLinked()"
  - "activity event follow_up_task_created on the incident hub (ids only)"
  - "process-based proof that parallel presses create one task"
affects: [21-13]

actuals:
  tokens: 14000
  tasks: 2
  commits: 2

tech-stack:
  added: []
  patterns:
    - "hub row lock then follow-up row lock then CreateTask's own lock order; the loser of a race re-reads task_id under the lock and returns alreadyLinked"
    - "plain text from a dialog turned into escaped paragraphs and cleaned again by RichText inside CreateTask"

key-files:
  created:
    - app/Domain/Knowledge/Actions/CreateTaskFromFollowUp.php
    - app/Domain/Knowledge/Actions/FollowUpTaskResult.php
    - tests/Feature/Knowledge/IncidentFollowUpTaskTest.php
    - tests/Concurrency/followup-task-worker.php
    - tests/Concurrency/FollowUpTaskConcurrencyTest.php
  modified: []

key-decisions:
  - "Followed rulings R-21-09-1 to R-21-09-4 as written"
  - "The project is resolved before the transaction (selectable and open), so a refused project creates no task and takes no lock"
  - "Title over 255 characters and NUL bytes in title or description are field errors before any lock (Rule 2 hardening, no schema change)"

requirements-completed: [INC-05]

duration: 25min
completed: 2026-11-28
status: complete
plan_head_before: e3422834fe58cb87d9a9cb8fae51eee59f3f70bb
plan_head_after: 42ac855fc3b716b4fc2ec1466aae7e9538834039
commits: 2
---

# Phase 21 Plan 09: Follow-up to Task Summary

**One Action turns an incident follow-up into a Kokpit task exactly once, under the hub and follow-up row locks, copying only the dialog texts and storing a plain link.**

## Accomplishments

- `CreateTaskFromFollowUp::handle(actor, hub, followUpId, projectId, title, description, dueDate)` authorises `update` on the hub, resolves the project through `selectable()->open()`, then in one transaction locks the hub through the kind-incident scoped query (archived or non-incident is a ModelNotFoundException) and the follow-up row re-read by `incident_id`. A set `task_id` returns `alreadyLinked` (archived tasks read withTrashed); otherwise `CreateTask` runs inside the same transaction, `task_id` and `task_linked_at` are written with `forceFill`, and one content-free `follow_up_task_created` activity row is written on the hub.
- PD-3: the Action passes only the dialog texts. The description is plain text split on blank lines into escaped `<p>` paragraphs with `<br>` for single breaks; CreateTask cleans it again through RichText. The Action file never mentions the incident reference (guard grep prints 0).
- `FollowUpTaskResult` is final readonly with `created(Task)` and `alreadyLinked(Task)`.
- Feature test (13 cases) covers copy, link, history row properties, escaping, decoupling after a task update, second press, PD-3 including a Partner reading the task and the partner task page, the D-14 hard delete and recreate, an archived task staying linked, Done/archived/unknown project, foreign and forged follow-up ids, archived and non-incident hub, a Partner, and blank title / bad date.
- `followup-task-worker.php` copies the knowledge-save-worker contract (`_test` database guard, Admin sign-in, start barrier, one JSON line with exception class names only). `FollowUpTaskConcurrencyTest` (no refresh trait) runs four workers at once and asserts one task, one `created`, three `alreadyLinked`, one shared task id, the link and one activity row; a second scenario deletes the task row and shows four more presses create exactly one new task. Cleanup follows the KnowledgeSaveConcurrencyTest discipline.

## Task Commits

1. **Task 1: Tracer - follow-up becomes one task with copied texts and a plain link** - `663f642` (feat)
2. **Task 2: Parallel presses create one task, a deleted task can be recreated, invalid presses are refused** - `42ac855` (test)

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 2 - Missing critical functionality] Input guards the plan did not list**
- **Found during:** Task 1
- **Issue:** A NUL byte in the title or description would reach PostgreSQL and fail as a driver error; a title over the follow-up limit would be refused only by the database.
- **Fix:** Field errors on `title` and `description` (`knowledge.errors.nul_character`) and on `title` (`knowledge.incident_entries.errors.title_too_long`) before any lock. A non-string, non-null description is a `description` field error.
- **Files modified:** app/Domain/Knowledge/Actions/CreateTaskFromFollowUp.php
- **Commit:** 663f642

Otherwise none - the plan was executed as written. The Action needed no change in Task 2.

## Issues Encountered

The worktree has no vendor directory and, per the project rules, no migration or DB-backed test runs here. Only `php -l`, the plan greps (`lockForUpdate` 2, incident-reference word 0, `CreateTask::class` present, `_test` guard present, worker call present, `forceDelete` 1) and `scripts/check-sensitive.sh` were run, all passing. The tracer gate was therefore verified statically only. Deferred to the orchestrator after the wave-2 merge and migration: `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/IncidentFollowUpTaskTest.php`, then alone `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Concurrency/FollowUpTaskConcurrencyTest.php`. Assertions I could not run and that deserve first attention if red: the exact sanitised HTML of the two-paragraph description, the `<br` start of the line-break case, the partner task page text, and the cleanup of tasks and activity rows in the concurrency test.

## Known Stubs

None.

## Threat Flags

None. The surface is exactly the plan's threat model (T-21-27 to T-21-30).

## Self-Check: PASSED

- FOUND: all five created files on disk
- FOUND: both task commits in the branch history
- Not run here by design: Pest (post-merge)
