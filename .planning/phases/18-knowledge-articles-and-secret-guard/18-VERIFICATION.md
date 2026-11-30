---
phase: 18-knowledge-articles-and-secret-guard
verified: 2026-11-30T10:00:00Z
status: human_needed
score: 7/7 must-haves verified
covered_files:
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-01-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-01-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-02-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-02-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-03-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-03-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-04-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-04-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-05-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-05-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-06-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-06-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-07-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-07-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-08-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-08-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-09-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-09-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-10-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-10-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-11-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-11-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-12-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-12-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-13-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-13-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-14-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-14-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-15-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-15-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-16-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-16-SUMMARY.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-17-PLAN.md
  - .planning/phases/18-knowledge-articles-and-secret-guard/18-17-SUMMARY.md
  - app/Filament/Concerns/InKnowledgeGroup.php
  - app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php
  - app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/ListKnowledgeArticles.php
  - app/Filament/Resources/TaskResource/Pages/ViewTask.php
  - app/Filament/Support/CopyToClipboardAction.php
  - app/Providers/AppServiceProvider.php
  - app/Providers/Filament/AdminPanelProvider.php
  - lang/cs/kokpit.php
  - resources/js/kokpit-clipboard.js
  - tests/Feature/Support/CopyToClipboardActionTest.php
  - tests/Support/ClickHandlerHtml.php
covered_digest: "v4:sha256:e8944ee70fbc3fb8d86485e741fc0108ff3b99e5c64875ff6e2761284b3f581f"
behavior_unverified: 0
overrides_applied: 0
re_verification:
  previous_status: human_needed
  previous_score: 7/7
  gaps_closed:
    - "G-18-1: the Knowledge navigation group sits after Signal and before Správa (plan 18-15)"
    - "G-18-4: the knowledge list right column renders without the 24 px schema grid gap, so the table can share the top edge of the Složky panel (plan 18-15; the pixel result is a human check)"
    - "G-18-2: the Kopírovat buttons of the AI export, task Markdown and API token modals no longer carry a click expression with a double quote that ends the HTML attribute; all three go through one factory (plans 18-16, 18-17; the real click is a human check)"
    - "G-18-5: Kopírovat is a modal footer action next to Zavřít in the AI export and task modals, and a footer action in the API token modal (plans 18-16, 18-17; the token-modal button order is an owner decision)"
  gaps_remaining: []
  regressions: []
advisory:
  - finding: "A key flattened onto one line with spaces (CI or env-var style) is only an Ambiguous high_entropy_string (review WR-02 of the gap-closure review)"
    category: security
    reason: "Hardening, not a gap: the save is still flagged, needs acknowledgment and marks the article sensitive. Declared out of scope of 18-14"
    evidence_status: "carried forward from the previous verification; not re-run"
  - finding: "A 43-character random token directly after 300 repeated letters gives no finding (window dilution, review WR-04)"
    category: security
    reason: "Hardening in the Ambiguous tier, needs deliberate padding. Declared out of scope of 18-14"
    evidence_status: "carried forward from the previous verification; not re-run"
  - finding: "After a matched private key, following base64-only lines are covered and skipped by the line rules (review IN-01 of the gap-closure review)"
    category: other
    reason: "Harmless for the first scan because the key already blocks the save"
    evidence_status: "carried forward; code unchanged by 18-15 to 18-17"
  - finding: "Two clipboard scripts coexist: resources/js/knowledge-copy.js (code-block Copy button of the rendered article) and resources/js/kokpit-clipboard.js (Kopírovat of the modals) both call navigator.clipboard.writeText"
    category: other
    reason: "Intentional and not a defect: they serve different surfaces (rendered code blocks versus modal textareas). The G-18-2 requirement is that no inline click expression with navigator.clipboard remains in PHP, which holds (grep over app/ prints 0). Could be merged later"
    evidence_status: "grep, this verification"
