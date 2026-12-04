---
phase: 21-incidents-and-retrospectives
plan: 10
subsystem: knowledge
tags: [knowledge, retrospectives, advisory-lock, time-overview, concurrency]
status: complete

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "plan 21-01 (SaveArticle::createOfKind, ArticleKindColumns::retrospective, one-live-retrospective partial unique index), 21-03 (RetrospectiveSections, Czech copy), 21-04 (retrospective_time_overviews table and model)"
provides:
  - "CreateRetrospective: get-or-create of the one live retrospective per project under a per-project advisory lock, with lockKey()"
  - "RetrospectiveResult (created or opened), RetrospectiveOverviewBuilder (snapshot writer over the unchanged TimeTotals::forProject)"
  - "RefreshRetrospectiveOverview with the activity event retrospective_overview_refreshed (no properties, no version)"
  - "RestoreArticle guard: a retrospective is not restored while another of the project is live (RetrospectiveAlreadyLive)"
  - "retrospective-worker.php and RetrospectiveCreateConcurrencyTest"
affects: [21-12, 21-15]

tech-stack:
  added: []
  patterns:
    - "per-project pg_advisory_xact_lock(hashtextextended(key, 0)) shared by create and restore instead of a project row lock"
    - "time snapshot in its own table, written outside the versioned article"

key-files:
  created:
    - app/Domain/Knowledge/Actions/CreateRetrospective.php
    - app/Domain/Knowledge/Actions/RetrospectiveResult.php
    - app/Domain/Knowledge/Actions/RetrospectiveOverviewBuilder.php
    - app/Domain/Knowledge/Actions/RefreshRetrospectiveOverview.php
    - app/Domain/Knowledge/Exceptions/RetrospectiveAlreadyLive.php
    - tests/Feature/Knowledge/CreateRetrospectiveTest.php
    - tests/Feature/Knowledge/RetrospectiveTimeOverviewTest.php
    - tests/Feature/Knowledge/RestoreRetrospectiveTest.php
    - tests/Concurrency/retrospective-worker.php
    - tests/Concurrency/RetrospectiveCreateConcurrencyTest.php
  modified:
    - app/Domain/Knowledge/Actions/RestoreArticle.php

key-decisions:
  - "The advisory lock statement is written inline in CreateRetrospective::handle() and RestoreArticle::handle(), both through CreateRetrospective::lockKey(), instead of a shared helper, so the restore file names the key explicitly as the plan's grep gate expects"
  - "RestoreArticle takes the lock from the caller's instance project_id before re-reading the archived row (the project of a retrospective never changes), then repeats the kind check on the locked row"
  - "RetrospectiveResult::created() and opened() take the article as their argument"

requirements-completed: [RETRO-01, RETRO-02, RETRO-03]

duration: 40min
completed: 2026-11-28
commits: 3
plan_head_before: e3422834fe58cb87d9a9cb8fae51eee59f3f70bb
plan_head_after: 135c40cce79d1653ee520da2e4cb5f28e7af6e28
actuals:
  tokens: 26000
  tasks: 3
  commits: 3
---

# Phase 21 Plan 10: Retrospective domain Summary

**One live retrospective per project, race-safe through a per-project advisory lock shared by create and restore, with the four fixed sections as its body and a refreshable time snapshot taken from the unchanged TimeTotals and kept out of the body, versions and activity.**

## Performance

