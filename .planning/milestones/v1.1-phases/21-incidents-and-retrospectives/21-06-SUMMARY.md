---
phase: 21-incidents-and-retrospectives
plan: 06
subsystem: ui
tags: [filament, livewire, knowledge, incidents, datetime-picker, partner-matrix, route-walk]
status: complete

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "21-01 SaveArticle::createOfKind, ArticleKindColumns::incident, IncidentDetails, IncidentTime; 21-02 reusable article pages and ArticleScreens; 21-03 Czech copy; 21-05 CanaryRegistry::canaryArticleId"
provides:
  - "IncidentResource: Admin-only incident list, create, hub, edit and version screens under /incidents"
  - "IncidentResource::metadataFields() (zone select, wall-time picker, severity, status, affected system) for the details modal of 21-11"
  - "filament.knowledge.incident-meta Blade view (metadata block of the hub)"
  - "Partner matrix row and route-walk rows for the incidents resource, version route list in both walks"
affects: [21-11, 21-12, 21-14, 21-15, 21-16]

tech-stack:
  added: []
  patterns:
    - "A second resource registers the reused view, edit, versions, version and compare pages as final one-line subclasses that only set `$resource`"
    - "Create screen composes a different form than the edit screen through a resource createForm() and a page form() override"
    - "Zone-aware time entry: DateTimePicker with a timezone() closure reading the chosen zone; the state cast dehydrates to the application zone (UTC)"

key-files:
  created:
    - app/Filament/Resources/IncidentResource.php
    - app/Filament/Resources/IncidentResource/Pages/ListIncidents.php
    - app/Filament/Resources/IncidentResource/Pages/CreateIncident.php
    - app/Filament/Resources/IncidentResource/Pages/ViewIncident.php
    - app/Filament/Resources/IncidentResource/Pages/EditIncident.php
    - app/Filament/Resources/IncidentResource/Pages/ListIncidentVersions.php
    - app/Filament/Resources/IncidentResource/Pages/ViewIncidentVersion.php
    - app/Filament/Resources/IncidentResource/Pages/CompareIncidentVersions.php
    - resources/views/filament/knowledge/incident-meta.blade.php
    - tests/Feature/Knowledge/IncidentScreensTest.php
  modified:
    - tests/Support/PartnerMatrix.php
    - tests/Support/ChannelProbe.php
    - tests/Isolation/RouteWalkTest.php

key-decisions:
  - "The edit form has no metadata fields: a metadata change is never part of the versioned save (PD-4); the create form prepends the details section through IncidentResource::createForm()"
  - "No explicit slug: Filament derives `incidents` from the resource class name, so the route names are filament.admin.resources.incidents.*"
  - "Create page notifies with the INC reference and, for an acknowledged Ambiguous finding, adds the existing saved_sensitive text as the body"
  - "The create screen does not prefill client or project from the query string (the article create screen does, for the client and project tabs); incidents have no such entry link"

patterns-established:
  - "metadataFields() as a public static list so a details modal can reuse the same fields"

requirements-completed: [INC-01, INC-04, INC-06]

duration: 55min
completed: 2026-11-28
commits: 3
plan_head_before: e3422834fe58cb87d9a9cb8fae51eee59f3f70bb
plan_head_after: e600148f47f7ed8c9f81d3b086ee4987ebca52d5
actuals:
  tokens: 21000
  tasks: 3
  commits: 3
---

# Phase 21 Plan 06: Incident screens Summary

**The Admin creates, lists, reads, edits and versions incidents from Znalosti > Incidenty on the reused article pages, with the occurrence time entered as wall-clock time in a chosen IANA zone and stored as UTC, and the whole resource declared closed to Partners in the matrix and both route walks.**

## Performance

- **Tasks:** 3 of 3 (1 tracer, 2 auto)
- **Files:** 10 created, 3 modified
- **Verification state:** worktree only (`php -l` on every touched PHP file, the plan greps, `scripts/check-sensitive.sh`, and the pre-commit hook with sensitive-content and gitleaks on every commit). No Pest run, no migration and no browser check happened here (project rule: worktree). All the Pest commands of the plan run after the wave 2 merge.

## Accomplishments

- `IncidentResource` (final, `AdminOnly` rule, `ArticleScreens`, `InKnowledgeGroup`, sort 20, exclamation-triangle icon): both Eloquent queries drop the soft-delete scope and filter `kind = incident`, so a general article or a sub-page id under an incident URL answers 404. List columns number, title, occurrence time (`IncidentTime::format`, own zone named), severity and status badges, affected system, archived badge; filters severity, status and the archived switch; default sort newest occurrence first; the body is never selected. `metadataFields()` returns the zone select, wall-time picker, severity, status and affected system.
- Zone handling confirmed in vendor code: `DateTimePicker` hydrates and dehydrates through `DateTimeStateCast`, which treats the wall time as being in the picker's `timezone()` and converts to `config('app.timezone')` (UTC) on dehydrate, formatted `Y-m-d H:i`. `IncidentDetails` reads that text as UTC, so a skipped hour in Prague (2026-03-29 02:30) lands at 01:30 UTC and Auckland 14:05 on 2026-11-27 at 01:05 UTC. An unknown zone falls back to the default zone for the picker only; `IncidentDetails::from` and the select's own `in` rule refuse it with a field error.
- `CreateIncident` mirrors the article create screen (secret guard with save-anyway, image uploads, refused-write notice, unsaved-changes alert), saves through `SaveArticle::createOfKind(... ArticleKindColumns::incident(IncidentDetails::from(...)) ...)` inside `runGuarded` and `withFormErrors`, notifies `Incident INC-NNNN vytvořen` and redirects to the hub. The form has no folder field.
- `ViewIncident` (title `INC-0001 · <title>`), `EditIncident`, `ListIncidentVersions`, `ViewIncidentVersion`, `CompareIncidentVersions` are one-line subclasses of the 21-02 reusable pages. Research assumption A2 held in code review: no override was needed; the fallback of the plan was not used.
- Blade `filament.knowledge.incident-meta`: number, severity and status badges, occurrence time, affected system, version, edit time, sensitive and archived badges, client, project and knowledge tags; escaped echoes only.
- Declarations: `IncidentResource::class` row in `PartnerMatrix::panelClasses()`, an `'incidents'` row in `ChannelProbe::walkResourceMap()` (id from `CanaryRegistry::canaryArticleId(ArticleKind::Incident, ...)`) and in `RouteWalkTest::walkedResourceMap()`, and the version parameter rule of both walks now accepts the knowledge-articles and the incidents version route name (the version-route test also proves the incidents route).
- `tests/Feature/Knowledge/IncidentScreensTest.php`: 22 cases written for create (UTC storage, numbering, DST gap, far zone, Blocking and Ambiguous guard, field errors, no folder field), list (only incidents, columns, order, filters, archived switch, empty state), edit (version 2, metadata untouched, stale refusal, form fields), versions (URLs, sub-navigation, active pattern, restore redirect), cross-kind 404 both ways, archived hub, and Partner refusal on every URL with and without a client.

