---
phase: 21-incidents-and-retrospectives
plan: 02
subsystem: ui
tags: [filament, livewire, knowledge, refactor, trait, arch-test, markdown-editor]

requires:
  - phase: 19-folders-tags-and-version-history
    provides: versions, compare and restore screens and the classification section of an article
  - phase: 20-image-attachments
    provides: the image status line of the Markdown editor script
provides:
  - ArticleScreens trait shared by every knowledge resource (editor field, editor tabs, classification section with or without folder, guard callouts, preview, edit/archive/restore actions)
  - view, edit, versions, version and compare pages that resolve their resource through static::getResource() and are no longer final
  - EditKnowledgeArticle::articleFormData() and articleInput() hooks
  - ListArticleVersions::siblingPageRouteName() lookup through the resource's page registration
  - per-editor status timer in knowledge-editor.js
  - tests/Arch/KnowledgePageReuseTest.php
affects: [21-06 IncidentResource, 21-12 IncidentPageResource, 21-14 RetrospectiveResource, 21-15 four-field retrospective editor]

actuals:
  tokens: 9900
  tasks: 3
  commits: 3
plan_head_before: 4ee6cfd8145f4d2e99778f6c10203e7b832d7aaf
plan_head_after: cf17928af14cd14f1030b76cbeb5a8e060ad8110
commits: 3

tech-stack:
  added: []
  patterns:
    - "Shared Filament screen helpers live in one trait whose every URL is static::getUrl(), so a second resource gets its own routes"
    - "Reusable resource pages are non-final and reach their resource only through static::getResource()"
    - "Page hooks (articleFormData, articleInput) are the only override points of the edit page; the save still goes through SaveArticle::update()"

key-files:
  created:
    - app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
    - tests/Arch/KnowledgePageReuseTest.php
  modified:
    - app/Filament/Resources/KnowledgeArticleResource.php
    - app/Filament/Resources/KnowledgeArticleResource/Pages/ViewKnowledgeArticle.php
    - app/Filament/Resources/KnowledgeArticleResource/Pages/EditKnowledgeArticle.php
    - app/Filament/Resources/KnowledgeArticleResource/Pages/ListArticleVersions.php
    - app/Filament/Resources/KnowledgeArticleResource/Pages/ViewArticleVersion.php
    - app/Filament/Resources/KnowledgeArticleResource/Pages/CompareArticleVersions.php
    - app/Filament/Resources/KnowledgeArticleResource/Concerns/ManagesVersionActions.php
    - resources/js/knowledge-editor.js

key-decisions:
  - "Helpers moved into the trait are protected static (were private) so a using resource can compose them; the public static API of KnowledgeArticleResource is unchanged"
  - "KnowledgeArticleResource itself stays final: the other resources are siblings that use the trait, not subclasses"
  - "The editor status timer is keyed by the editor root element in a WeakMap instead of a module-level variable"
  - "The active route pattern of the versions page uses static::getRouteName() for itself, so a subclass keeps its own item active"

requirements-completed: [INC-03, RETRO-02]

coverage:
  - id: D1
    description: "View, edit, versions, version and compare screens resolve their resource statically and are subclassable, so another resource can register its own kind on the same machinery (D-11, D-17 groundwork)"
    requirement: "INC-03"
    verification:
      - kind: unit
        ref: "tests/Arch/KnowledgePageReuseTest.php"
        status: unknown
    human_judgment: false
  - id: D2
    description: "The general article screens behave exactly as before after the refactor"
    requirement: "INC-03"
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge (EditKnowledgeArticleTest, KnowledgeArticleResourceTest, ArticleVersionsPageTest, VersionComparePageTest and the other existing knowledge tests), run after the wave merge"
        status: unknown
    human_judgment: false
  - id: D3
    description: "Several Markdown editors on one screen keep separate image status state (groundwork for the four-field retrospective editor)"
    requirement: "RETRO-02"
    verification: []
    human_judgment: true
    rationale: "The editor script has no automated browser test; two editors on one page can only be checked by hand once the retrospective form (21-15) exists"

duration: 25min
completed: 2026-11-28
status: complete
---

# Phase 21 Plan 02: Reusable Article Screens Summary

**Article view, edit and version screens made reusable by every knowledge resource: one ArticleScreens trait, statically resolved resources, two edit-page hooks and a per-editor status timer, with no behaviour change for the general article.**

## Performance

- **Duration:** about 25 min
- **Completed:** 2026-11-28T14:53:00Z
- **Tasks:** 3
- **Files modified:** 10 (2 created, 8 modified)

## Accomplishments

