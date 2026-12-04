---
phase: 23-client-sharing-and-ai-export
plan: 05
subsystem: knowledge-sharing
tags: [filament, partner-screens, livewire, pest, partner-isolation]

requires:
  - phase: 23-01
    provides: KnowledgeArticle Partner scope, KnowledgeArticlePolicy (view re-asks the scope), the image route for a Partner
  - phase: 23-02
    provides: Czech copy group knowledge.partner, shared canary article, Partner audit declarations of the article model
provides:
  - "PartnerKnowledgeResource (slug my-knowledge): ungrouped Znalosti navigation item, flat read-only list with one title filter, read-only detail"
  - "ViewPartnerKnowledge::authorizeAccess(): the 404 re-check on mount and on every Livewire hydrate"
  - "partner-meta Blade view (change date, project only when there is one)"
  - "declarations of the resource in PartnerMatrix, RouteWalkTest and ChannelProbe (D-19)"
  - "PartnerKnowledgeScreensTest (21 cases)"
affects: [23-06, 23-09, 23-10]

tech-stack:
  added: []
  patterns:
    - "Partner resource without getEloquentQuery() override: the scoped model query is the whole visibility rule"
    - "table modifyQueryUsing with an explicit select (no body_md) skipped while Filament resolves a record"
    - "simple pagination on a Partner list so no total count is ever rendered"

key-files:
  created:
    - app/Filament/Partner/Resources/PartnerKnowledgeResource.php
    - app/Filament/Partner/Resources/PartnerKnowledgeResource/Pages/ListPartnerKnowledge.php
    - app/Filament/Partner/Resources/PartnerKnowledgeResource/Pages/ViewPartnerKnowledge.php
    - resources/views/filament/knowledge/partner-meta.blade.php
    - tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php
  modified:
    - tests/Support/PartnerMatrix.php
    - tests/Isolation/RouteWalkTest.php
    - tests/Support/ChannelProbe.php

key-decisions:
  - "Simple pagination mode on the Partner list: the default Filament pagination always prints an overview such as 'Zobrazuji 1 výsledek', which contradicts the plan's no-count-text truth (T-23-20)"
  - "The meta line colour pair (gray-600 / dark gray-400) is a small scoped style block in the Blade view, because an inline style cannot express a dark variant"

requirements-completed: [SHARE-02, SHARE-03, SHARE-04]

duration: 40min
completed: 2026-11-29
status: complete
commits: 3
plan_head_before: fbdcc0a021a7976b0d347161c2a41958aa938abd
plan_head_after: f0faaa13f93292286bc566f9bbf0786666fc157c
actuals:
  tokens: 30000
  tasks: 3
  commits: 3
---

# Phase 23 Plan 05: Partner Znalosti screens Summary

**A Partner of a client gets an ungrouped Znalosti item, a flat read-only list of the own client's shared articles with one escaped title filter, and a read-only detail with the rendered body and its images, all on the one scoped model query; every non-visible case is the same 404, also on a Livewire update of an open detail.**

## Accomplishments

- `PartnerKnowledgeResource` (R-23-05-1 to R-23-05-3): `#[AccessRule(Audience::PartnerAllowed)]`, slug `my-knowledge`, sort 40 (after Moje projekty 10, Moje úkoly 20, Faktury 30), no group, no badge, book icon, `canAccess()` only for a Partner with a client. `getEloquentQuery()` is not overridden.
- Table: columns Název (clamped to two lines, full title in the tooltip), Projekt (dash placeholder), Změněno (date); none sortable, searchable or toggleable. Query selects only id, title, edited_at, project_id plus `project:id,name` and orders by change date desc, Czech collation on the title, then id. One filter Název above the table through `AccentInsensitiveSearch::where()` (escapes % and _), at most 200 characters, kept in the query string by `ListRecords` itself (PD-23-10). Two empty states and the `clearTitleFilter` empty-state action (visible only with a filter value, calls `resetTableFiltersForm()`), `paginated([10, 25, 50])` with a default of 25.
- Detail: infolist of View and Section components only (meta view, then the body through `KnowledgeMarkdown` and `ArticleImages::forBody`, the same renderer and image context as the Admin view). `ViewPartnerKnowledge` overrides `authorizeAccess()` to `abort_unless(canView($record), 404)` (runs on mount and every hydrate), returns an escaped heading span with `overflow-wrap:anywhere`, no header action, and an empty `mutateFormDataBeforeFill()`.
- Declarations (R-23-05-6): matrix row and the four field surfaces (`table` title, project.name, edited_at; `filters` title; `infolist` and `form` empty), route walk row `'my-knowledge'` (shared general canary) plus docblock, channel probe row.
- `PartnerKnowledgeScreensTest`: 21 cases (tracer behaviour, order, accent and case folding, literal % and _, query-string filter and 200-character rule, both empty states and the clear action, pagination, one-row table without count text, no body column and no action, long title and dash, detail without internals, wrapped and escaped heading, hostile corpus against the Admin rendering, image loading and foreign image as alt text, every 404 state, Livewire 404 after withdrawal, empty Livewire snapshot, accounts without client or role and guest).