human_verification:
  - test: "Open an article view screen, open 'Markdown pro AI', click Kopírovat, paste into a scratch field. Repeat for the task modal 'Zadání úkolu v Markdownu' and for the one-time token modal ('Zkopírovat token') right after creating a fictional token. Do it in light and dark mode"
    expected: "The pasted text equals the text shown in the textarea; a success toast shows the copied message; Kopírovat is on the same line as Zavřít (article and task modal) and the token modal footer shows both buttons on one line; Escape and click-away still do not close the token modal"
    why_human: "The click expression is proven whole by an HTML5 parser in tests and the script is read, but the actual Alpine evaluation, clipboard permission and toast are runtime browser behaviour"
  - test: "In the same three modals, make the clipboard fail (remove navigator.clipboard in the dev tools console, or use a browser context without clipboard permission) and click Kopírovat"
    expected: "The text in the textarea becomes selected and a warning toast 'Kopírování se nepovedlo' with the Ctrl+C / Cmd+C hint appears; nothing throws in the console"
    why_human: "Failure path of browser APIs; the script handles it by code (selectText, notify warning) but no test runs a browser"
  - test: "Open General knowledge at 1024 px width or wider, with no folder selected and then with a folder selected, in light and dark mode"
    expected: "The top edge of the Složky panel is level with the top edge of the articles table; with a folder selected the removable chip sits above the table at its own 8 px margin"
    why_human: "Pixel alignment; the DOM test proves the grid-gap class is gone, not the rendered distance"
  - test: "Decide the footer order of the one-time token modal"
    expected: "Today it renders 'Token mám uložený' (submit) first, then 'Zkopírovat token'. The owner decides whether the copy button should come first"
    why_human: "Design decision recorded in the 18-17 summary, not a defect"
  - test: "Run the Filament assets publish step (ddev exec php artisan filament:assets) on any environment other than this checkout, then open Open an article's edit screen via SPA navigation, switch the editor tab to Preview and back to Write twice, and look at the toolbar"
    expected: "The task-list toolbar button is present after every switch and still toggles the task marker on the selected lines"
    why_human: "Carried from the previous verification: the observer on the document element is runtime browser behaviour"
  - test: "On a view screen with a fenced code block, click the Copy button of the code block and paste"
    expected: "The pasted text equals the code exactly; label resets after about two seconds; a refused clipboard selects the code and shows the failed label"
    why_human: "Carried from the previous verification: browser clipboard behaviour (the UAT run reported this button works on the view page and inside a modal, so the risk is low)"
  - test: "Compare the view screen and the Preview tab for an article with a table, task list, link, highlighted code and a NOTE callout"
    expected: "All five render as formatted blocks, the callout is highlighted, preview and view look identical"
    why_human: "Carried from the previous verification: visual appearance (the UAT run passed the preview test)"
---

# Phase 18: Knowledge Articles and Secret Guard Verification Report

**Phase Goal:** Admin can write, read and maintain Markdown knowledge articles that render safely, while no save stores a secret unnoticed or silently overwrites a concurrent change
**Verified:** 2026-11-30
**Status:** human_needed
**Re-verification:** Yes, after UAT gap closure plans 18-15, 18-16 and 18-17 (merged into feature/CERP-11)

## Summary

The four UAT gaps (G-18-1, G-18-2, G-18-4, G-18-5) are closed in code, which I checked in the source files and by running the covering tests myself, not from the SUMMARY files. The seven roadmap truths still hold: the three plans touched the navigation, one list page, the modal copy actions and a new clipboard script, and nothing in the save path, scanner, renderer, versioning or Partner seam, so the previous verification of the secret guard (SC3b closed by 18-14) stands. No gap and no blocker. The status is `human_needed`, not `passed`, because the real click of Kopírovat, its failure path, the pixel alignment of the list and one owner decision need a browser.

## Goal Achievement

### Observable Truths (ROADMAP success criteria)

| # | Truth | Status | Evidence |
|---|-------|--------|----------|
| 1 | SC1: create, view, edit with matching server preview, archive and restore | VERIFIED | Unchanged by the UAT plans. UAT tests 2, 6 and 8 passed in the browser by the owner. `ListKnowledgeArticles::content()` was changed only by `->gap(false)` (below); list, table and tree wiring are intact (`FolderTreeListTest` green). |
| 2 | SC2: formatted blocks, Copy button on every code block, hostile corpus never live | VERIFIED (click and look under human verification) | Unchanged; UAT test 3 passed for the code-block copy button (view page and inside a modal). `knowledge-copy.js` untouched. |
| 3 | SC3: unambiguous secrets refused naming rule and line, ambiguous needs acknowledgment, marks sensitive, one-save override logged without content | VERIFIED | Scanner, `SaveArticle` and guard concerns untouched by 18-15 to 18-17 (their key-files list contains none). SC3b was closed by 18-14 and re-verified earlier; UAT tests 4 and 5 passed. |
| 4 | SC4: content change raises the version by one and keeps an immutable version, no-op creates none, stale second save rejected | VERIFIED | Unchanged; UAT tests 6 and 7 passed. |
| 5 | SC5: Partner sees no Knowledge group, refused on every screen and URL, matrix and audit green | VERIFIED | Unchanged; UAT test 9 passed. The phase 23 canary audit is on HEAD and the reported Feature, Arch and Isolation runs are green. The new `CopyToClipboardAction` adds no route or Livewire component; the token modal test still proves a forged Livewire mount by a Partner is refused. |

