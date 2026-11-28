---
phase: 21-incidents-and-retrospectives
plan: 04
subsystem: database
tags: [postgres, laravel, eloquent, composite-fk, check-constraints, knowledge]

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "plan 21-01 (same wave) adds knowledge_articles_id_kind_unique UNIQUE (id, kind) and the incident columns that the composite kind FKs and the schema test rows rely on"
provides:
  - "incident_causes, incident_timeline_entries, incident_actions, incident_follow_ups tables bound to kind incident by composite FK (incident_id, incident_kind)"
  - "retrospective_time_overviews snapshot table bound to kind retrospective, with non-negative and sum CHECKs and no money column"
  - "CauseState and FollowUpStatus enums"
  - "IncidentCause, IncidentTimelineEntry, IncidentAction, IncidentFollowUp, RetrospectiveTimeOverview Partner-denying models"
affects: [21-05, 21-08, 21-09, 21-10, 21-11, 21-14]

actuals:
  tokens: 21000
  tasks: 2
  commits: 2

tech-stack:
  added: []
  patterns:
    - "composite (x_id, x_kind) foreign key to knowledge_articles (id, kind) with the kind fixed by a CHECK"
    - "task link with ON DELETE SET NULL plus a task_linked_at memory column and a partial unique index"

key-files:
  created:
    - database/migrations/2026_11_28_000200_create_incident_entry_and_time_overview_tables.php
    - app/Domain/Knowledge/Enums/CauseState.php
    - app/Domain/Knowledge/Enums/FollowUpStatus.php
    - app/Domain/Knowledge/Models/IncidentCause.php
    - app/Domain/Knowledge/Models/IncidentTimelineEntry.php
    - app/Domain/Knowledge/Models/IncidentAction.php
    - app/Domain/Knowledge/Models/IncidentFollowUp.php
    - app/Domain/Knowledge/Models/RetrospectiveTimeOverview.php
    - tests/Feature/Schema/IncidentTablesTest.php
  modified: []

key-decisions:
  - "Followed rulings R-21-04-1 to R-21-04-5 as written; table and column names are those pinned in the plan"
  - "Timestamps use timestampsTz() without a column default, so raw writers pass created_at and updated_at (same as knowledge_folders)"

requirements-completed: [INC-02, INC-05, RETRO-03]

duration: 25min
completed: 2026-11-28
status: complete
plan_head_before: 4ee6cfd8145f4d2e99778f6c10203e7b832d7aaf
plan_head_after: a82df291fda22f6377836f7bc73b32b0c087ab70
commits: 2
---

# Phase 21 Plan 04: Incident Entry and Time Overview Tables Summary

**Four incident entry tables (causes, timeline, actions, follow-ups) and a retrospective time-overview snapshot table, each tied to its article kind by a composite foreign key, with five Partner-denying models and two enums.**

## Performance

- **Duration:** about 25 min
- **Completed:** 2026-11-28
- **Tasks:** 2
- **Files created:** 9

## Accomplishments

- One migration creates all five tables with every constraint of R-21-04-1 and R-21-04-2: the composite kind foreign keys (5 occurrences of `REFERENCES knowledge_articles (id, kind)`), the kind CHECKs, text and state CHECKs, the follow-up task FK with `ON DELETE SET NULL`, `incident_follow_ups_task_link_check`, the partial unique `incident_follow_ups_task_unique`, and on the overview the unique retrospective, the non-negative CHECK and the `worked = billed + unbilled + non_billable` sum CHECK. The overview has no money, rate or currency column.
- `down()` refuses with "Rolling back would drop incident entries or time overviews." while any of the five tables holds a row.
- `CauseState` and `FollowUpStatus` enums (label and color), and five final `KokpitModel` models implementing `PartnerIsolated` with `DeniesPartners`, nothing fillable. `IncidentFollowUp::task()` uses `withTrashed()` so an archived task still shows.
- `tests/Feature/Schema/IncidentTablesTest.php` covers the raw-SQL behavior list of both tasks (kind binding, CHECK limits, task link and SET NULL, unique task, restrict on hub delete, overview sum and information_schema column check, model casts and relations).

