---
phase: 21-incidents-and-retrospectives
plan: 15
subsystem: ui
tags: [filament, livewire, knowledge, retrospectives, secret-guard, markdown-editor, images]
status: complete

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "21-02 reusable edit page, ArticleScreens helpers and per-editor script state, 21-03 RetrospectiveSections and Czech copy, 21-12 RetrospectiveResource and ViewRetrospective"
provides:
  - "EditRetrospective: four Markdown editors (Popis a výstup, Co se povedlo, Co jsme se naučili, Co udělat lépe) over the one stored body, saved through the inherited SaveArticle::update"
  - "RetrospectiveResource::form(), edit page registration, edit row action, Upravit in the sub-navigation of a live retrospective"
  - "GuardsSecrets hooks guardedBody() and guardFindingText() with the old behaviour as default"
  - "Section-aware guard findings and refusals under the editor of the offending section"
affects: [21-16]

tech-stack:
  added: []
  patterns:
    - "A page that shows one stored body in several fields overrides articleFormData(), articleInput(), guardedBody() and guardFindingText() and nothing else"
    - "Oversized input is refused on the raw lengths before any parser sees it, also in the public saveAnyway() path"

key-files:
  created:
    - app/Filament/Resources/RetrospectiveResource/Pages/EditRetrospective.php
    - tests/Feature/Knowledge/EditRetrospectiveTest.php
  modified:
    - app/Filament/Resources/RetrospectiveResource.php
    - app/Filament/Resources/RetrospectiveResource/Pages/ViewRetrospective.php
    - app/Filament/Resources/KnowledgeArticleResource/Concerns/GuardsSecrets.php

key-decisions:
  - "GuardsSecrets::guardFindingText(string $rule, int $line) receives the rule key and translates it itself, so the default and the retrospective override share one contract"
  - "A composed body that is only pushed over the limit by the four headings is mapped from ArticleInput's body error to the too_long error under the longest section; a raw sum over the limit is refused before the parser runs"
  - "guardedBody() returns an empty string for an uncomposable or oversized set of texts, so no acknowledgment can match and the save refuses the section instead"
  - "The empty-body link on the retrospective view now points to the edit screen (the earlier null was a placeholder for this plan)"

patterns-established:
  - "Finding lines are mapped with RetrospectiveSections::locate() on the normalised composed body; a finding that cannot be placed keeps the general wording"

requirements-completed: [RETRO-02]

duration: 35min
completed: 2026-11-28
commits: 3
plan_head_before: e2153a16474d2f6265d532fbe45963510201c09b
plan_head_after: fceaa315d1494cfed97beeb5a9dd1c21dda90ca8
actuals:
  tokens: 12000
  tasks: 3
  commits: 3
---

# Phase 21 Plan 15: Retrospective edit screen Summary

**The Admin edits a retrospective in four fixed Markdown sections that compose into one body saved through the ordinary article save, so versions, the stale check, the secret guard and images work unchanged, with refusals shown under the offending section and guard findings that name the section and the line inside it.**

## Performance

- **Tasks:** 3 of 3 (1 tracer, 2 auto)
- **Files:** 5 (2 created, 3 modified)
- **Verification in the worktree:** `php -l`, `pint --test` (run from the shared checkout's vendor) and `scripts/check-sensitive.sh` are clean. Pest and PHPStan were not run here (database and vendor are outside the worktree, per project rules); they run after the wave merge.

## What was built

**Task 1 (tracer).** `RetrospectiveResource::form()` holds the guard callouts, the title, its own Psaní/Náhled tabs with four `editorField('section_<key>', <label>)` editors in `RetrospectiveSections::KEYS` order, the image notice and the sensitive toggle (no classification section). The preview renders the composed body through `previewHtml()`; a refused section shows its label and refusal text instead. `EditRetrospective extends EditKnowledgeArticle` fills the sections with `RetrospectiveSections::parse()` and composes them with `compose()` in `articleInput()`; the save, the stale check, versions and images are the inherited ones. The resource registers `edit` (`/{record}/edit`), the list gets an edit icon button, the sub-navigation gets Upravit unless archived, and `ViewRetrospective` shows the edit action first.

**Task 2.** `GuardsSecrets` gains `guardedBody()` (default: the `body` field, as before) and `guardFindingText()` (default: the current `finding` / `finding_without_line` wording). `EditRetrospective` overrides them: the composed body is what the save-anyway acknowledgment hashes, and a finding line is mapped to a section and an inner line through `locate()` on the normalised body, rendered with `knowledge.retrospectives.guard.finding`. A heading line, an unclosed fence or a NUL byte in a section, and a body over the limit, become field errors under the right editor with nothing saved.

**Task 3.** Tests prove the four editors carry every data attribute of the general editor and no file attachments, `storeImageUpload()` stores a pending image on this screen, a save naming it in a section binds it and indexes it for the new version, and the secret notice appears after the first upload. The A4 browser behaviour is left to the end-of-phase check (see below).

## Deviations from Plan

None - plan executed as written. One small addition inside the plan's files: the empty-body link of the retrospective view now targets the edit screen, replacing the null placeholder that 21-12 left for this plan.

## Known Stubs

None.

## Threat Flags

None. The new screen adds no endpoint outside the existing Filament page route; its Partner refusal is the inherited `canAccess()` 403 in `mount()`, covered by a test with a client-bound and a client-less Partner.

## Pending human check (end of phase)

Research assumption A4 (several CodeMirror editors with image insertion on one page) is only observable in a browser. After the merge, run `ddev exec php artisan filament:assets`, open a retrospective's edit screen, insert an image into "Co se povedlo" with the button and paste a screenshot into "Co udělat lépe" while the first upload still runs, type in all four editors, switch to Náhled, save and open Verze. Expected: each reference lands in its own editor, each editor shows its own "Nahrávám obrázek…" / "Obrázek byl vložen" status without the other's disappearing early, the preview shows four headings with both images, the diff shows the changed sections. A shared-state defect of `resources/js/knowledge-editor.js` found there is a gap of this phase (the script is outside this plan's files).

## Post-merge verification to run

- `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/EditRetrospectiveTest.php tests/Feature/Knowledge/RetrospectiveScreensTest.php tests/Feature/Knowledge/EditKnowledgeArticleTest.php tests/Feature/Knowledge/CreateKnowledgeArticleTest.php tests/Feature/Knowledge/IncidentScreensTest.php tests/Feature/Knowledge/ImageEditorWiringTest.php`, then the Isolation route walk (a new `retrospectives` edit route exists) and `tests/Arch`. Never `--parallel`.
- Points most likely to need a touch-up when the suite first runs: the exact Livewire assertion for the archived edit button (the test checks the rendered HTML for the edit URL instead of `assertActionHidden`), and whether `afterStateUpdated` fires on `fillForm` in the "voids the acknowledgment" test (the assertions hold either way, because the hash binding and the rescan both refuse).

## Self-Check: PASSED

- FOUND: app/Filament/Resources/RetrospectiveResource/Pages/EditRetrospective.php
- FOUND: tests/Feature/Knowledge/EditRetrospectiveTest.php
- FOUND: three task commits between the plan base and the recorded head
- Acceptance greps: `extends EditKnowledgeArticle` 1, `'body_md' =>` 0, `editorField('section_` 1, `function guardFindingText` 1, `EditRetrospective::route` 1, `RetrospectiveSections::locate` 1
