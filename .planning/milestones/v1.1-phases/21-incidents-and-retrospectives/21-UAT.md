---
status: complete
phase: 21-incidents-and-retrospectives
source: 21-01-SUMMARY.md, 21-02-SUMMARY.md, 21-03-SUMMARY.md, 21-04-SUMMARY.md, 21-05-SUMMARY.md, 21-06-SUMMARY.md, 21-07-SUMMARY.md, 21-08-SUMMARY.md, 21-09-SUMMARY.md, 21-10-SUMMARY.md, 21-11-SUMMARY.md, 21-12-SUMMARY.md, 21-13-SUMMARY.md, 21-14-SUMMARY.md, 21-15-SUMMARY.md, 21-16-SUMMARY.md
started: 2026-11-30T00:00:00Z
updated: 2026-11-30T00:00:00Z
---

## Current Test
<!-- OVERWRITE each test - shows where we are -->

[testing complete]
awaiting: user response

## Tests

### 1. Cold Start Smoke Test
expected: Kill any running server/service. Clear ephemeral state (temp DBs, caches, lock files). Start the application from scratch. Server boots without errors, the Phase 21 migrations complete, and a primary page (panel home or the Incidents list) loads with live data.
result: pass

### 2. Independent state of multiple Markdown editors
expected: Open an incident hub and its description editor, then the retrospective edit screen (four editors). Typing, toolbar buttons and image paste act only on the focused editor; saving keeps all four retrospective sections in the right place.
result: pass

### 3. Occurrence time with time-zone picker
expected: On the incident create screen and the details dialog, pick an occurrence time in a zone other than the browser zone and save. The incident list and hub show the instant in the chosen zone; reopening the dialog shows the same wall-clock time and zone.
result: pass

### 4. Lazy-loaded hub sections with inline CRUD
expected: Open an incident hub and scroll through the four sections (causes, timeline, actions taken, follow-ups). Each loads on its own; inline add, edit and delete work without a full page reload; refreshing one section leaves the others intact.
result: pass

### 5. Create a task from a follow-up
expected: Press the create-task action on a follow-up, then open the link shown on the follow-up and the link in the resulting notification. The dialog is prefilled, a client-visibility warning appears for client-visible projects, the task opens from both links, and editing the task afterwards does not change the follow-up.
result: pass

### 6. Create retrospective from a project (two tabs) and time overview
expected: On a project press Create retrospective, then press it again in a second tab opened before the first press. Both tabs end on the same single live retrospective (label switches to Open retrospective); the overview block shows worked, billed, unbilled, estimate and difference with no rates or amounts; Refresh updates the computation time.
result: pass
note: "Initially reported unreadable in dark mode; fixed inline in da8efcc9 and re-verified by the user."

## Summary

total: 6
passed: 6
issues: 0
pending: 0
skipped: 0
blocked: 0

## Gaps

- gap_id: G-21-6
  truth: "Retrospective time overview block is readable in both light and dark mode, showing worked, billed, unbilled, estimate and difference"
  status: resolved
  resolved_by: "fast fix, commit da8efcc9 (no gap plan)"
  resolved_at: 2026-12-01
  reason: "User reported: time overview is not readable in dark mode"
  severity: major
  test: 6
  root_cause: "The blade view uses fixed light-mode inline colors (var(--gray-950) for figures, var(--gray-700)/var(--gray-500) for text) with no dark-mode variant, so on the dark card the figures are near-black on near-black. Inline styles were chosen because the panel theme does not compile utility classes for this view."
  artifacts:
    - path: "resources/views/filament/knowledge/retrospective-overview.blade.php"
      issue: "hard-coded light-theme text colors, no .dark override"
  missing:
    - "Dark-mode colors for the figures, labels, difference and note lines (e.g. a scoped <style> block with .dark [data-kokpit-retrospective-overview] overrides using var(--gray-50/200/400))"
    - "A test or arch assertion that the view carries a dark-mode override"
  debug_session: ""