- **Tasks:** 3 of 3 (1 tracer, 2 auto)
- **Files:** 10 created, 1 modified
- **Verification state:** only `php -l`, `pint --test` (run with the main checkout's binary), the plan greps and `scripts/check-sensitive.sh` ran here. Per the project rules (worktree), every DB-backed Pest run and the concurrency test happen after the wave merge on the HEAD branch. No test has been executed yet.

## Accomplishments

- `CreateRetrospective::handle()` authorises `create`, then in one transaction takes `pg_advisory_xact_lock(hashtextextended(?, 0))` for `lockKey($projectId)` (`'retrospective:'.$projectId`), returns `opened()` when a live retrospective exists, otherwise requires a selectable project (not archived, client not archived, Done allowed; field error on `project` with `knowledge.retrospectives.errors.project_not_selectable`), saves through `SaveArticle::createOfKind` with `ArticleKindColumns::retrospective()`, the title `Retrospektiva KEY · name` cut multibyte-safe to 200 characters and the body `RetrospectiveSections::compose([])`, then writes the first snapshot. The project row is never locked.
- `RetrospectiveOverviewBuilder::write()` stores worked, billed, unbilled, non-billable and the estimate from `TimeTotals::forProject($project, $now)` and the same `$now` as `computed_at`, updating the single row (read with `lockForUpdate`) or creating it. No activity, no logging of figures, no article write. The PD-2 limitation (a running timer counts up to the computation instant) is documented in its docblock and pinned by a test.
- `RefreshRetrospectiveOverview::handle()` authorises `update`, re-reads the retrospective through the kind-scoped query with a row lock (archived is a `ModelNotFoundException`), recomputes through the builder and writes one `retrospective_overview_refreshed` row with no properties. No version, no edit time change, no body write.
- `RestoreArticle` takes the same advisory lock first for a retrospective, checks for a live retrospective of the project and throws `RetrospectiveAlreadyLive` (public readonly `liveRetrospectiveId`, fixed message) restoring nothing and writing no row; every other kind runs the old path unchanged.
- Tests (all unrun, see below): `CreateRetrospectiveTest` (9 cases), `RetrospectiveTimeOverviewTest` (6), `RestoreRetrospectiveTest` (4), `RetrospectiveCreateConcurrencyTest` (four workers behind one barrier: one created, three opened, one article, one version, one overview).

## Task Commits

1. **Task 1 (tracer): create or open the live retrospective** - `c18cfff7` (feat)
2. **Task 2: refresh the time overview without a version** - `51900d2f` (feat)
3. **Task 3: restore guard and concurrency proof** - `135c40cc` (feat)

## Deviations from Plan

None - plan executed as written. Two small interpretations are recorded under key-decisions (inline lock statement instead of a shared helper; the lock key taken from the caller's instance in restore).

## Post-merge checks (not run here)

In order, on the HEAD branch in DDEV, one Pest process at a time and never `--parallel`:

1. `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/CreateRetrospectiveTest.php tests/Feature/Knowledge/RetrospectiveTimeOverviewTest.php tests/Feature/Knowledge/RestoreRetrospectiveTest.php tests/Feature/Knowledge/ArchiveArticleTest.php tests/Arch`
2. alone: `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Concurrency/RetrospectiveCreateConcurrencyTest.php`

Risks to look at if something is red: the tests build projects through `CreateProject` and time entries through `TimeEntryFactory` like `ProjectTimeOverviewTest`; the running-entry case assumes `TimeEntry::factory()` accepts an open entry for the signed-in Admin; the no-figure test searches the stored title, body and versions for the five overview figures (odd second counts chosen on purpose) and asserts the refresh activity row has empty properties.

## Known Stubs

None.

## Threat Flags

None. T-21-31 to T-21-34 are covered as planned (advisory lock in create and restore with the partial unique index as backstop, snapshot table separate from the versioned content, Gate authorisation in every Action, no project row lock).

## Self-Check: PASSED

- Files: all ten created files exist; `php -l` and `pint --test` clean; `scripts/check-sensitive.sh` clean on every file.
- Commits `c18cfff7`, `51900d2f`, `135c40cc` are ancestors of HEAD; measured count from the ledger is 3.
- Plan greps: `pg_advisory_xact_lock` and `RetrospectiveSections::compose` in CreateRetrospective, `function lockKey` count 1, `lockForUpdate` outside comments in CreateRetrospective 0, `function forProjectFinished` in TimeTotals 0, `withProperties` outside comments in Refresh 0, `'version_no' =>` in Refresh 0, `retrospective_overview_refreshed` present, `RetrospectiveAlreadyLive` (4) and `lockKey` (2) in RestoreArticle.
- Not verified here (needs the merged tree and DDEV): every Pest run, the concurrency test, PHPStan.