## Task Commits

1. Task 1 (tracer): `1d1401a8` feat(knowledge): add the Partner Znalosti list and detail
2. Task 2: `bb9f56a2` test(knowledge): prove the Partner Znalosti list contract (also the simple-pagination change)
3. Task 3: `f0faaa13` test(knowledge): prove the Partner Znalosti detail and every 404

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 2 - Missing critical functionality] Simple pagination mode on the list**
- **Found during:** Task 2
- **Issue:** The plan requires "one shared article renders a one-row table with no count text" (T-23-20, count side channel). Reading `vendor/filament/support/.../pagination/index.blade.php` shows the default pagination always renders an overview (Czech: "Zobrazuji 1 výsledek", "Zobrazuji 1 až 25 z 30 výsledků") whenever there is a row, so `paginated([10, 25, 50])` alone would print a count of the shared articles.
- **Fix:** added `->paginationMode(PaginationMode::Simple)` after `paginated([10, 25, 50])` (previous/next buttons and the page-size select stay, no total, no COUNT query). Acceptance grep `paginated([10, 25, 50])` still prints 1.
- **Files modified:** app/Filament/Partner/Resources/PartnerKnowledgeResource.php
- **Commit:** bb9f56a2

**2. [Convention] Dark variant of the meta line colour**
- **Issue:** R-23-05-5 asks for inline styles only, with the colour gray-600 and a dark variant gray-400, but an inline style cannot carry a dark variant, and the compiled knowledge CSS cannot be rebuilt in a worktree.
- **Fix:** the Blade view carries a tiny scoped `<style>` block (`.kokpit-partner-meta` and `.dark .kokpit-partner-meta`); everything else is inline. No raw echo is used, so the raw-echo Arch test is unaffected. A later plan may move the two rules into `resources/css/kokpit-prose.css`.
- **Commit:** 1d1401a8

## Verification Status

Per the project rule (worktrees share the database) no Pest run, migration or PHPStan run happened here. Done in the worktree: `php -l` on every touched PHP file, Pint (passed on every touched file; it changed `static::` to `self::` in the view page), the plan's grep acceptance checks (slug 1, `Audience::PartnerAllowed` 1, `isGloballySearchable = false` 1, matrix table surface 1, probe row 1, meta key 1, `FiltersLayout::AboveContent` 1, `AccentInsensitiveSearch::where(` 1, `paginated([10, 25, 50])` 1, `getNavigationBadge` 0 in the resource, `authorizeAccess` 1, `canView($this->getRecord()), 404)` 1, `mutateFormDataBeforeFill` 1, `overflow-wrap:anywhere` 1, 21 `it(` cases), `scripts/check-sensitive.sh` and the lefthook hook on every commit.

The tracer gate (task 1, `<verify>` re-run end to end) could not run for the same reason: the first automated verify (lint and greps) passed, the Pest verify is post-merge.

To run after the wave 2 merge on the HEAD branch in DDEV, one process at a time, never `--parallel`:

`ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php tests/Isolation/RouteWalkTest.php tests/Audit/PartnerActionsTest.php tests/Audit/AccessMatrixTest.php tests/Arch/PanelRegistryTest.php tests/Arch/KnowledgeSeamTest.php tests/Feature/Knowledge/KnowledgeArticleResourceTest.php tests/Feature/Search/AccentInsensitiveSearchTest.php`, then `--testsuite=Audit`.

Points worth watching in that run (assertions written without being able to run them):
- `callTableEmptyStateAction` does not exist in Filament's testing helpers, so the clear action is proven by the empty-state texts plus `call('resetTableFiltersForm')` (the method the action calls); the action wiring itself is not exercised.
- The 201-character rule is asserted as `getMaxLength() === 200` on the filter input, not as a validation error.
- `Livewire::test(...)->call('$refresh')` after the withdrawal is expected to raise `NotFoundHttpException` (caught) or a 404 status; the test also accepts `ModelNotFoundException`.
- The hostile-body test switches the signed-in user (Admin, then Partner) inside one test.
- `tests/Isolation/KnowledgeScreensTest.php` and `tests/Feature/Knowledge/KnowledgeNavigationTest.php` still encode "a Partner has no Znalosti entry"; they stay red until 23-06 (recorded interim state, research Pitfall 1).

## Known Stubs

None.

## Threat Flags

None. The two new routes sit behind the panel login and use only the scoped model; threats T-23-16 (404 on mount and hydrate), T-23-17 (explicit select, empty form fill, declared field surfaces), T-23-18 (one renderer, escaped heading, `{{ }}` only) and T-23-20 (no badge, simple pagination) are mitigated as planned.

## Self-Check: PASSED

- Files exist: resource, two pages, meta view, test file, and the three modified declaration files.
- Commits `1d1401a8`, `bb9f56a2`, `f0faaa13` are ancestors of HEAD.
