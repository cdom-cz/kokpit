---
phase: 18-knowledge-articles-and-secret-guard
plan: 16
subsystem: ui
tags: [filament, alpine, clipboard, html-attributes, gap-closure, testing]
status: complete
gap_closure: true
gap_ids: [G-18-2, G-18-5]

requires:
  - phase: 18-knowledge-articles-and-secret-guard
    provides: the 'Markdown pro AI' modal (AI-02) and the code-block copy script (D-14)
provides:
  - "Tests\\Support\\ClickHandlerHtml: reads a button's click expression as an HTML5 parser does and lists its problems"
  - "window.kokpitCopyText in resources/js/kokpit-clipboard.js: copies the marked read-only textarea, success toast, failure toast with the text selected"
  - "App\\Filament\\Support\\CopyToClipboardAction: the one factory that builds a Kopírovat action without a double quote in its click expression"
  - "The 'Markdown pro AI' modal with Kopírovat as a footer action next to Zavřít"
affects: [18-17 (task modal and API token modal adopt the factory), phase 23 AI-02]

actuals:
  tokens: 7700
  tasks: 3
  commits: 3

plan_head_before: 3a8758ede27b4881d164da07245b30752b7d0df7
plan_head_after: 792e78db99490959e24636c654a80bf8e1ba5af6
commits: 3

tech-stack:
  added: []
  patterns:
    - "Click expressions printed into HTML attributes are built only by CopyToClipboardAction, with Illuminate\\Support\\Js::from() so no double quote is emitted"
    - "A copy button reads the visible read-only textarea (marker attribute data-kokpit-copy-source), not Livewire state"
    - "Tests of a rendered click expression go through ClickHandlerHtml (an HTML parser), never a substring search"

key-files:
  created:
    - tests/Support/ClickHandlerHtml.php
    - tests/Unit/Support/ClickHandlerHtmlTest.php
    - resources/js/kokpit-clipboard.js
    - app/Filament/Support/CopyToClipboardAction.php
    - tests/Feature/Support/CopyToClipboardActionTest.php
  modified:
    - app/Providers/AppServiceProvider.php
    - lang/cs/kokpit.php
    - app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
    - tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php

key-decisions:
  - "Root cause proven at the HTML parser level: Filament writes a double quote in an attribute value as a backslash and a quote, HTML does not treat that as an escape, so the attribute ends early and Alpine gets a syntax error"
  - "The script is registered in AppServiceProvider (app package), not in the knowledge provider, because the task page and the API token screen use it too"
  - "The text source is the read-only textarea marked data-kokpit-copy-source, so the copy equals what the Admin sees and no nesting index of mountedActions is involved"

patterns-established:
  - "One action factory + one global script for every Kopírovat button of a modal; footer placement via extraModalFooterActions with modalSubmitAction(false)"

requirements-completed: []

duration: 25min
completed: 2026-11-30
---

# Phase 18 Plan 16: Kopírovat repair for the 'Markdown pro AI' modal Summary

**The dead Kopírovat button is fixed at its proven root cause (a double quote that ends the HTML attribute), built by one shared factory with a script that copies the preview textarea and reports failure, and moved into the modal footer next to Zavřít.**

## What was done

- Task 1 (`1bdb13f4`): reproduced the defect and added `Tests\Support\ClickHandlerHtml` (`button()`, `problems()`) with a four-test unit file, green on host PHP.
- Task 2 (`61e076fc`): added `resources/js/kokpit-clipboard.js`, `CopyToClipboardAction`, the `kokpit-clipboard` asset registration in `AppServiceProvider::boot()`, the `kokpit.clipboard.*` Czech strings and `CopyToClipboardActionTest` (seven tests).
- Task 3 (`792e78db`): `ArticleScreens::copyMarkdownForAiAction()` uses the factory as an `extraModalFooterActions` entry, the form-field `Actions` block and its import are gone, the textarea carries the marker attribute; `CopyMarkdownForAiActionTest` gained the footer-order test and the parser reproduction test and its HTML needles changed.

## Probe output (R-18-16-1)

Scratch probes ran outside the repository, with a worktree-local `composer install --no-scripts` from the committed lock (no package added), array cache and session drivers, `DB_CONNECTION=sqlite` with `:memory:` and an out-of-tree compiled-view path.

