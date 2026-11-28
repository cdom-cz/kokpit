---
phase: 21-incidents-and-retrospectives
plan: 08
subsystem: knowledge
tags: [laravel, actions, secret-guard, activity-log, row-lock, idor]

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "plan 21-04 incident entry tables and models (causes, timeline, actions, follow-ups), plan 21-01 incident hub columns and KnowledgeFixtures::incident(), plan 21-03 knowledge.incident_entries language keys"
provides:
  - "ChangeIncidentCauses, ChangeIncidentTimeline, ChangeIncidentActions, ChangeIncidentFollowUps: add, update and remove of the post-mortem rows under the hub lock"
  - "ChangesIncidentEntries trait: hub lock, IDOR-safe row lock, one-call acknowledgment, content-free activity, write-failure mapping"
  - "IncidentEntryGuard (check, hash) and IncidentEntryGuardRefused: PD-1 secret guard on row texts"
  - "IncidentEntryText: clean(), time(), day() input helper"
affects: [21-09, 21-10, 21-11, 21-14]

actuals:
  tokens: 33000
  tasks: 3
  commits: 3

tech-stack:
  added: []
  patterns:
    - "one shared Action trait holds the fixed change order; each Action only cleans its own inputs"
    - "row change detected with Eloquent getDirty after forceFill, so an unchanged call writes, scans and logs nothing"
    - "row lookup restricted by incident_id under lockForUpdate, a foreign or non-UUID id is a field error on entry"

key-files:
  created:
    - app/Domain/Knowledge/Actions/IncidentEntryText.php
    - app/Domain/Knowledge/Actions/IncidentEntryGuard.php
    - app/Domain/Knowledge/Exceptions/IncidentEntryGuardRefused.php
    - app/Domain/Knowledge/Actions/Concerns/ChangesIncidentEntries.php
    - app/Domain/Knowledge/Actions/ChangeIncidentCauses.php
    - app/Domain/Knowledge/Actions/ChangeIncidentTimeline.php
    - app/Domain/Knowledge/Actions/ChangeIncidentActions.php
    - app/Domain/Knowledge/Actions/ChangeIncidentFollowUps.php
    - tests/Feature/Knowledge/IncidentEntriesTest.php
    - tests/Feature/Knowledge/IncidentEntryGuardTest.php
  modified: []

key-decisions:
  - "Followed rulings R-21-08-1 to R-21-08-6 as written; signatures follow the plan (acknowledge is the last argument, follow-up status defaults to open on add)"
  - "A changed row is detected with forceFill plus getDirty on the locked row instead of hand-written comparisons, so casts (enums, instants, dates) compare as stored"
  - "IncidentEntryText::clean() and time() carry conditional return types, so a required value is typed non-null for static analysis"

requirements-completed: [INC-02]

duration: 40min
completed: 2026-11-28
status: complete
plan_head_before: e3422834fe58cb87d9a9cb8fae51eee59f3f70bb
plan_head_after: 8bd27933fdd0d395316883d47ba36ffe7a4634bc
commits: 3
---

# Phase 21 Plan 08: Incident Entry Write Path Summary

**Four Actions add, change and remove the causes, timeline entries, actions taken and follow-ups of an incident in place under the hub row lock, with a secret guard on every new or changed text and one content-free activity row per change.**

## Performance

- **Duration:** about 40 min
- **Completed:** 2026-11-28
- **Tasks:** 3
- **Files created:** 10

## Accomplishments

- `ChangesIncidentEntries` fixes the order of every change: authorise `update` on the hub, clean the inputs, then in one transaction lock the hub through the kind-incident scoped query (an archived hub or a hub of another kind is a ModelNotFoundException), lock the row restricted by `incident_id` (a foreign, unknown or non-UUID id is a field error on `entry`), return unchanged with no scan, write or activity when `getDirty()` is empty, scan only the changed text fields, write by `forceFill`, record an acknowledgment and write one activity row. A PDOException leaves as ArticleWriteFailed with the SQLSTATE only.
- Activity rows on the hub are `incident_entry_added`, `incident_entry_changed` and `incident_entry_removed`, with properties `entry` and `entry_id` only. An acknowledgment adds `secret_acknowledged` with `rules`, `entry` and `entry_id` and sets `sensitive` on the locked hub. No hub version, edit time, title or body is touched.
- `IncidentEntryGuard` (in Actions, so the Guard-namespace property rule of the arch test is not engaged) scans each non-empty field with SecretScanner: a Blocking finding refuses whatever the acknowledgment, an Ambiguous one refuses without it. `IncidentEntryGuardRefused` holds only `findings` (rule and line per field) and the sha256 `textHash`, bound to the refused field values by `IncidentEntryGuard::hash()`.
- `ChangeIncidentFollowUps` never writes the task link or its moment and removing a follow-up keeps the task. Status is open, done or cancelled (open on add by default), title max 255, details max 5000 and nullable, due date a real `Y-m-d` day.
- Tests: `IncidentEntriesTest` (causes, timeline, actions, follow-ups, IDOR, archived hub, Partner, field errors, no-op) and `IncidentEntryGuardTest` (Blocking shapes with and without acknowledgment, one-call acknowledgment for each row type, field keys, changed-field-only scanning, hash).

