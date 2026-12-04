---
phase: 21-incidents-and-retrospectives
plan: 14
subsystem: ui
tags: [filament, livewire, incidents, sub-pages, breadcrumb, partner-matrix, route-walk]
status: complete

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "21-07 AddIncidentPage and ArticleKindColumns::incidentPage; 21-11 the incident hub page with embedded sections; 21-12 the reused-page pattern and RetrospectiveResource; 21-02 the reusable article pages and ArticleScreens; 21-05 CanaryRegistry canary sub-page"
provides:
  - "IncidentPageResource: Admin-only resource for incident sub-pages with view, edit, versions, version and compare pages and no index or create page (no navigation entry, no list)"
  - "BelongsToIncidentHub breadcrumb concern: Incidenty > INC-NNNN . title > page > screen on every sub-page screen"
  - "Hub section 'Podstranky' on ViewIncident: sub-pages grouped by type in the fixed order, archived ones with the badge, and the addPage dialog that creates an empty page and opens its edit screen"
  - "PartnerMatrix, ChannelProbe and RouteWalkTest declarations of the incident-pages resource, and PanelInventory::requestUrl() opening a resource without an index page on its canary row"
affects: [21-15, 21-16]

tech-stack:
  added: []
  patterns:
    - "A resource with no index page: getPages() lists only record pages, so HasNavigation yields no item; the breadcrumb is replaced as a whole because the stock one starts with the resource index URL"
    - "A reused article edit page for a kind without classification overrides only articleFormData() and articleInput() (classification left null = keep stored)"
    - "A page-level Section with key 'pages' and a header Action; tests reach it as TestAction::make('addPage')->schemaComponent('pages', schema: 'content')"

key-files:
  created:
    - app/Filament/Resources/IncidentPageResource.php
    - app/Filament/Resources/IncidentPageResource/Concerns/BelongsToIncidentHub.php
    - app/Filament/Resources/IncidentPageResource/Pages/ViewIncidentPage.php
    - app/Filament/Resources/IncidentPageResource/Pages/EditIncidentPage.php
    - app/Filament/Resources/IncidentPageResource/Pages/ListIncidentPageVersions.php
    - app/Filament/Resources/IncidentPageResource/Pages/ViewIncidentPageVersion.php
    - app/Filament/Resources/IncidentPageResource/Pages/CompareIncidentPageVersions.php
    - resources/views/filament/knowledge/incident-pages.blade.php
    - tests/Feature/Knowledge/IncidentPagesTest.php
  modified:
    - app/Filament/Resources/IncidentResource/Pages/ViewIncident.php
    - resources/views/filament/knowledge/article-meta.blade.php
    - tests/Support/PartnerMatrix.php
    - tests/Support/ChannelProbe.php
    - tests/Isolation/RouteWalkTest.php
    - tests/Support/PanelInventory.php

key-decisions:
  - "The breadcrumb is [incidents index, hub view, the sub-page's own view, the screen]: the plan named the first, second and last entry; the sub-page link between them is added because the stock Filament record breadcrumb has it and the edit, versions and compare screens would otherwise lose the way back to the page's view"
  - "The page type is shown as a badge in the shared article-meta view through an optional pageTypeLabel variable (absent for every other kind), instead of a second view or a subheading"
  - "No new Czech copy: every text used already exists in the 21-03 table (knowledge.incident_pages.*, knowledge.incidents.sections.pages, knowledge.incident_entries.notifications.failed), so KnowledgeLangTest needs no change"
  - "The hub groups are built in PHP by usort on [IncidentPageType::sortOrder(), created_at with microseconds, id]; no SQL ordering is derived from input"

patterns-established:
  - "PanelInventory::noIndexRecordId(): a resource without an index page opens its view page on the canary row of its kind; an unknown no-index resource throws LogicException so a new one is looked at on purpose"

requirements-completed: [INC-03, INC-06]

duration: 70min
completed: 2026-11-28
commits: 3
plan_head_before: e2153a16474d2f6265d532fbe45963510201c09b
plan_head_after: f968d7373ccffbf1ccffb2d90fd426ba466801f1
actuals:
  tokens: 18000
  tasks: 3
  commits: 3
---

# Phase 21 Plan 14: Incident sub-pages Summary

**Incident hubs now have sub-pages of six types: an add dialog and a type-grouped list on the hub, and an index-less Admin-only resource whose view, edit and version screens are the reused article pages with a breadcrumb back to the hub, declared closed to Partners in the matrix, both route walks and the panel inventory.**

## Performance

- **Tasks:** 3 of 3 (1 tracer, 2 auto)
- **Files:** 9 created, 6 modified
- **Verification state:** worktree only. `php -l` on every touched PHP file, `pint --test` (clean on `app/Filament` and the touched tests), the plan greps (all print the expected counts), `scripts/check-sensitive.sh` on every touched test file, and the pre-commit hook (sensitive-content, gitleaks) on every commit. No Pest run, no PHPStan run (the worktree has no `vendor` and no database), no migration and no browser check happened here (project rule). The tracer gate was therefore verified at the static level only; every Pest command of the plan runs after the wave 5 merge.

