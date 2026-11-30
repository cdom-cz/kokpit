---
phase: 20-image-attachments
plan: 12
subsystem: knowledge-editor
tags: [livewire, editor-script, gap-closure, G-20-1, IMG-01]
requires:
  - phase: 20-image-attachments
    provides: editor script and image upload wiring (20-08), server pipeline (20-01..20-07)
provides:
  - wireOf() that returns the object Livewire.find() returns and refuses one that cannot upload
  - console diagnostics with a named stage for every client-side break of the upload chain
  - a store call that cannot leave the serial upload queue stuck
  - region-scoped Pest source guards for both
affects: [20-UAT test 1, G-20-1]
tech-stack:
  added: []
  patterns:
    - "single console.error call site (report) with a fixed prefix; detail as a separate argument"
    - "post-finish call made inside a Promise executor so a synchronous throw becomes a rejection"
key-files:
  created: []
  modified:
    - resources/js/knowledge-editor.js
    - tests/Feature/Knowledge/ImageEditorWiringTest.php
key-decisions:
  - "R-20-12-1..4 applied as planned; the report() call site uses spread (window.console.error(...args)) so exactly one code line carries console.error"
status: complete
commits: 4
plan_head_before: b5e2a9885b5aa401e0edead78bdd95c9ad576faf
plan_head_after: 45e444888f9865edb7b7ec341442a8b41c268170
actuals:
  tokens: 6000
  tasks: 2
  commits: 4
---

# Phase 20 Plan 12: Editor upload lookup (G-20-1) Summary

wireOf() now hands back the object Livewire.find() returns (no second unwrap, null unless `upload` and `storeImageUpload` are functions), every client-side break of the upload chain logs a stage-named message to the console, and a throwing or rejecting store call or reply handler can no longer hang the queue.

## Tasks

| Task | Name | Commits |
|------|------|---------|
| 1 | wireOf() returns the Livewire.find() object and refuses one that cannot upload | 67f4111d (test), 0088588c (fix) |
| 2 | Console diagnostics, stage-named failed(), store call inside a Promise executor | 54300cb9 (test), 45e44488 (fix) |

## What changed

- `resources/js/knowledge-editor.js`
  - `wireOf()`: local `wire` from `window.Livewire.find(...)`, returned as is; null when falsy or when `typeof wire.upload` / `typeof wire.storeImageUpload` is not `'function'`. The comment explains that only the `upload` check discriminates and the second is defensive.
  - `report(message, detail)`: the only `console.error` call, prefix "kokpit knowledge editor:", detail passed as a second argument only when defined.
  - `failed(stage, reason)`: reports, then notifies and resolves as before. Stages: no usable component, `wire.upload()` threw, Livewire upload error callback (own `uploadFailed()` because Livewire calls it without arguments), post-finish chain (store call threw, was rejected, or reply handler threw), unexpected reply in `handleReply()` (reply is the detail; `ok === false` stays silent), notification that cannot be shown.
  - `stored()`: `new Promise(function (settle) { settle(wire.storeImageUpload()) }).then(reply handling).catch(failed)`.
  - Header comment: one sentence about the console diagnostics.
- `tests/Feature/Knowledge/ImageEditorWiringTest.php`: helper `imageEditorWiringFunction()` and two tests (wireOf region; reporting regions and the executor-wrapped store call). The file now has 9 `it(` tests; the existing last test is unchanged.

## Verification done in the worktree

- `php -l` on the test file, `node --check` on the script: clean.
- One-off Node check of the real `wireOf()` text against a Livewire-shaped proxy stub: exits 0 (accepts the proxy, returns null for a bare function). Nothing of it committed.
- PHP simulation of the two new Pest tests' regions and needles against the changed script: all assertions hold (not committed).
- Greps: `console.error` code lines 1, bare `failed()` 0, `Promise.resolve(wire.storeImageUpload` 0, `report(` lines 4, non-ASCII characters 0, `.$wire` read in code 0, `^it(` 9.
- `scripts/check-sensitive.sh` clean on both files and the plan; hooks (sensitive-content, gitleaks) passed on every commit.

## Pending (not done here, by plan and worktree rules)

- Post-merge steps for the orchestrator on the HEAD branch, in DDEV, one process at a time, never `--parallel`:
  1. `ddev exec php artisan filament:assets` (publishes the corrected script; then `grep -cF 'typeof wire.upload' public/js/app/knowledge-editor.js` must print 1)
  2. `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/ImageEditorWiringTest.php tests/Feature/Knowledge/CreateKnowledgeArticleTest.php tests/Feature/Knowledge/EditKnowledgeArticleTest.php`
  3. `ddev exec vendor/bin/pint --test tests/Feature/Knowledge/ImageEditorWiringTest.php`
  4. the full suite: `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency`
- Browser human check (UAT test 1): **pending**. After the merge and `filament:assets`, the Admin hard-reloads the article create screen and runs the seven steps of `human_verification` item 1 in 20-VERIFICATION.md with the console and Network tab open (button, paste, drop with an SVG, plain-text paste, preview, save and version diff, 120-character file name and transparent PNG in dark mode). A failure now shows a stage-named console message. The result is recorded through `/gsd-verify-work 20`; `20-UAT.md` was not edited and G-20-1 is not marked resolved.

## Deviations from Plan

None - plan executed as written. The one detail left open by the plan was how to keep exactly one `console.error` code line while guarding the console; the guard uses a local `sink` variable and the call uses spread.

## Known Stubs

None.

## Threat Flags

None. No new network endpoint, auth path or trust-boundary change; diagnostics are fixed ASCII strings with the reason as a separate argument and never include a file name or content (T-20-40, T-20-41, T-20-42 mitigated as planned).

## Self-Check: PASSED

- resources/js/knowledge-editor.js and tests/Feature/Knowledge/ImageEditorWiringTest.php exist and are committed.
- Commits 67f4111d, 0088588c, 54300cb9, 45e44488 are ancestors of HEAD.
