---
phase: 23-client-sharing-and-ai-export
plan: 08
subsystem: knowledge-export-path-refusal
tags: [laravel, filament, livewire, pest, authorization]

requires:
  - phase: 23-02
    provides: route walk entries for the knowledge resources
  - phase: 23-05
    provides: Partner knowledge screens and the route walk of my-knowledge
  - phase: 23-06
    provides: the navigation cases of KnowledgeScreensTest
  - phase: 23-07
    provides: the copyMarkdownForAi action on the four view screens
provides:
  - "ViewKnowledgeArticle::mount() and hydrate() answer every non-Admin 404 before any lookup and on every Livewire request, inherited by the incident, sub-page and retrospective view screens"
  - "walkedExportPathViewRoutes() and the narrowed Admin-only rule in the route walk (404 on four view routes, 403 elsewhere)"
  - "auditAccessRefusalStatus() in the access matrix (404 for the sub-page resource)"
affects: [23-09, 23-10]

actuals:
  tokens: 14000
  tasks: 2
  commits: 2
plan_head_before: dbc28ba0211cea1c93877b575f9656cd65697922
plan_head_after: 9a4a5bf11e5e78b41e1cc7099a156025204bdb63

tech-stack:
  added: []
  patterns:
    - "a page-level abort in both mount() and a #[Unexposed] hydrate() override, which runs before Filament's resource-access hooks, so the refusal status is 404 without touching vendor code, the AccessRule or the policy"
    - "a refusal-status helper per audit, so the one 404 exception is named in one place"

key-files:
  created: []
  modified:
    - app/Filament/Resources/KnowledgeArticleResource/Pages/ViewKnowledgeArticle.php
    - tests/Isolation/KnowledgeScreensTest.php
    - tests/Isolation/RouteWalkTest.php
    - tests/Audit/AccessMatrixTest.php
    - tests/Feature/Knowledge/KnowledgeImageScreensTest.php
    - tests/Feature/Knowledge/KnowledgeArticleImagesRelationManagerTest.php

key-decisions:
  - "No new decision: R-23-08-1 to R-23-08-5, D-18, PD-23-7 and PD-23-17 were applied as written"

requirements-completed: [AI-02, SEC-04, SHARE-04]

status: complete
completed: 2026-11-29
commits: 2
---

# Phase 23 Plan 08: Non-Admin 404 on the export-path view screens Summary

**Every non-Admin now gets 404 on the Admin view screen of an article (and, by inheritance, of an incident, a sub-page and a retrospective) on every request, including a Livewire request that mounts the AI copy action, while every other Admin-only knowledge surface keeps its 403; the Partner audit encodes exactly that rule.**

## What was built

- `ViewKnowledgeArticle::mount()` aborts 404 (was 403) when the resource denies access, before the record is looked up. A new `#[Unexposed] hydrate()` override repeats the abort on every Livewire request and then calls the parent, so a snapshot the Admin rendered cannot be replayed by a non-Admin to mount `copyMarkdownForAi` or to refresh. The docblocks name D-18. `ViewIncident`, `ViewIncidentPage` and `ViewRetrospective` inherit both methods unchanged.
- `KnowledgeScreensTest`: a helper `knowledgeScreensRefusalStatus()` splits the two view URLs (404) from the rest (403) in the Partner and Partner-without-a-client loops; new cases for a user without a role, the own client's unshared and shared article, a shared, an unshared and an unknown id (GET and Livewire mount), and a replayed Admin snapshot refreshed or mounted with the copy action by a Partner, a Partner without a client and a user without a role (404, no `article_id:` line, no body text).
- `RouteWalkTest`: `walkedExportPathViewRoutes()`, the Partner A record case asserts 404 on those four routes and 403 on every other Admin-only record route, a guard case finds each route name in the route table, and the `walkedResourceMap()` docblock states the narrowed rule.
- `AccessMatrixTest`: `auditAccessRefusalStatus()` returns 404 for `IncidentPageResource` (its request URL is the view page of the canary sub-page) and 403 otherwise; the request test, its name and the file docblock follow.
- `KnowledgeImageScreensTest` and `KnowledgeArticleImagesRelationManagerTest`: the Partner mount of `ViewKnowledgeArticle` asserts 404; the version view and the relation manager keep 403.

## Deviations from Plan

None - plan executed as written. Production code changed only in the file named by R-23-08-1.

Verification note: per the worktree rule of the project CLAUDE.md, no Pest run was done here. `php -l`, Pint (`--test`), the plan's greps and `scripts/check-sensitive.sh` are clean on all six files; the lefthook hook (sensitive-content, gitleaks) passed on both commits. The Pest commands of the plan run after the wave 4 merge in DDEV.

Assumptions to confirm at the post-merge run: on a refused Livewire subsequent request the test response carries no rendered html, so `assertDontSee` is satisfied by construction and the 404 is the real assertion; the mounted-actions state of the refused component is not read (the component instance of a failed request is not reliable), the 404 itself proves no action mounted.

## Known Stubs

None.

## Threat Flags

None. The change removes surface (403 versus 404 oracle) and adds none.

## Self-Check: PASSED

- ViewKnowledgeArticle.php: 2 occurrences of the 404 abort, 0 of the 403 abort, hydrate override and `#[Unexposed]` present
- Commits 14e56e2d and 9a4a5bf1 exist on the branch
- Test files exist and lint clean