## Task Commits

1. **Task 1: Tracer - follow-up row bound to an incident, task link behavior** - `6beeb048` (feat)
2. **Task 2: Causes, timeline, actions and the time overview snapshot** - `a82df291` (feat)

## Files Created/Modified

- `database/migrations/2026_11_28_000200_create_incident_entry_and_time_overview_tables.php` - the five tables and their constraints
- `app/Domain/Knowledge/Enums/CauseState.php`, `FollowUpStatus.php` - state enums
- `app/Domain/Knowledge/Models/IncidentCause.php`, `IncidentTimelineEntry.php`, `IncidentAction.php`, `IncidentFollowUp.php`, `RetrospectiveTimeOverview.php` - Admin-only row models
- `tests/Feature/Schema/IncidentTablesTest.php` - schema and model tests

## Decisions Made

None beyond the plan: the rulings R-21-04-1 to R-21-04-5 were implemented as pinned.

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 1 - Bug] Wrong SQLSTATE in the plan's behavior list for a restricted delete**
- **Found during:** Task 1 (test authoring)
- **Issue:** The plan says deleting an incident that still has a follow-up is refused with 23503. A foreign key declared `ON DELETE RESTRICT` raises 23001 (restrict_violation); the existing knowledge tests assert 23001 for the same shape.
- **Fix:** The tests assert 23001 for a delete of an incident or retrospective that has entries or an overview.
- **Files modified:** tests/Feature/Schema/IncidentTablesTest.php
- **Committed in:** 6beeb048, a82df291

**2. [Rule 1 - Bug] Wrong SQLSTATE in the plan's behavior list for a missing timeline instant**
- **Found during:** Task 2 (test authoring)
- **Issue:** The plan lists "a timeline entry without occurred_at" among the 23514 refusals. The column is NOT NULL, so PostgreSQL raises 23502 (not_null_violation), not a CHECK violation.
- **Fix:** The test asserts 23502 for that case; the blank and over-long texts stay 23514.
- **Files modified:** tests/Feature/Schema/IncidentTablesTest.php
- **Committed in:** a82df291

---

**Total deviations:** 2 auto-fixed (2 Rule 1, both corrections of expected SQLSTATE in tests; no schema change)
**Impact on plan:** None on the schema; only the expected error codes of two test cases differ from the plan text.

## Issues Encountered

The worktree has no vendor directory and, per the project rules, no migration or DB-backed test may run here. Only `php -l`, the plan greps and `scripts/check-sensitive.sh` were run (all pass). The Pest commands of both tasks are deferred to the orchestrator after the wave-1 merge: `ddev exec php artisan migrate`, then `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Schema/IncidentTablesTest.php tests/Feature/Schema/SchemaConventionsTest.php`. The tracer gate was therefore verified at the static level only.

## Known Stubs

None.

## Threat Flags

None. The surface added is exactly the one in the plan's threat model (T-21-10 to T-21-14).

## User Setup Required

None - no external service configuration required.

## Next Phase Readiness

- Plan 21-05 (same wave) can declare the five models in every registry and seed canary rows; the tables, columns and class names match R-21-04-1 to R-21-04-5.
- The migration needs plan 21-01's migration (`2026_11_28_000100`) to run first (it does by filename), and the raw incident rows of the schema test need 21-01's incident columns.
- Until wave 1 is merged and migrated, the schema tests are unrun.

## Self-Check: PASSED

- FOUND: all nine created files on disk
- FOUND: commits `6beeb048` and `a82df291` in the branch history
- Acceptance greps: `ON DELETE SET NULL` 2, `incident_follow_ups_task_link_check` 2, `REFERENCES knowledge_articles (id, kind)` 5, `withTrashed` 2, `DeniesPartners` 3 in the overview model, `'ruled_out'` 1 in CauseState, money words in non-comment migration lines 0
- Not run here by design: migrations and Pest (post-merge)

---
*Phase: 21-incidents-and-retrospectives*
*Completed: 2026-11-28*
