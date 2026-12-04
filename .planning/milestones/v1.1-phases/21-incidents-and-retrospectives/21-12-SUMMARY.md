---
phase: 21-incidents-and-retrospectives
plan: 12
subsystem: ui
tags: [filament, livewire, knowledge, retrospectives, time-overview, partner-matrix, route-walk]
status: complete

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "21-02 reusable article pages and ArticleScreens, 21-03 Czech copy, 21-04 time overview table and model, 21-06 incident resource pattern and version route list, 21-10 CreateRetrospective, RefreshRetrospectiveOverview, RetrospectiveOverviewBuilder, RetrospectiveAlreadyLive"
provides:
  - "RetrospectiveResource: Admin-only list, view screen and version screens under /retrospectives (Znalosti > Retrospektivy)"
  - "Time overview block on the retrospective view with the Přepočítat action, durations only"
  - "ViewProject header action 'retrospective': Vytvořit retrospektivu / Otevřít retrospektivu"
  - "Restore refusal on screen (persistent danger notification with an open_live link) in ArticleScreens::restoreAction()"
  - "Partner matrix row and both route-walk rows for retrospectives, retrospectives version route in both version lists"
affects: [21-15]

tech-stack:
  added: []
  patterns:
    - "A section header action (Section::headerActions, key `overview`) resolves its record through the page (`$livewire->getRecord()`), so the infolist component stays a plain static builder"
    - "Overview figures are formatted in the resource (DurationFormat::hoursMinutes) and handed to the Blade view as strings; the view never receives a number that could be a rate"

key-files:
  created:
    - app/Filament/Resources/RetrospectiveResource.php
    - app/Filament/Resources/RetrospectiveResource/Pages/ListRetrospectives.php
    - app/Filament/Resources/RetrospectiveResource/Pages/ViewRetrospective.php
    - app/Filament/Resources/RetrospectiveResource/Pages/ListRetrospectiveVersions.php
    - app/Filament/Resources/RetrospectiveResource/Pages/ViewRetrospectiveVersion.php
    - app/Filament/Resources/RetrospectiveResource/Pages/CompareRetrospectiveVersions.php
    - resources/views/filament/knowledge/retrospective-overview.blade.php
    - tests/Feature/Knowledge/RetrospectiveScreensTest.php
  modified:
    - app/Filament/Resources/ProjectResource/Pages/ViewProject.php
    - app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
    - tests/Support/PartnerMatrix.php
    - tests/Support/ChannelProbe.php
    - tests/Isolation/RouteWalkTest.php

key-decisions:
  - "The project action is named `retrospective` (one action, label follows state) and is hidden for an archived project without a live retrospective; its body is the only abort_unless(RetrospectiveResource::canAccess()) of ViewProject, the visibility closure calls canAccess() without abort"
  - "The time difference is shown in whole minutes: under a minute apart reads 'přesně podle odhadu' instead of 'o 0:00 více'"
  - "ViewRetrospective::mount() heals a missing overview row inside a transaction and swallows a UniqueConstraintViolationException (a parallel open wrote it first)"
  - "ViewRetrospective drops the edit button of the reused page: header holds archive and restore only; the edit screen and its sub-navigation entry arrive with plan 21-15"

patterns-established:
  - "Refresh action visibility reads the page instance (`$livewire instanceof ViewRetrospective`) instead of a record argument, so it is hidden on any other host"

requirements-completed: [RETRO-01, RETRO-03, RETRO-04, NAV-01]

duration: 50min
completed: 2026-11-28
commits: 3
plan_head_before: ebe71d42ffbd2c23d0e006af147a27b1094eae09
plan_head_after: 7ab6fa0ab61c53491998713827a66c436d21bae9
actuals:
  tokens: 24000
  tasks: 3
  commits: 3
---

# Phase 21 Plan 12: Retrospective screens Summary

**The Admin creates or opens the one live retrospective from the project detail and reads it under Znalosti > Retrospektivy with a time-only overview (worked, billed, unbilled, non-billable, estimate, difference, computation time and age) that Přepočítat recomputes without a version, while a restore that would make a second live retrospective is explained on screen and every route is declared closed to Partners.**

## Performance

- **Tasks:** 3 of 3 (1 tracer, 2 auto)
- **Files:** 8 created, 5 modified
- **Verification state:** worktree only. `php -l` on every touched PHP file, the plan greps, `scripts/check-sensitive.sh` and the pre-commit hook (sensitive-content, gitleaks) on every commit. No Pest run, no migration and no browser check happened here (project rule: worktree). All Pest commands of the plan run after the wave 4 merge.

## Accomplishments