- `ArticleScreens` trait holds the moved helpers (`editAction`, `archiveAction`, `restoreAction`, `previewHtml`, guard callouts, loading indicator, classification options, `classificationMeta`, `actor`) and the new ones: `editorField()`, `editorAttributes()`, `editorTabs()` and `classificationSection(bool $withFolder = true)`. `KnowledgeArticleResource::form()` now composes them and renders the same schema as before; the resource keeps its public static API (`previewHtml`, `editAction`, `archiveAction`, `restoreAction`).
- `ViewKnowledgeArticle`, `EditKnowledgeArticle`, `ListArticleVersions`, `ViewArticleVersion` and `CompareArticleVersions` are no longer final and reach their resource only through `static::getResource()` (22 hard-coded call sites replaced; the `$resource` declaration stays). `ManagesVersionActions` redirects the same way.
- `ListArticleVersions::siblingPageRouteName()` resolves the compare and version route names from the resource's page registration and throws `LogicException` for a resource without that page, so Verze stays active on a subclass's own screens.
- `EditKnowledgeArticle` gained `articleFormData()` and `articleInput()`; `handleRecordUpdate()` calls `articleInput()` inside the same `withFormErrors` closure, so a field error still lands under its field and the save still passes the locked version and redaction number.
- `knowledge-editor.js` keeps the "done" status timer per editor in a `WeakMap` keyed by the editor root, instead of a module-level variable. Nothing else in the script changed and it still holds no non-ASCII text.
- `tests/Arch/KnowledgePageReuseTest.php`: token-scan rules (no `KnowledgeArticleResource::` outside the `$resource` line, no `final` class, no pinned sibling route names), each with a self-check fixture. Verified in the worktree with a throwaway harness: the real files are clean and every violation fixture is reported.

## Task Commits

1. **Task 1: tracer, shared trait and static resource on view and edit** - `5785634` (refactor)
2. **Task 2: version screens follow the page's own resource** - `18b1c9b7` (refactor)
3. **Task 3: per-editor status and the reuse arch test** - `cf17928a` (test)

## Deviations from Plan

None - plan executed exactly as written.

Small choices inside the plan's latitude: helpers that were `private static` in the resource became `protected static` in the trait (a using resource must be able to call them); `ListArticleVersions` uses `static::getRouteName()` rather than `self::` for its own route, which behaves the same and reads clearer for a subclass; the status timer map is named `statusTimers` because the acceptance check greps the literal `var doneTimer`.

## Verification Status

Run in the worktree (CLAUDE.md: no DB, no migrations, no Pest here):

- `php -l` clean on every touched PHP file and on the new arch test; `node --check resources/js/knowledge-editor.js` exits 0.
- All acceptance greps pass: `trait ArticleScreens` 1, `use ArticleScreens;` 1, `function editorField` 1, `function articleInput` present, `function siblingPageRouteName` present, `KnowledgeArticleResource::` outside `$resource` lines 0 in all five pages and the concern, `CompareArticleVersions::getRouteName` 0, `^final class` in `ListArticleVersions` 0, `var doneTimer` 0, `it(` count 6 (at least 4 required).
- `scripts/check-sensitive.sh` and gitleaks ran in the pre-commit hook on every commit and were clean.

NOT run here, to be run after the merge of wave 1 on the HEAD branch, one Pest process at a time, never `--parallel`:

1. `ddev exec php artisan filament:assets` (publishes the changed editor script)
2. `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge tests/Isolation/KnowledgeScreensTest.php tests/Isolation/KnowledgeTabsTest.php tests/Arch/KnowledgePageReuseTest.php tests/Arch/KnowledgeSeamTest.php tests/Arch/PanelRegistryTest.php`
3. Static analysis in DDEV. Point worth watching: PHPStan level 8 on `static::getResource()::editAction(...)` (Filament types `getResource()` as a plain `class-string`) and on the `@phpstan-require-extends Resource` tag of the trait; I could not run PHPStan here. If it objects, the fix is a `@var class-string<KnowledgeArticleResource>` hint at the call sites, not a revert.

## Threat Model Notes

- T-21-05 (wrong resource's access check): every `mount()` of the five pages now calls `static::getResource()::canAccess()`; the arch test forbids a hard-coded resource; KnowledgeScreensTest (Partner 403) is in the post-merge run.
- T-21-06 (record of another kind): unchanged here, record binding stays on each resource's `getRecordRouteBindingEloquentQuery`; proven per resource in 21-06, 21-12 and 21-14.
- T-21-07 (edit hook skipping stale or guard check): `articleInput()` only builds the `ArticleInput`; `SaveArticle::update()` still receives the locked `loadedVersion` and `loadedRedactionNo`.

## Known Stubs

None.

## Threat Flags

None - no new endpoint, route, auth path or schema change.

## Issues Encountered

None.

## Next Phase Readiness

Ready for the plans that register a second resource on these pages (21-06 IncidentResource is the decisive proof of the page-reuse assumption A2; 21-15 for several editors on one screen, A4). `CreateKnowledgeArticle` and `ListKnowledgeArticles` were deliberately left as they are.

## Self-Check: PASSED

- FOUND: app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
- FOUND: tests/Arch/KnowledgePageReuseTest.php
- FOUND commits 5785634, 18b1c9b7, cf17928a (ancestors of HEAD)
