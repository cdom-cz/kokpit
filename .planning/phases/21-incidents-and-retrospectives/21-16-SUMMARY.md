---
phase: 21-incidents-and-retrospectives
plan: 16
subsystem: testing
tags: [pest, isolation, navigation, partner-matrix, knowledge, incidents, retrospectives]
status: complete

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "21-06 IncidentResource, 21-10 CreateRetrospective and RefreshRetrospectiveOverview, 21-11 hub section managers and incident Actions, 21-12 RetrospectiveResource, 21-13 follow-up task Action"
provides:
  - "NAV-01 proof: the Znalosti group holds Obecné znalosti, Incidenty and Retrospektivy in order for the Admin, nothing for a Partner, and no knowledge resource is globally searchable"
  - "INC-03 listing proof: article, incident and retrospective lists, both Knowledge tabs and the folder tree each show only their own kind"
  - "INC-06 and RETRO-04 sweep: rows, policies, Phase 21 Actions, URLs, hub section components and the Partner project page closed to Partners"
affects: []

tech-stack:
  added: []
  patterns:
    - "Knowledge resources are discovered from the admin panel at runtime by model, so a resource added later is covered without an edit"
    - "A guest is simulated after an Admin seed with auth()->forgetGuards(); URL-only tests seed through KnowledgeFixtures so no user has to be signed in"

key-files:
  created:
    - tests/Feature/Knowledge/KnowledgeNavigationTest.php
    - tests/Feature/Knowledge/KnowledgeKindListsTest.php
    - tests/Isolation/IncidentVisibilityTest.php
    - tests/Isolation/IncidentAndRetrospectiveScreensTest.php
  modified: []

key-decisions:
  - "No production change: the plan is tests only and none was found necessary while writing them"
  - "The global-search check reads each knowledge resource's source for a `$isGloballySearchable` declaration with a regex instead of reusing the private helper of KnowledgeSeamTest (Pest helpers share one namespace and load order is not guaranteed)"
  - "The folder-tree check proves a count of exactly one with one row of every kind present; the database already keeps every non-general kind out of folders, so the count cannot be polluted by a folder on another kind"

patterns-established:
  - "State snapshot of a refused Action: row counts of every table it could write, the activity count and the raw attributes of the touched rows, compared with toBe before and after"

requirements-completed: [NAV-01, INC-03, INC-06, RETRO-04]

duration: 40min
completed: 2026-11-28
commits: 3
plan_head_before: e2153a16474d2f6265d532fbe45963510201c09b
plan_head_after: 911eb93e35f1d70cede26d6aa157c9c7228192c5
actuals:
  tokens: 10300
  tasks: 3
  commits: 3
---

# Phase 21 Plan 16: Cross-plan menu, list and Partner proofs Summary

**Four test files that close the phase: the Znalosti menu in order for the Admin only with no global search, every list against one row of every kind, and a Partner sweep (rows, policies, every Phase 21 Action, every URL, the hub section components and the Partner project page) that includes the Partner of the very client the data belongs to.**

## Performance

