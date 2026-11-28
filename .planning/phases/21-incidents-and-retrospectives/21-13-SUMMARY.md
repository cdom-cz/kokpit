---
phase: 21-incidents-and-retrospectives
plan: 13
subsystem: ui
tags: [filament, livewire, relation-manager, incidents, follow-ups, tasks]
status: complete

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "21-09 CreateTaskFromFollowUp and FollowUpTaskResult; 21-11 follow-ups relation manager and GuardsEntrySecrets"
provides:
  - "createTask dialog on each follow-up row: prefilled from the follow-up only, incident project preselected when it can take tasks, client-visible warning, field errors under the dialog fields"
  - "task column (link, archived in gray with link, deleted in gray without link) and openTask link replacing the button"
affects: [21-14, 21-15, 21-16]

tech-stack:
  added: []
  patterns:
    - "A record action stays visible for the one row it is mounted on even when the fresh row already has its result, so a press from an outdated tab reaches the domain Action and is answered instead of being dropped as hidden (Filament treats hidden as disabled)"

key-files:
  created:
    - tests/Feature/Knowledge/FollowUpTaskDialogTest.php
  modified:
    - app/Filament/Resources/IncidentResource/RelationManagers/IncidentFollowUpsRelationManager.php

key-decisions:
  - "The createTask visibility is 'incident active and (no task_id, or the dialog is mounted for this row)': Filament unmounts a hidden action without running it, so a plain task_id check would swallow the second press of an outdated tab (D-13) with no report"
  - "The task column uses a computed state under the name task_state with the task eager-loaded through modifyQueryUsing, instead of a relationship column, so the three states (active, archived, deleted) and the link come from one place"
  - "Project options are ordered by key through CzechCollation, ties by id; the client-visible lookup ignores any value that is not a UUID"

requirements-completed: [INC-05]

duration: 25min
completed: 2026-11-28
commits: 1
plan_head_before: ebe71d42ffbd2c23d0e006af147a27b1094eae09
plan_head_after: 17270dd5bfbe5359d4719b9733eea8fe5d16a5d8
actuals:
  tokens: 14000
  tasks: 2
  commits: 1
---

# Phase 21 Plan 13: Follow-up to task dialog Summary

The Admin turns a follow-up into a Kokpit task from the incident hub in one dialog, with nothing of the incident copied and a warning for client-visible projects.

## What was built

- `IncidentFollowUpsRelationManager` gained a task column, the `createTask` record action and the `openTask` record action.
- `createTask` (R-21-13-2): Select `project_id` (open, selectable projects as `KEY · name` in Czech order, required, live; default the incident's project when it is among them, otherwise empty with the `project_missing` helper), a warning Callout shown while the chosen project has `client_visible` set (PD-3), `title` and `description` and `due_date` defaulted from the follow-up only. The body checks `IncidentResource::canAccess()`, calls `CreateTaskFromFollowUp::handle()`, maps field errors under the dialog fields through the shared `refuseEntry()`, reports `created` or `already_linked` with the task reference.
- `openTask` (R-21-13-3) links to the task view and replaces the button while `task_id` is set; the column (R-21-13-1) shows the link, the archived state in gray with the link, or `Úkol už neexistuje` in gray when only `task_linked_at` remains.
- `FollowUpTaskDialogTest` covers: the prefill, creation plus link and hidden button, no incident title, number or description in the dialog data, the outdated-tab press, the warning for visible and hidden projects, a done incident project with the note and the required-field error, the deleted and archived task rows, the archived hub and a Partner.

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 1 - Bug] Hidden createTask would have dropped the outdated-tab press**
- **Found during:** Task 1, reading Filament's `callMountedAction`
- **Issue:** `isDisabled()` includes `isHidden()`, so a press on a row that already has its task is unmounted silently, not answered with 'Úkol už existuje' as D-13 requires.
- **Fix:** the visibility also holds while the dialog is mounted for that row (`createTaskMountedFor()`).
- **Files modified:** IncidentFollowUpsRelationManager.php
- **Commit:** 17270dd

**2. Both tasks in one commit.** The two tasks edit the same two files and were written together; one commit (`17270dd`) carries both. Not split afterwards to avoid a half-built intermediate state.

**Total deviations:** 1 auto-fixed, 1 process note. **Impact:** none on scope.

## Verification

- Worktree: `php -l` clean on both files, Pint passes, the plan greps hold (createTask 1, openTask 1, `incidentReference` 0, `task_missing` and `project_missing` present), pre-commit hook (sensitive-content, gitleaks) green.
- Not run here (project rule): Pest. After the wave merge: `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/FollowUpTaskDialogTest.php tests/Feature/Knowledge/IncidentFollowUpTaskTest.php tests/Feature/Knowledge/IncidentHubSectionsTest.php`.

## Issues Encountered / risks for the first DDEV run

- Test API guesses that were not executed: `setTableActionData`, `callMountedTableAction` after an outdated mount, `$manager->get('mountedActions.0.data')` for the defaults, and `getSchema('mountedActionSchema0')` for the warning text (the last one copies the 21-11 helper).
- The mounted-row visibility relies on `mountedActions[*].context.recordKey`; if Filament names it differently in v4 the outdated-tab test is the one to fail.
- The `task` relation is eager-loaded with the withTrashed constraint; the Task Partner scope does not apply to the Admin.

## Known Stubs

None.

## Threat Flags

None. T-21-43 (defaults only from the follow-up, warning, prefill test), T-21-44 (AdminOnly manager, `abort_unless`, Action re-reads the follow-up) and T-21-45 (Action limits the project) are mitigated as planned.

## Self-Check: PASSED

- FOUND: app/Filament/Resources/IncidentResource/RelationManagers/IncidentFollowUpsRelationManager.php
- FOUND: tests/Feature/Knowledge/FollowUpTaskDialogTest.php
- FOUND: commit 17270dd