Old handler shape (Task 1), parsed with `Dom\HTMLDocument`:

- parsed `x-on:click` value: `navigator.clipboard?.writeText($wire.mountedActions[0].data.markdown).then(() => new FilamentNotification().title(\` (ends with a backslash)
- attribute names: `type`, `wire:loading.attr`, `wire:loading.class`, `class`, `x-on:click`, then the stray `markdown`, `je` and `zkopirovany\").success().send())"`
- PHP version printed: 8.6.0 (host PHP; the DDEV container was not used from the worktree, the project runs PHP 8.5)

New factory (Task 2), same method with a hostile message (apostrophe, double quote, backslash, closing script tag, ampersand, template placeholder):

- the parsed value equals the action's own expression, the attributes are `type`, `wire:loading.attr`, `wire:loading.class`, `class`, `x-on:click` (no stray attribute), `problems()` is an empty list, exactly two apostrophes, the decoded `copied` member equals the hostile message, the Livewire click handler is disabled and null, the asset resolves to `js/app/kokpit-clipboard.js` of package `app`
- PHP version printed: 8.6.0

Database connections: the plan expected a count of 0 from `count(app('db')->getConnections())`. Both probes print 1: a single `sqlite` connection object that the application resolves while booting, whose PDO is still a lazy closure, so no database connection was ever opened (checked by reflection on the connection's `pdo` property) and no shared database was touched.

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 3 - Blocking] Probe used `->button()` instead of a view name**
- **Found during:** Task 1
- **Issue:** the plan's probe shape named the view `filament-actions::button-action`, which does not exist as a view in the installed Filament; the Action view constants are `Action::BUTTON_VIEW` and `button()`
- **Fix:** the probe calls `->button()`; the factory does the same, and the test asserts `getView()` equals `Action::BUTTON_VIEW`
- **Files modified:** scratch probe only, `app/Filament/Support/CopyToClipboardAction.php`

**2. [Documented difference] The probes resolve one lazy database connection object, not zero**
- **Found during:** Task 1 and Task 2 probes
- **Issue:** `count(app('db')->getConnections())` is 1 in this application even with no query
- **Fix:** none needed; verified by reflection that the PDO was never opened, which is what the plan's check is for

Beyond these, the plan was executed as written.

## Verification status

Run in the worktree and green: `php -l` on every touched PHP file, `node --check resources/js/kokpit-clipboard.js`, `scripts/check-sensitive.sh` on all nine files (clean), `pint --test` on every touched file (passed), `php vendor/bin/pest tests/Unit/Support/ClickHandlerHtmlTest.php` (4 passed), the greps of the acceptance criteria, and the new-factory probe above (which mirrors the assertions of `CopyToClipboardActionTest`).

Not run in the worktree (project rule, needs DDEV and the shared test database; post-merge on the HEAD branch, never `--parallel`): `tests/Feature/Support/CopyToClipboardActionTest.php`, `tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php`, `KnowledgeRenderingTest.php`, `tests/Arch/KnowledgePageReuseTest.php`, `tests/Arch/KnowledgeSeamTest.php`, `tests/Isolation/KnowledgeScreensTest.php`, `tests/Audit/KnowledgeCanaryAuditTest.php`, PHPStan (its bootstrap needs the application environment) and the full CI-equivalent suite.

Post-merge steps: `ddev exec php artisan filament:assets` (publishes the new script), then the Pest command of the Task 3 `<verify>`, then the human check of Task 3 (footer on one line, success toast and pasted text, then the failure path with the Clipboard API removed, dark mode).

## Known Stubs

None.

## Threat Flags

None. The script reads only the marked read-only textarea and writes to the clipboard; it never sends, logs or evaluates the text, and the test pins that.

## Issues Encountered

None beyond the deviations above. The task modal (`ViewTask`) and the API token modal still carry the old broken expression; they are adopted in 18-17.

## Self-Check: PASSED

- FOUND: tests/Support/ClickHandlerHtml.php, tests/Unit/Support/ClickHandlerHtmlTest.php, resources/js/kokpit-clipboard.js, app/Filament/Support/CopyToClipboardAction.php, tests/Feature/Support/CopyToClipboardActionTest.php
- FOUND commits: 1bdb13f4, 61e076fc, 792e78db