- **Tasks:** 3 of 3 (1 tracer, 2 auto)
- **Files:** 4 created, 0 modified, no production change
- **Verification state:** worktree only. `php -l`, `pint --test` (run with the main checkout's binary, the worktree has no vendor directory), the plan greps, `scripts/check-sensitive.sh` and the pre-commit hook (sensitive-content, gitleaks) on every commit. No Pest run, no migration and no PHPStan run happened here (project rule: worktree). The tests are unrun; all Pest commands of the plan run after the wave 5 merge, one process at a time, never `--parallel`.

## Accomplishments

- `KnowledgeNavigationTest`: the Admin's menu group `Znalosti` equals exactly `['Obecné znalosti', 'Incidenty', 'Retrospektivy']`; a Partner with a client and one without a client see no group and none of the three labels (one actor per test, the navigation is cached per test); every resource of the admin panel whose model is `KnowledgeArticle` is found at runtime, there are at least three, each answers `canGloballySearch()` false and declares no `$isGloballySearchable` of its own.
- `KnowledgeKindListsTest`: one fixture client and project with a general article (in a folder), an incident, a sub-page of it and the retrospective of the project. `ListKnowledgeArticles` shows only the article, `ListIncidents` only the incident, `ListRetrospectives` only the retrospective, `ClientKnowledgeRelationManager` and `ProjectKnowledgeRelationManager` only the article, `FolderTree` counts one for the folder, and the sub-page title appears in none. A last case switches the archived filter on and shows that an archived incident still appears in neither the article list nor either tab.
- `IncidentVisibilityTest`: seeds an incident with sub-page, one cause, timeline entry, action taken and follow-up, and a retrospective with its stored overview, all of the client of the Partner under test. Admin sees one row of each; a Partner of that client, a Partner without a client, a user without a role and a guest see zero rows of kinds incident, incident_page and retrospective and of the five models, also through the relations. Gate: viewAny, create, view, update, delete and restore denied on the three article kinds and the five models for the three signed-in actors. Actions refused with `AuthorizationException` and the database unchanged (row counts, activity count, raw attributes of the hub, cause, timeline entry, action, follow-up and overview): `SaveArticle::createOfKind` for the three kinds, `UpdateIncidentDetails`, `AddIncidentPage`, add/update/remove of `ChangeIncidentCauses`, `ChangeIncidentTimeline`, `ChangeIncidentActions` and `ChangeIncidentFollowUps`, `CreateTaskFromFollowUp` (also no task and no link), `CreateRetrospective` and `RefreshRetrospectiveOverview`; a user without a role and a Partner without a client are refused the same.
- `IncidentAndRetrospectiveScreensTest`: the Admin opens the incident list, create, hub, edit, versions, version and compare URLs and the retrospective list, view, versions, version and compare URLs; a Partner of the client of the data, a Partner without a client and a user without a role get 403 on them (the first two also on the URLs of an archived incident) and no canary text or incident number appears in the 403 body; a guest is redirected to the login page; the four hub section managers refuse a Partner at mount and `canViewForRecord` is false, true for the Admin; the Partner's own project page (`PartnerProjectResource`) opens and shows no retrospective or incident canary, no section heading, no overview label, no create or open button text and no incident number, and the lowercase page contains no `retrospektiv`.

## Task Commits

1. **Task 1 (tracer): Znalosti menu order and global search** - `d39f2849` (test)
2. **Task 2: every list shows only its own kind** - `8c299339` (test)
3. **Task 3: Partner sweep over rows, Actions, URLs, components and project page** - `911eb93e` (test)

## Deviations from Plan

### Auto-fixed Issues

None - plan executed as written. Two scoping notes:

- The sub-page and retrospective-edit URLs are left to 21-14 and 21-15 as the plan says; the screens sweep names no class of those plans, so it passes in either merge order.
- The Admin's edit URL of an archived incident is not asserted (an archived article answers 404 to the Admin on edit, as `KnowledgeScreensTest` proves for general articles); the archived URLs are used only in the Partner loop, where they must be 403.

## Known Stubs

None.

## Threat Flags

None. The plan's register (T-21-53 to T-21-56) is covered by the four files: the Partner sweep (T-21-53), the refusal of every Action with an unchanged database (T-21-54), the every-kind list test (T-21-55) and the runtime discovery of knowledge resources with `canGloballySearch()` false (T-21-56).

## Notes for the post-merge run

- Run after the wave 5 merge, one Pest process at a time: `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/KnowledgeNavigationTest.php tests/Feature/Knowledge/KnowledgeKindListsTest.php tests/Isolation/IncidentVisibilityTest.php tests/Isolation/IncidentAndRetrospectiveScreensTest.php tests/Isolation/KnowledgeScreensTest.php tests/Isolation/KnowledgeVisibilityTest.php`, then the phase gate (full suite without `--parallel`, the `Audit` suite, PHPStan, `scripts/check-sensitive.sh`).
- Points to watch because the tests were never run: (1) after the wave 5 merge, `KnowledgeNavigationTest` fails if 21-14's sub-page resource registers itself in the Znalosti group, which would be a defect of 21-14, not of the expected order; (2) the guest cases rely on `auth()->forgetGuards()` after an Admin seed (visibility test) and on never signing in (screens test); (3) the Partner project page check uses lowercase `retrospektiv` and the labels `Odpracováno` and `Přehled času`, which must not occur on a Partner page; (4) `ListKnowledgeArticles` is asserted through `filterTable('show_archived')` as `IncidentScreensTest` does for incidents; a different filter name on the article list would fail only that last case of `KnowledgeKindListsTest`; (5) PHPStan was not run (no vendor directory in the worktree).
- A failing assertion is a gap of the plan that built the code (per the scope note), not a reason to weaken the assertion.

## Self-Check: PASSED

- Files exist: all four test files; `php -l` clean on each, `pint --test` passed, `scripts/check-sensitive.sh` clean.
- Commits `d39f2849`, `8c299339`, `911eb93e` are ancestors of HEAD; `git rev-list --count` from the base prints 3.
- Plan greps: `Retrospektivy` 1+, `canGloballySearch` 1, `Obecné znalosti` 3 (navigation); `FolderTree` 2, `ProjectKnowledgeRelationManager` 2, `ClientKnowledgeRelationManager` present (lists); `CreateTaskFromFollowUp` 3, `RefreshRetrospectiveOverview` present (visibility); `IncidentFollowUpsRelationManager` 2, `PartnerProjectResource` present (screens).
- Not verified here (needs the merged tree and DDEV): every Pest run and PHPStan.