- `RetrospectiveResource` (final, `AdminOnly`, `ArticleScreens`, `InKnowledgeGroup`, sort 30, clipboard-check icon): both queries drop the soft-delete scope and filter `kind = retrospective`, `canCreate()` is false. List columns project (`KEY · name`, archived project included through a `withTrashed` eager load), title, edited time, archived badge; archived switch, archive and restore row actions, default sort edited time descending, empty state without a create action.
- View screen: the article meta line, a Section `Přehled času` (key `overview`, header action `refreshOverview`) holding the Blade view `filament.knowledge.retrospective-overview`, then the composed body through the one renderer. `ViewRetrospective::mount()` writes a missing overview row once for a live retrospective (D-18 "computed on first open").
- Overview view: H:MM figures for worked, billed, unbilled, non-billable and estimate (or `Bez odhadu`), the difference as `o H:MM více`, `o H:MM méně` or `přesně podle odhadu`, `Spočítáno <time> (<age>)` in Europe/Prague with a Czech Carbon age, and the running-timer note (PD-2). Escaped echoes only; no money is passed in.
- `refreshOverview`: label `Přepočítat`, hidden on an archived retrospective, body repeats `abort_unless(RetrospectiveResource::canAccess(), 403)`, calls `RefreshRetrospectiveOverview::handle()`, notifies `Přehled času přepočítán`. No version, no edit time change.
- `ViewProject::retrospectiveAction()` registered after `changeStatus`: creates or opens the live retrospective through `CreateRetrospective::handle()`, notifies `created` or `opened`, redirects to the retrospective view. Visible for the Admin while a live retrospective exists or the project is selectable (not archived, client not archived, Done allowed). A refused project turns into a danger notification with the Action's message.
- Version screens: `ListRetrospectiveVersions`, `ViewRetrospectiveVersion`, `CompareRetrospectiveVersions` are one-line subclasses of the 21-02 pages; sub-navigation is Zobrazit and Verze.
- `ArticleScreens::restoreAction()` catches `RetrospectiveAlreadyLive` and sends a persistent danger notification (`Retrospektivu nejde obnovit`) with an `open_live` button linking to the live retrospective's view; every other kind keeps the success path.
- Declarations: `RetrospectiveResource::class` row in `PartnerMatrix::panelClasses()`, a `'retrospectives'` row in `ChannelProbe::walkResourceMap()` and `RouteWalkTest::walkedResourceMap()` (id from `CanaryRegistry::canaryArticleId(ArticleKind::Retrospective, ...)`), the retrospectives version route in both version-parameter lists, and the version-route test extended.
- `tests/Feature/Knowledge/RetrospectiveScreensTest.php`: 21 cases for the create and open button (incl. a stale second tab), archived project states, the list, navigation, Partner refusal on every URL plus the Partner project page, the overview figures, difference wording, no-estimate state, refresh without a version, hidden refresh when archived, no money and no figure in the body, overview self-heal, version URLs and sub-navigation, cross-kind 404, and the restore refusal from the row and the header.

## Task Commits

1. **Task 1 (tracer): create or open from the project detail, list, view, declarations** - `1de73b28` (feat)
2. **Task 2: overview, refresh and version screen tests** - `2ea8dc6e` (test)
3. **Task 3: restore refusal on screen** - `7ab6fa0a` (feat)

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 3 - Blocking, ordering] Task 1 commit carries the overview, refresh and version pages**
- **Found during:** Task 1
- **Issue:** The plan lists the overview block, the Refresh action and the three version pages under Task 2, but `RetrospectiveResource::getPages()`, its `infolist()` and the view screen need them to exist at all (same situation as plan 21-06). Writing the resource twice to keep the commits artificial would only have produced a commit that does not load.
- **Fix:** All resource code, the Blade view and the version pages landed in the Task 1 commit; the Task 2 commit holds its tests. The tree is complete after every commit; nothing in between was released or run.
- **Commits:** 1de73b28, 2ea8dc6e

No other deviations. No auth gates.

## Known Stubs

None.

## Threat Flags

None. T-21-39 to T-21-42 are covered as planned: both the project button body and the Refresh body repeat `abort_unless(RetrospectiveResource::canAccess(), 403)` and the Actions authorise again; the resource is `AdminOnly` and declared in the matrix and both route walks; the overview view receives formatted durations only; the overview view has no raw echo (`{!!` count 0).

## Notes for the post-merge run

Run after the wave 4 merge, one Pest process at a time, never `--parallel`: `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/RetrospectiveScreensTest.php tests/Feature/Knowledge/ArchiveArticleTest.php tests/Isolation/RouteWalkTest.php tests/Audit/AccessMatrixTest.php`, then `tests/Feature/Knowledge tests/Feature/Projects tests/Arch` and the `Audit` suite. PHPStan was not available here.

Points to look at first if something is red (all tests are unrun):

- The Refresh action is a Section header action. The tests address it as `TestAction::make('refreshOverview')->schemaComponent('overview')`, which relies on the default testing schema of a view page with an infolist being `infolist`. If the context does not resolve, switch the schema name or move the action to a page header action; the action body and the notification text do not change.
- Partner matrix and the access audits: no other panel class was added (pages and relation managers are the existing ones). `pint --test` run with the main checkout's binary flags the same three style fixers (unary operators, `self` in a final class) as on the untouched `KnowledgeArticleResource`; the repository's `static::` style was kept.
- The restore tests read the notification action URL from `session('filament.notifications')`; the incident restore case mounts the full hub of an archived incident.
- The archived-project test assumes `ViewProject` resolves a soft-deleted project by its route key.

Human check (collected for the end of the phase): in DDEV open a project with tracked time and one running timer, create its retrospective, read Přehled času, wait a minute, press Přepočítat, then open Verze. Expect H:MM figures with the difference to the estimate, the computation time and age updating, the running-timer note visible, the four headings in the body, and only version 1 in Verze.

## Self-Check: PASSED

- Files exist: all eight created files and the five modified ones; `php -l` clean on each.
- Commits `1de73b28`, `2ea8dc6e`, `7ab6fa0a` are ancestors of HEAD; `git rev-list --count` from the base prints 3.
- Plan greps: `ArticleKind::Retrospective` 2 in the resource, `retrospectiveAction` 2 and `abort_unless(RetrospectiveResource::canAccess()` 1 in ViewProject, `'retrospectives' =>` 1 in ChannelProbe and 1 in RouteWalkTest, `RetrospectiveResource::class =>` in the matrix, `{!!` 0 in the overview view, `extends ListArticleVersions` 1, `open_live` and `RetrospectiveAlreadyLive` present in ArticleScreens, `RefreshRetrospectiveOverview` present in the resource.
- Not verified here (needs the merged tree and DDEV): every Pest run, PHPStan, the browser check.
