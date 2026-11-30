---
phase: 18-knowledge-articles-and-secret-guard
plan: 17
subsystem: ui
tags: [filament, alpine, clipboard, gap-closure, api-tokens, tasks]
status: complete
gap_closure: true
gap_ids: [G-18-2, G-18-5]

requires:
  - phase: 18-knowledge-articles-and-secret-guard
    provides: "CopyToClipboardAction factory, window.kokpitCopyText script and ClickHandlerHtml test helper (plan 18-16)"
provides:
  - "The task Markdown modal with Kopírovat as a footer action next to Zavřít, on the shared clipboard script"
  - "The one-time API token modal with the copy button as a footer action, on the shared clipboard script"
  - "No inline click expression left in the application: only CopyToClipboardAction sets an Alpine click handler"
affects: [phase 23 AI-02]

actuals:
  tokens: 5200
  tasks: 2
  commits: 2

plan_head_before: 053bd79f
plan_head_after: b088c723
commits: 2

tech-stack:
  added: []
  patterns:
    - "Every Kopírovat button of a modal is CopyToClipboardAction::make() in extraModalFooterActions(), with CopyToClipboardAction::sourceAttributes() on the read-only textarea"

key-files:
  created: []
  modified:
    - app/Filament/Resources/TaskResource/Pages/ViewTask.php
    - tests/Feature/Tasks/TaskMarkdownCopyTest.php
    - app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php
    - tests/Feature/Api/ApiTokenScreenTest.php

key-decisions:
  - "The footer order of the token modal stays Filament's default (submit 'Token mám uložený', then 'Zkopírovat token'); the owner decides at the human check whether the copy button should come first"

requirements-completed: []

completed: 2026-11-30
---

# Phase 18 Plan 17: Kopírovat repair for the task and API token modals Summary

**The task Markdown modal and the one-time API token modal now use the shared clipboard factory from 18-16: Kopírovat is a working footer action in both, and no inline click expression is left in the application.**

## What was done

- Task 1 (`74eb7e81`): `ViewTask::copyMarkdownAction()` marks the read-only textarea with the copy-source attribute, drops the `Actions` block with the old button and its import, and adds `CopyToClipboardAction::make('copyMarkdownToClipboard', ...)` to `extraModalFooterActions()`. `TaskMarkdownCopyTest` got the renamed wiring test (new needles, a don't-see for `mountedActions[0]`), the parser test and the footer test.
- Task 2 (`b088c723`): `ListApiTokens::showTokenAction()` marks the token textarea (keeping its class, style, focus and click attributes), drops the first `Actions` block (the usage-docs block and the import stay), and adds `CopyToClipboardAction::make('copyToken', ..., 'gray')` to the footer. Heading, width, close button, Escape, click-away, cancel action, submit label, `fillForm()` and the submit action that clears the token are untouched. `ApiTokenScreenTest` gained the footer test (footer is `['submit', 'copyToken']`, parsed click expression whole with no problems, equal to the action's own expression, and free of the plain token secret).

## Application-wide gates (run after Task 2, in the worktree)

- `grep -rl "alpineClickHandler" app | wc -l` printed 1 (only `app/Filament/Support/CopyToClipboardAction.php`)
- `grep -rl "navigator.clipboard" app | wc -l` printed 0
- `grep -c "Actions::make"` in `ListApiTokens.php` printed 1 (usage-docs block); `'usageDocs'` still present

## Deviations from Plan

None - plan executed as written. (Tests and the change were committed together per task rather than as separate RED/GREEN commits; Pest cannot run in the worktree.)

## Verification status

Run in the worktree and green: `php -l` on the four touched files, `scripts/check-sensitive.sh` on each pair (clean), `pint --test` on each pair (passed, using the main checkout's pint binary), the greps above, the lefthook hook (sensitive-content, gitleaks) on both commits.

Not run in the worktree (project rule, needs DDEV and the shared test database; post-merge on the HEAD branch, never `--parallel`): `tests/Feature/Tasks/TaskMarkdownCopyTest.php`, `tests/Feature/Api/ApiTokenScreenTest.php`, the plan gate (`pest tests/Feature/Tasks tests/Feature/Api tests/Feature/Support tests/Feature/Knowledge tests/Unit/Support`, pint, PHPStan) and the CI-equivalent full run. Post-merge also `ddev exec php artisan filament:assets` if 18-16's step has not published the script yet.

Human checks (end-of-phase UAT): task modal footer, click, paste, failure path; token modal footer (the owner decides on button order), click, paste, failure path, Escape and click-away still blocked.

## Known Stubs

None.

## Threat Flags

None. The click expression holds only fixed language strings; the new test asserts it contains no part of the plain token.

## Self-Check: PASSED

- FOUND commits: 74eb7e81, b088c723
- FOUND files: all four modified files; grep gates as listed above