## Task Commits

1. **Task 1: Tracer - cause add, change and remove under the hub lock** - `f930cd27` (feat)
2. **Task 2: Timeline, actions and follow-ups on the same path** - `4ddb52d3` (feat)
3. **Task 3: Secret guard tests for row texts** - `8bd27933` (test)

## Files Created/Modified

- `app/Domain/Knowledge/Actions/Concerns/ChangesIncidentEntries.php` - shared hub lock, row lock, acknowledgment, activity and transaction mapping
- `app/Domain/Knowledge/Actions/IncidentEntryText.php`, `IncidentEntryGuard.php`, `app/Domain/Knowledge/Exceptions/IncidentEntryGuardRefused.php` - input helper, guard and refusal
- `app/Domain/Knowledge/Actions/ChangeIncidentCauses.php`, `ChangeIncidentTimeline.php`, `ChangeIncidentActions.php`, `ChangeIncidentFollowUps.php` - the four Actions
- `tests/Feature/Knowledge/IncidentEntriesTest.php`, `IncidentEntryGuardTest.php` - feature tests

## Decisions Made

None beyond the plan: rulings R-21-08-1 to R-21-08-6 were implemented as pinned. Small choices inside them: the Actions authorise before they clean inputs and the trait authorises again on the locked hub; a non-string value of an optional text field falls back to the `text_required` message; a follow-up status error is keyed `status` with the `state_invalid` message.

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 3 - Blocking] 8-digit number in a test tripped the sensitive-content checker**
- **Found during:** Task 2 (pre-commit check)
- **Issue:** A numeric test input of eight digits was flagged as a company ID by `scripts/check-sensitive.sh`.
- **Fix:** Replaced it with a boolean input of the same intent (a non-string, non-date value).
- **Files modified:** tests/Feature/Knowledge/IncidentEntriesTest.php
- **Commit:** 4ddb52d3

Otherwise none - plan executed as written.

## Issues Encountered

The worktree has no vendor directory, and per the project rules no migration or DB-backed test may run here. Only `php -l`, the plan greps and `scripts/check-sensitive.sh` were run (all pass). The Pest commands of the three tasks are deferred to the orchestrator after the wave-2 merge and migration: `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/IncidentEntriesTest.php tests/Feature/Knowledge/IncidentEntryGuardTest.php tests/Arch/KnowledgeSeamTest.php` (never `--parallel`). The tracer gate was therefore verified at the static level only.

Points the first real run should look at, because they could not be exercised here: the `getDirty()` equality of the datetime and date casts against values read back from PostgreSQL (the code relies on Eloquent's date-attribute comparison), and the expected rule keys of the runtime secret fixtures in the guard test (taken from the existing SaveArticleTest usage).

## Known Stubs

None.

## Threat Flags

None. The surface added is exactly the one in the plan's threat model (T-21-22 to T-21-26): foreign row ids, unscanned texts, content in logs, Partner calls and archived hubs are all covered by the code and the tests above.

## User Setup Required

None - no external service configuration required.

## Next Phase Readiness

- Plan 21-11 (row relation managers) can call the four Actions; the guard refusal carries `findings` and `textHash` for the acknowledge-and-resubmit flow.
- Plans 21-07 and 21-09 take the same hub row lock first, so they serialise with these Actions in one lock order.
- Until wave 2 is merged and migrated, the new feature tests are unrun.

## Self-Check: PASSED

- FOUND: all ten created files on disk
- FOUND: commits `f930cd27`, `4ddb52d3` and `8bd27933` in the branch history
- Acceptance greps: `lockForUpdate` 2, `'incident_id'` 2, `'reason' =>` 0 in the trait, `'task_id'` 0 in ChangeIncidentFollowUps, `use ChangesIncidentEntries;` in all four Actions, no file in Guard/ named IncidentEntryGuard
- Not run here by design: Pest and static analysis (post-merge)

---
*Phase: 21-incidents-and-retrospectives*
*Completed: 2026-11-28*