### UAT gap closure (the focus of this re-verification)

| Gap | Must be true | Status | Evidence in code |
|-----|--------------|--------|------------------|
| G-18-1 | Menu order: ungrouped, Signal, Znalosti, Správa | VERIFIED | `AdminPanelProvider.php` lines 173-177 register `kokpit.signal.navigation_group`, `knowledge.navigation_group`, `kokpit.system.navigation_group` in that order; the comment names the order; `InKnowledgeGroup` docblock names it. Test `places the group Znalosti after Signal and before Správa` (`KnowledgeArticleResourceTest.php` line 230) expects `['Signal', 'Znalosti', 'Správa']`; passed in my run. |
| G-18-4 | Folders panel and table share the top edge | VERIFIED in code, pixel check human | `ListKnowledgeArticles::content()` line 120: the `kokpit-tree-main` Group has `->gap(false)`, and the chip view is the only extra grid cell. DOM test `renders the right column of the list without the schema grid gap` (FolderTreeListTest line 216) parses the real HTML with `Dom\HTMLDocument`, checks `fi-sc` has no `fi-sc-has-gap`, with and without a selected folder, and that the chip row exists only when a folder is selected; passed. |
| G-18-2 | Kopírovat copies the text and gives feedback in the AI export, task and API token modals | VERIFIED in code, real click human | The root cause (a double quote printed as backslash-quote ends the attribute) is removed at the one door: `app/Filament/Support/CopyToClipboardAction.php` builds the expression `kokpitCopyText($el, <Js::from(messages)>)`, with a single-quoted `JSON.parse('...')` literal and `livewireClickHandlerEnabled(false)`. `resources/js/kokpit-clipboard.js` defines `window.kokpitCopyText`: finds the `[data-kokpit-copy-source]` textarea from the button, writes `source.value` through the Clipboard API, shows a success toast, and on a missing API, a throw or a rejection selects the text and shows a warning toast (no silent no-op, no escaping exception). The script is registered as a Filament asset in `AppServiceProvider::boot()` (line 60) and the published copy `public/js/app/kokpit-clipboard.js` is identical to the source (`diff` clean). Czech failure strings exist in `lang/cs/kokpit.php` (lines 77-78). All three modals use the factory and mark their textarea with `CopyToClipboardAction::sourceAttributes()` (`ArticleScreens.php` lines 543 and 579, `ViewTask.php` lines 401 and 405, `ListApiTokens.php` lines 214 and 225). Tests parse the rendered modal HTML with an HTML5 parser (`ClickHandlerHtml::problems()` empty, parsed value equals the action's own expression) and the token test also asserts the plain token is not in the expression. |
| G-18-5 | Kopírovat on the line of Zavřít | VERIFIED in code, layout human | The AI export and task modals use `modalSubmitAction(false)` plus `extraModalFooterActions([Kopírovat])`, so the footer is `[Kopírovat, Zavřít]` (task test asserts `['copyMarkdownToClipboard', 'cancel']`). The old form-field `Actions` block is gone. The token modal footer is `['submit', 'copyToken']` (test line 549), submit first by Filament default. |

Application-wide gates (grep over `app/` and `resources/`): `alpineClickHandler` appears only in `CopyToClipboardAction.php`; `navigator.clipboard` appears only in `resources/js/knowledge-copy.js` (code-block Copy button) and `resources/js/kokpit-clipboard.js` (the new shared script), and not at all in PHP. No inline click expression is left in the application.

**Score:** 7/7 truths verified (0 present, behavior-unverified)

### Deferred Items

None. Phase 19 (VER-03) covers the restore clause of SEC-01, as before.

### Required Artifacts

| Artifact | Expected | Status | Details |
|----------|----------|--------|---------|
| `app/Filament/Support/CopyToClipboardAction.php` | Shared factory, no double quote in the click expression | VERIFIED, WIRED | 3 call sites; `Js::from()` used; `livewireClickHandlerEnabled(false)` |
| `resources/js/kokpit-clipboard.js` | Copy of the marked textarea with success and failure feedback | VERIFIED, WIRED | Registered in `AppServiceProvider`, published copy identical, called by the expression |
| `tests/Support/ClickHandlerHtml.php` | Reads a click expression as an HTML parser does | VERIFIED | Used by three screen tests; own unit test (4 tests) green |
| `AdminPanelProvider.php`, `InKnowledgeGroup.php`, `ListKnowledgeArticles.php` | Order, docblock, gap | VERIFIED | As above |
| `ArticleScreens.php`, `ViewTask.php`, `ListApiTokens.php`, `lang/cs/kokpit.php` | Modals on the factory, Czech strings | VERIFIED | As above |

### Key Link Verification

| From | To | Via | Status | Details |
|------|----|-----|--------|---------|
| Modal footer button | `window.kokpitCopyText` | Alpine `x-on:click` made by `CopyToClipboardAction` | WIRED | Parsed from rendered HTML in three tests, attribute whole, no stray attributes |
| `window.kokpitCopyText` | read-only textarea | `[data-kokpit-copy-source]` found by walking up from the button | WIRED | Marker set in all three schemas via `sourceAttributes()` |
| `AppServiceProvider` | published script | `FilamentAsset::register(Js::make('kokpit-clipboard', ...))` | WIRED | `public/js/app/kokpit-clipboard.js` exists and equals the source (the file is git-ignored, so `filament:assets` must run on every deploy) |
| `ListKnowledgeArticles::content()` | grid without gap | `->gap(false)` on the `kokpit-tree-main` Group | WIRED | DOM test |

### Data-Flow Trace (Level 4)

The copied text is the value of the preview textarea, filled by the modal's `fillForm()` from `ArticleMarkdownExport` (article, after an Admin access re-check and the sensitive refusal), `RichTextMarkdown::document()` (task, after a `TaskResource::canAccess()` re-check) and `$this->plainToken` (token). All three are real server sources, not static values; the copy reads what the person sees, with no Livewire state involved.

### Behavioral Spot-Checks

| Behavior | Command | Result | Status |
|----------|---------|--------|--------|
| Gap-closure tests | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/KnowledgeArticleResourceTest.php tests/Feature/Knowledge/KnowledgeNavigationTest.php tests/Feature/Knowledge/FolderTreeListTest.php tests/Feature/Support/CopyToClipboardActionTest.php tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php tests/Feature/Tasks/TaskMarkdownCopyTest.php tests/Feature/Api/ApiTokenScreenTest.php tests/Unit/Support/ClickHandlerHtmlTest.php` | 103 passed, 790 assertions | PASS |
| No old inline handler | `grep -rn "alpineClickHandler" app resources` | only `CopyToClipboardAction.php` | PASS |
| No `navigator.clipboard` in PHP | `grep -rn "navigator.clipboard" app` | none | PASS |
| Published asset current | `diff public/js/app/kokpit-clipboard.js resources/js/kokpit-clipboard.js` | identical | PASS |
| Sensitive-content check | `scripts/check-sensitive.sh` | clean (staged) | PASS |
| Wider suites (orchestrator, not re-run) | Unit, Arch, Feature for Support, Knowledge, Tasks, Api | 3815 passed, PHPStan clean | reported |

### Probe Execution

No probes declared by the plans; step skipped.

### Requirements Coverage

All 12 phase requirement IDs (KB-01 to KB-08, SEC-01 to SEC-03, VER-01) map to Phase 18 and were satisfied by the earlier plans; plans 18-15 to 18-17 declare `requirements: []` (gap closure from UAT) and change none of them. KB-05 (Copy on code blocks) is unaffected; the Kopírovat of the modals is the AI-02 / task export surface. No orphaned requirement.

### Anti-Patterns Found

| File | Line | Pattern | Severity | Impact |
|------|------|---------|----------|--------|
| n/a | n/a | No `TBD`, `FIXME`, `XXX`, `TODO` or `HACK` marker in the files changed by 18-15 to 18-17; no stub, no empty handler | none | none |
| `resources/js/knowledge-copy.js`, `resources/js/kokpit-clipboard.js` | n/a | Two clipboard scripts | Info | Advisory above, intentional |

### Human Verification Required

The seven items are in the frontmatter `human_verification`. The first four are new and belong to this gap closure: the Kopírovat success path in dark and light mode in all three modals, the failure path, the pixel alignment of the list, and the token-modal button order decision (a design choice, not a defect). The last three are carried from the previous verification and were largely covered by the owner's UAT run (tests 2 and 3 passed).

### Gaps Summary

No gaps remain. G-18-1 and G-18-2 and G-18-5 are closed with the structural cause removed (one factory, parser-based tests, no remaining inline handler) and G-18-4 is closed at the DOM level. The only open items are browser-behaviour and owner-decision checks, which is why the status is `human_needed`.

Verification limits: I ran the 103 gap-closure tests in DDEV myself; the 3815-test figure and the PHPStan result are the orchestrator's. No migration was run. Browser behaviour (Alpine click evaluation, clipboard permission, toast, pixel alignment, dark mode) was not exercised.

---

_Verified: 2026-11-30_
_Verifier: Claude (gsd-verifier)_
