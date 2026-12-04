---
phase: 21-incidents-and-retrospectives
plan: 05
subsystem: testing
tags: [partner-isolation, canary, admin-only-policy, morph-map, channel-matrix]

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "21-04 model classes and tables, 21-01 incident and retrospective kind columns (same wave, pinned contract)"
provides:
  - "Admin-only policy and morph alias for IncidentCause, IncidentTimelineEntry, IncidentAction, IncidentFollowUp, RetrospectiveTimeOverview"
  - "The five models in ModelDeclarationTest, PartnerMatrix::adminOnlyModels() and ChannelMatrix::entities()"
  - "CanaryRegistry::articleTitle() and canaryArticleId() plus canary rows of every new kind and model for each client"
affects: [21-06, 21-07, 21-08, 21-09, 21-10, 21-11, 21-12, 21-13, 21-14, 21-15, 21-16]

actuals:
  tokens: 9000
  tasks: 2
  commits: 2

plan_head_before: 4ee6cfd8145f4d2e99778f6c10203e7b832d7aaf
plan_head_after: 59a274a1f4cf99bbdd1418856b8c298b36733408

tech-stack:
  added: []
  patterns:
    - "One canary title per article kind through articleTitle(); the general kind keeps the bare canary so existing exact-title lookups are unchanged"

key-files:
  created: []
  modified:
    - app/Providers/AccessServiceProvider.php
    - app/Domain/Shared/Database/MorphMap.php
    - tests/Arch/ModelDeclarationTest.php
    - tests/Support/PartnerMatrix.php
    - tests/Support/ChannelMatrix.php
    - tests/Support/CanaryRegistry.php
    - tests/Isolation/CanaryRegistryTest.php

key-decisions:
  - "R-21-05-1 and R-21-05-2 applied as written; no deviation from the pinned names, reasons or titles"
  - "Fixtures write enum-typed columns (severity, incident_status, page_type, state, status) as their string values so they work with and without the casts that 21-01 adds"

requirements-completed: [INC-06, RETRO-04]

duration: 20min
completed: 2026-11-28
status: complete
coverage:
  - id: D1
    description: "The five Phase 21 models are closed to Partners by AdminOnlyPolicy, carry a morph alias and are listed in the model declarations, the Partner matrix and the channel matrix"
    requirement: "INC-06"
    verification: []
    human_judgment: true
    rationale: "Pest runs need the DDEV database and the merged wave-1 tree; only php -l and greps ran in the worktree"
  - id: D2
    description: "The canary harness seeds a hub, sub-page, retrospective, their versions, one row per entry table and an overview for every client"
    requirement: "RETRO-04"
    verification: []
    human_judgment: true
    rationale: "Fixtures depend on the 21-01 migration and 21-04 models; they run after the wave-1 merge"
---

# Phase 21 Plan 05: Admin-only declarations and canary rows for the Phase 21 models Summary

**The five incident and retrospective models are admin-only in every model registry, and the canary harness seeds a Partner-closed row of every new article kind and model per client, using one canary title per kind.**

## Performance

- **Duration:** about 20 min
- **Tasks:** 2 of 2
- **Files modified:** 7

## Accomplishments

- Task 1 (tracer): `Gate::policy(..., AdminOnlyPolicy::class)` for the five models with a Phase 21 comment, five morph aliases (`incident_cause`, `incident_timeline_entry`, `incident_action`, `incident_follow_up`, `retrospective_time_overview`), both lists of `ModelDeclarationTest`, and five `PartnerMatrix::adminOnlyModels()` rows with the pinned reasons.
- Task 2: five `ChannelMatrix::entities()` rows (ui, search, selects, notifications, api none; exports, activity and downloads not applicable), `articleTitle()` and `canaryArticleId()`, three extra canary articles (incident hub with a number from `SequenceAllocator::next('incident:all')` inside `DB::transaction`, overview sub-page without client or project, retrospective of the canary project), version 1 of each, five new fixtures, the overview needle (id of the canary retrospective) and the five classes in `CanaryRegistryTest`.
- The existing lookups by exact title (`canaryVersionId`, `ChannelProbe`, `RouteWalkTest`, `PanelInventory`) still find the general article, because every new title differs.

## Task Commits

1. Task 1: `01e31749` feat(knowledge): close incident and retrospective models to partners
2. Task 2: `59a274a1` test(knowledge): seed canary rows for incident and retrospective kinds

## Deviations from Plan

None - plan executed exactly as written.

## Verification

Run in the worktree: `php -l` clean on all seven files; every acceptance grep of both tasks passes (counts 1, 1, 2, 1 and 1, 1, 1, 1); `scripts/check-sensitive.sh` clean; the lefthook pre-commit hook (sensitive-content, gitleaks) passed on both commits.

Not run here, by project rule (no migrations or DB-backed tests in a worktree): the Pest commands of both tasks and the wave `--testsuite=Audit` run. They are due after the wave-1 merge, after `ddev exec php artisan migrate`:

- `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Arch/ModelDeclarationTest.php tests/Feature/Schema/SchemaConventionsTest.php tests/Isolation/DeniedModelsTest.php`
- `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Isolation/CanaryRegistryTest.php tests/Isolation/KnowledgeVisibilityTest.php tests/Isolation/RouteWalkTest.php tests/Audit/ChannelMatrixTest.php`
- `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Audit` (no `--parallel`)

## Known Stubs

None.

## Threat Flags

None. T-21-57 and T-21-58 mitigations are in place as declared in the plan.

## Next Phase Readiness

Every later plan finds a Partner-closed canary of each new kind. Pending after the wave-1 merge: the Pest runs above, which also validate the pinned column names of 21-01 and 21-04 that these fixtures write.

## Self-Check: PASSED

- All seven modified files exist and parse.
- Commits `01e31749` and `59a274a1` are ancestors of HEAD.