## Accomplishments

- **Resource (R-21-14-1).** `IncidentPageResource` is `final`, `#[AccessRule(Audience::AdminOnly)]`, uses `ArticleScreens` and `EnforcesResourceAccessRule`, and both queries remove only the `SoftDeletingScope` and filter `kind = incident_page`. `canCreate()` is false; `getPages()` registers `view`, `edit`, `versions`, `compare` (before `version`) and `version` only, so `HasNavigation::getNavigationItems()` returns `[]` and the slug `incident-pages` never reaches the menu. The form has the two guard callouts, the title, the editor tabs with `editorField('body')`, the loading indicator, the image notice and the sensitive toggle, and no classification section. The infolist is the article meta line (with the page type badge) and the prose of the body. Relations are the history and images managers; the sub-navigation is view, edit (not for an archived page) and versions.
- **Pages (R-21-14-2).** `ViewIncidentPage`, `EditIncidentPage`, `ListIncidentPageVersions`, `ViewIncidentPageVersion` and `CompareIncidentPageVersions` are thin `final` subclasses of the reused article pages, each using `BelongsToIncidentHub`. `EditIncidentPage` overrides only `articleFormData()` (no classification keys) and `articleInput()` (classification null, so the save path keeps the stored one).
- **Breadcrumb (R-21-14-3, D-11).** `BelongsToIncidentHub::getBreadcrumbs()` replaces the stock breadcrumb (which starts with the resource index URL that does not exist): incidents index, the hub's view URL labelled `INC-NNNN . title` (hub read with archived rows included), the sub-page's own view URL, then the screen's own breadcrumb.
- **Hub section and dialog (R-21-14-4, R-21-14-5; D-08 to D-10, PD-4).** `ViewIncident::content()` gets a `Section` keyed `pages` after the description and before the history and images tabs. Its view `filament.knowledge.incident-pages` shows the groups built by `pageGroups()` (archived pages included with the badge, sorted in PHP by `IncidentPageType::sortOrder()`, creation time with microseconds, then id), or `knowledge.incident_pages.empty`. The header action `addPage` has a live type select (overview default) and a title that follows the type while it is empty or still the label of the previous type; the body repeats `abort_unless(IncidentResource::canAccess(), 403)`, calls `AddIncidentPage::handle()`, maps field errors to `mountedActions.0.data.<field>`, turns a write failure into a danger notice with the dialog kept open and redirects to the new page's edit URL. It is hidden while the hub is archived.
- **Declarations (R-21-14-6, D-19, INC-06).** `PartnerMatrix` row for `IncidentPageResource` (admin true, partner false); `ChannelProbe::walkResourceMap()` and `RouteWalkTest::walkedResourceMap()` rows `incident-pages` from the canary sub-page id; the incident-pages version route added to both version-route lists and to the version-route test; `PanelInventory::requestUrl()` opens a resource without an `index` page on its view page for the canary row through `noIndexRecordId()`, which throws `LogicException` for an unknown no-index resource.
- **Tests.** `tests/Feature/Knowledge/IncidentPagesTest.php`, 22 cases written, none run here: the add dialog and its title behaviour, creation and redirect, many pages of one type, an empty title as a field error, save as version 2, the Blocking guard callout, the edit form fields, the breadcrumb and the hub link, the view screen, the add action on active and archived hubs, hub grouping and order, version screens and Verze as the active item, restore redirect, archive and restore without a hub cascade, 404 across kinds, no list or navigation entry and no index page, Partner 403 on every screen URL (with and without a client) and guest redirect, Partner refusal of the mounted screens and the hub, the matrix declaration with observed access for both roles, and the panel inventory case including the unknown no-index resource.

## Task Commits

1. **Task 1 (tracer): sub-pages with a hub dialog and edit screen** - `e59b0e2` (feat)
2. **Task 2: version screens and ordering tests** - `87e3f13` (feat)
3. **Task 3: declarations in every audit** - `f968d73` (test)

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 2 - Missing critical functionality] Breadcrumb also links the sub-page between the hub and the screen**
- **Found during:** Task 1
- **Issue:** R-21-14-3 names the index, the hub and "the page's own breadcrumb". On the edit, versions, version and compare screens the own breadcrumb is only the screen name ("Upravit", "Verze"), so there would be no link back to the sub-page's own view.
- **Fix:** The sub-page's view URL labelled with its title is added between the hub and the screen, exactly as the stock record breadcrumb does. The first two entries and the last one are those of the plan.
- **Files modified:** app/Filament/Resources/IncidentPageResource/Concerns/BelongsToIncidentHub.php
- **Commit:** e59b0e2

