---
phase: 21-incidents-and-retrospectives
plan: 07
subsystem: knowledge
tags: [knowledge, incidents, concurrency, sequences, actions]
status: complete

requires:
  - phase: 21-incidents-and-retrospectives
    provides: SaveArticle::createOfKind(), ArticleKindColumns, IncidentDetails, the incident:all series and the incident fixtures (21-01); the activity labels and error strings (21-03)
provides:
  - process-based proof that INC numbers are gap-free and duplicate-free under concurrent creation, including a creator that rolls back after allocating
  - UpdateIncidentDetails::handle() changing the incident metadata without a version
  - AddIncidentPage::handle() adding an empty sub-page of any of the six types
  - activity event incident_details_changed (content-free)
affects: [21-08, 21-09, 21-11, 21-14]

tech-stack:
  added: []
  patterns:
    - "hub-level Actions take the incident hub row lock through the kind-incident scoped query before any row of their own"
    - "an explicit content-free activity row for a free-text column that is kept out of the model allowlist"

key-files:
  created:
    - tests/Concurrency/incident-worker.php
    - tests/Concurrency/IncidentNumberConcurrencyTest.php
    - app/Domain/Knowledge/Actions/UpdateIncidentDetails.php
    - tests/Feature/Knowledge/UpdateIncidentDetailsTest.php
    - app/Domain/Knowledge/Actions/AddIncidentPage.php
    - tests/Feature/Knowledge/AddIncidentPageTest.php
  modified: []

key-decisions:
  - "The concurrency test puts the incident:all counter row back as it found it (restores next_value, or deletes the row it created), so the series of the shared test database is not left advanced"
  - "AddIncidentPage authorises before it validates the type, so a Partner learns nothing about the type rules"
  - "A hub that is archived, a general article or a sub-page all give the same hub_archived field error on type in AddIncidentPage (R-21-07-4), and ModelNotFoundException in UpdateIncidentDetails (R-21-07-3)"

requirements-completed: [INC-01, INC-03, INC-04]

duration: 25m
completed: 2026-11-28
commits: 3
plan_head_before: e3422834fe58cb87d9a9cb8fae51eee59f3f70bb
plan_head_after: a174af20f26b884e01e88ffbdcf3e01901616e75
actuals:
  tokens: 21000
  tasks: 3
  commits: 3
---

# Phase 21 Plan 07: Incident number concurrency proof and hub-level Actions Summary

**A worker-based concurrency test pins the INC series as gap-free and duplicate-free (with a rolled-back creator giving its numbers back), and two authorised Actions change incident metadata without a version and add empty sub-pages of any type, both behind the same hub row lock.**

`commits` and `plan_head_after` count the three task commits; the commit that adds this SUMMARY follows `plan_head_after`.

## Performance

- **Tasks:** 3 of 3 (1 tracer, 2 auto with tdd)
- **Files:** 6 created, 0 modified
- **Verification state:** only `php -l`, the plan greps and `scripts/check-sensitive.sh` ran here. Per the project rules (worktree: no vendor, no database), the concurrency test and every DB-backed Pest run happen after the wave merge on the HEAD branch. No test has been executed yet.

## Accomplishments

- `tests/Concurrency/incident-worker.php` boots the app, refuses any database whose name does not end in `_test`, signs in the Admin, waits for the shared barrier and creates its count of incidents through `SaveArticle::createOfKind()` with `ArticleKindColumns::incident()`. With `--fail-after-allocation` it binds `FailingAfterAllocationSequenceAllocator` for every call (the allocator contract fitted as is, `ArticleKindColumns::resolve()` asks the container for it). It prints one JSON line with the label, the stored numbers, the planned failure count and error class names only.
- `IncidentNumberConcurrencyTest` (no refresh trait) runs four normal workers (five incidents each) and one failing worker behind one barrier. It asserts 20 distinct numbers forming the contiguous range after the counter start, none from the failing worker, rows equal to reports, and the counter exactly 20 higher. A second case checks the worker's test-database guard. Cleanup follows the knowledge save test discipline (version triggers disabled in one transaction, own rows deleted, triggers enabled, none left disabled) and restores the counter row.
- `UpdateIncidentDetails::handle(User, KnowledgeArticle, IncidentDetails): bool` authorises `update`, locks the hub through the kind-incident scoped query, writes only the five metadata columns, returns false with no write and no activity when nothing differs, never touches the title, body, version number, edit time or number, and records an affected-system change as one `incident_details_changed` row naming only the field.
- `AddIncidentPage::handle(User, KnowledgeArticle, mixed $type, mixed $title = null): KnowledgeArticle` authorises `create`, validates the type (field error on `type`), prefills a null or blank title from the type label, locks the hub, and creates an empty sub-page through `createOfKind` with `ArticleKindColumns::incidentPage()`. No template, no uniqueness per type, no automatic Report.
- Feature tests cover every behavior of both Actions, including Partner and no-role refusals, archived, general and sub-page refusals with nothing written, and the content-free history.

## Task Commits

1. **Task 1 (tracer): concurrency proof of the INC series** - `2feece8b` (test)
2. **Task 2: UpdateIncidentDetails without a version** - `60aa3cdb` (feat)
3. **Task 3: AddIncidentPage empty sub-page** - `a174af20` (feat)

## Deviations from Plan

None - plan executed exactly as written.

Notes on interpretation, not deviations:

- Task 1's second automated verify and the Pest commands of tasks 2 and 3 are post-merge (DDEV database); they were not run here.
- The `KnowledgeSeamTest` guards (`'version_no' =>` and `'body_md' =>` count 0 in both Actions) hold by grep.

## Post-merge checklist

Run one Pest process at a time, never `--parallel`:

1. `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/UpdateIncidentDetailsTest.php tests/Feature/Knowledge/AddIncidentPageTest.php tests/Arch/KnowledgeSeamTest.php`
2. alone: `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Concurrency/IncidentNumberConcurrencyTest.php`

Points most likely to need a look on the first run:

- The Czech error strings asserted in `AddIncidentPageTest` come from 21-03 (`knowledge.incident_pages.errors.*`).
- `UpdateIncidentDetailsTest` reads allowlist rows as event `updated` with `properties.attributes` keys; it relies on the model's `dontLogEmptyChanges` so an affected-system-only change writes no `updated` row.
- The concurrency test finds its own incidents by the author of their version rows (the test Admin) and so assumes no other process creates incidents with that user.

## Known Stubs

None.

## Threat Flags

None. T-21-19 (duplicate or skipped numbers) is covered by the process-based test, T-21-20 (Partner through a forged request) by the Gate authorisation and the refusal tests of both Actions, T-21-21 (affected system in the log) by the field-name-only explicit row and the assertions that the text never appears in any activity row.

## Self-Check: PASSED

- Files: all six created files exist; `php -l` clean on every one; `scripts/check-sensitive.sh` clean.
- Commits `2feece8b`, `60aa3cdb`, `a174af20` are ancestors of HEAD.
- Plan greps: `fail-after-allocation` in the worker (5), no `RefreshDatabase` in code lines of the test (0), `_test` guard present, `incident-worker.php` named in the test, `incident_details_changed` and `lockForUpdate` in UpdateIncidentDetails, `'version_no' =>` count 0, `ArticleKindColumns::incidentPage` and `createOfKind` in AddIncidentPage, `'body_md' =>` count 0.
- Not verified here (needs the merged tree and DDEV): every Pest run, PHPStan.