## Task Commits

1. **Task 1 (tracer): incident list, create screen and hub** - `bc779fa5` (feat)
2. **Task 2: edit and version screens on the reused pages** - `8c01f63a` (feat)
3. **Task 3: matrix and route-walk declarations, Partner cases** - `e600148f` (test)

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 3 - Blocking, ordering] `getPages()` registers all seven pages in the Task 1 commit**
- **Found during:** Task 1
- **Issue:** The plan says Task 1 registers at least index, create and view. I wrote the final `getPages()` and `getRecordSubNavigation()` once, which names the four Task 2 page classes before they exist. The Task 1 commit alone therefore references classes that arrive in the Task 2 commit. The tree is complete after Task 2; nothing in between was released or run.
- **Fix:** none needed after the fact; noted so a bisect through the three commits does not surprise anyone.
- **Commits:** bc779fa5, 8c01f63a

**2. [Rule 2 - Scope] Guest redirect case dropped**
- **Found during:** Task 3
- **Issue:** A guest-redirect test was written for the incident URLs but removed: the plan's behavior list does not ask for it, the general article screens already carry that case in `tests/Isolation/KnowledgeScreensTest.php`, and clearing the signed-in user inside a Livewire-flavoured test file risks a false failure I cannot run here.
- **Files modified:** tests/Feature/Knowledge/IncidentScreensTest.php

No other deviations. No auth gates.

## Known Stubs

None.

## Threat Flags

None. The plan's register (T-21-15 to T-21-18) is covered: `AdminOnly` rule with 403 in every mount through `static::getResource()::canAccess()` (the reused pages) and `IncidentResource::canAccess()` (list, create), the matrix and both route walks, the kind filter in both queries, `IncidentDetails::from` validation plus the folder refusal of `ArticleKindColumns`, and escaped echoes only in the metadata view.

## Notes for the post-merge run and the next plans

- Run after the wave 2 merge, one Pest process at a time, never `--parallel`: `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/IncidentScreensTest.php tests/Feature/Knowledge/ArticleVersionsPageTest.php tests/Feature/Knowledge/KnowledgeListFiltersTest.php tests/Isolation/RouteWalkTest.php tests/Isolation/KnowledgeScreensTest.php tests/Arch tests/Audit/AccessMatrixTest.php`, then the `Audit` suite. Static analysis in DDEV too; PHPStan was not available here.
- Points to watch on that first run: the tests are unrun. The `KnowledgeSeamTest` search-flag rule only inspects `KnowledgeArticleResource`; `IncidentResource` declares no flag of its own, so it should stay non-searchable. The `canViewForRecord` of the history relation manager is unchanged. `pint --test` from the main checkout reports its three style fixers (unary operators, `self` in a final class) also on the untouched `KnowledgeArticleResource`, so I kept the repository's existing `static::` style rather than the tool's output; if CI's pint disagrees, run the formatter once.
- Human check (collected for the end of the phase): in DDEV open Znalosti > Incidenty > Nový incident, switch the zone between Pacific/Auckland and Europe/Prague with a time entered, save, and confirm the picker keeps the wall time on a zone change and that hub and list show the time followed by `(Europe/Prague)`. The picker keeps its stored state string when the zone select changes; I could not observe the browser behaviour here.
- 21-11 and 21-14 extend `ViewIncident` (four sections, sub-pages) and reuse `IncidentResource::metadataFields()` for the details modal. The metadata block receives `severityLabel`, `statusLabel`, `occurred` and `affectedSystem` as view data from `IncidentResource::infolist()`.

## Self-Check: PASSED

- Files exist: all ten created files and the three modified ones; `php -l` clean on each.
- Commits `bc779fa5`, `8c01f63a`, `e600148f` are ancestors of HEAD; `git rev-list --count` from the base prints 3.
- Plan greps: `ArticleKind::Incident` 2 in the resource, `classificationSection(withFolder: false)` 1, `function metadataFields` 1, `{!!` 0 in the metadata view, `extends EditKnowledgeArticle` 1, `extends CompareArticleVersions` 1, `extends ListArticleVersions` 1, `SelectFilter::make('severity')` 1, `IncidentResource::class =>` 1 in the matrix, `'incidents' =>` 1 in each walk, `filament.admin.resources.incidents.version` present in both walk files.
- Not verified here (needs the merged tree and DDEV): every Pest run, PHPStan, the browser check.