**2. [Rule 3 - Blocking, shared view] The page type badge needed an optional variable in the shared article-meta view**
- **Found during:** Task 1
- **Issue:** R-21-14-1 asks for the article meta line plus the page type label, and `article-meta.blade.php` (not in the plan's file list) is the one meta view; the other meta views are incident- or retrospective-specific.
- **Fix:** The view reads an optional `pageTypeLabel` (null for every other caller) and shows it as a badge after the edit time. No other kind passes it, so nothing else changes.
- **Files modified:** resources/views/filament/knowledge/article-meta.blade.php
- **Commit:** e59b0e2

**Total deviations:** 2 auto-fixed (1 missing functionality, 1 blocking). **Impact:** none on scope; both are small and keep the stock Filament behaviour.

## Issues Encountered

- **Nothing was run.** The worktree has no `vendor` and no database, so PHPStan and every Pest run are deferred to the merged tree. Where behaviour depends on Filament internals I read the vendor sources of the main checkout instead: the action resolver for a component in the page's own `content` schema (`schemaComponent('pages', schema: 'content')`), the default testing schema of `ViewRecord` (`infolist`, which is why the test names the `content` schema explicitly), the `$old` argument of `afterStateUpdated`, the stock `getBreadcrumbs()` and `HasNavigation::getNavigationItems()`.
- **Points the first real run should look at:** (1) the add dialog tests set `mountedActions.0.data.type` directly to fire the live `afterStateUpdated`; if the data path differs, the title-follows-type test needs the real path; (2) the header action of a section inside a page `content()` schema resolves only if the schema is named `content` (assumed from `getSchema('content')`); (3) the fixture `created_at` overrides in the grouping test rely on `forceFill()->save()` keeping a dirty `created_at`; (4) `Auth::forgetGuards()` as the way to become a guest in the middle of a test that started as the Admin; (5) an anonymous `Resource` subclass in the panel inventory test (a `Resource` with no abstract methods is assumed).
- **Post-merge commands (one Pest process at a time, never `--parallel`):** `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/IncidentPagesTest.php tests/Feature/Knowledge/IncidentScreensTest.php tests/Feature/Knowledge/IncidentHubSectionsTest.php tests/Feature/Knowledge/KnowledgeLangTest.php`, then `tests/Isolation/RouteWalkTest.php tests/Arch tests/Audit/AccessMatrixTest.php`, then `--testsuite=Audit`; and PHPStan level 8 plus `pint --test` on the merged tree.
- **Human check (end of phase):** on an incident hub add an overview, two reports and a runbook, rename one report, archive the runbook, open each from the hub and use the breadcrumb back; there must be no sub-page entry in the Znalosti menu.

## Known Stubs

None.

## Threat Flags

None beyond the plan's register. T-21-46 (Partner reaching a sub-page URL or the dialog): the resource is `AdminOnly` with a 403 in every reused mount, the dialog body repeats `abort_unless(IncidentResource::canAccess(), 403)` and `AddIncidentPage` authorises; the matrix, both route walks and the panel inventory declare it. T-21-47 (a sub-page reached through another URL or listed): the kind filter on both queries of both resources, no index page, 404 and list tests. T-21-48 (forged type or ordering): the type is validated by `AddIncidentPage` against the enum and the order is computed in PHP from the enum. T-21-49 (stored XSS through titles): the hub view uses only escaped echoes (no raw echo, the plan grep prints 0).

## Next Phase Readiness

- 21-15 and 21-16 can rely on `IncidentPageResource` being declared everywhere and on `PanelInventory::requestUrl()` handling a resource without an index page. 21-16 proves the every-kind list exclusion across the Knowledge tabs and the folder tree (this plan proves the incident list, the article list and the navigation).

## Self-Check: PASSED

- Files exist: the nine created and six modified files (`php -l` clean, `pint --test` clean on `app/Filament` and the touched tests).
- Commits `e59b0e2`, `87e3f13` and `f968d73` are ancestors of HEAD; `git rev-list --count` from the base prints 3.
- Plan greps: `ArticleKind::IncidentPage` 2, `'index'` 0 and `classificationSection` 0 in the resource, `{!!` 0 in the hub view, `AddIncidentPage` in `ViewIncident`, `function getBreadcrumbs` in the concern, `sortOrder` 2 in `ViewIncident`, `use BelongsToIncidentHub;` 1 in the compare page, `extends ListArticleVersions` in the versions page, `IncidentPageResource::class =>` 1 in the matrix, `'incident-pages' =>` 1 in `ChannelProbe` and 1 in `RouteWalkTest`, `IncidentPageResource` 2 in `PanelInventory`.
- `scripts/check-sensitive.sh` clean on every touched test file.
- Not verified here (needs the merged tree and DDEV): every Pest run, PHPStan, the browser check of Task 3.
