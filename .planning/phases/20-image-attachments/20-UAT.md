---
status: complete
phase: 20-image-attachments
source: [20-VERIFICATION.md]
started: 2026-11-27T12:13:39Z
updated: 2026-11-30T15:22:08.880Z
---

## Current Test

[testing complete]

## Tests

### 1. Editor image insertion in the browser
expected: After filament:assets in DDEV, in Znalosti create an article; the Vložit obrázek button, clipboard paste and dropping two files (one SVG) work as described in 20-VERIFICATION.md human_verification item 1 and the 20-08 plan human-check.
result: pass

### 2. First Zerops deploy rehearsal prints the GD check
expected: kokpit:deploy:verify output contains "Knihovna obrázků GD: v pořádku" and "všech pět kontrol prošlo", and apk add reports no unknown package php85-gd.
result: pass

## Summary

total: 2
passed: 2
issues: 0
pending: 0
skipped: 0
blocked: 0

## Gaps

- gap_id: G-20-1
  truth: "Button, paste and drop insert a reference at the cursor, the status line shows progress, the SVG is refused with its Czech message, and the secret notice and dark-mode PNG border render."
  status: resolved
  resolved_by: 20-12-PLAN.md
  resolved_at: 2026-11-30
  reason: "User reported: error toast 'Obrázek nebyl nahrán – Obrázek se nepodařilo zpracovat. Zkuste to znovu.' (screenshot)"
  severity: blocker
  test: 1
  root_cause: "wireOf() in resources/js/knowledge-editor.js unwraps Livewire.find() with .$wire; in Livewire 4.4.9 find() already returns the $wire proxy, so .$wire yields a fallback function without .upload. wire.upload() throws a TypeError, uploadOne() swallows it and shows the generic failed toast; no request is sent."
  artifacts:
    - path: "resources/js/knowledge-editor.js"
      issue: "wireOf() reads .$wire off the Livewire.find() result (about lines 212-226)"
    - path: "resources/js/knowledge-editor.js"
      issue: "uploadOne() catch hides the TypeError without console.error (about lines 379-413)"
    - path: "tests/Feature/Knowledge/ImageEditorWiringTest.php"
      issue: "source-string assertions only; script never run against real Livewire"
  missing:
    - "Return window.Livewire.find(id) directly from wireOf(); guard that wire.upload and wire.storeImageUpload are functions"
    - "console.error the swallowed errors in uploadOne() so client-side breaks differ from server refusals"
    - "Add a regression guard (JS/browser test or source assertion) that wireOf does not read .$wire off find()"
    - "Re-run UAT test 1 in a browser: S3 PUT, storeImageUpload, GD pipeline and insert are not yet exercised"
  debug_session: ".planning/debug/image-upload-failed.md"
