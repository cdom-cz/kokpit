---
status: testing
phase: 19-folders-tags-and-version-history
source: [19-VERIFICATION.md]
started: 2026-11-28T00:00:00Z
updated: 2026-11-28T00:00:00Z
---

## Current Test

number: 1
name: Diff performance at the work budget (plan 19-03, OD-2)
expected: |
  5,000 completely different lines against 5,000 others open the compare page in an acceptable time.
  The library call alone measured 1.57 s; the full page request in the browser is not measured.
awaiting: user response

## Tests

### 1. Diff performance at the work budget (plan 19-03, OD-2)
expected: 5,000 completely different lines against 5,000 others open the compare page in an acceptable time.
result: [pending]

### 2. Light and dark mode of the folder tree, version table, version view, diff and modals
expected: Both colour modes are readable, the diff add/remove colours keep contrast, the redaction callout is legible.
result: [pending]

### 3. Long-line wrapping in the diff and the version view
expected: A very long line wraps or scrolls inside the table without breaking the page width.
result: [pending]

### 4. Sticky folder panel at 1280 px and the disclosure form at 800 px
expected: The tree panel stays visible beside the list at 1280 px; at 800 px the tree becomes the collapsible chip/disclosure.
result: [pending]

### 5. Row menus by keyboard (folder row menu, versions table action group)
expected: Menus open, move and close by keyboard, focus returns to the trigger.
result: [pending]

### 6. Loading indicator on the compare selects
expected: Changing the from or to select shows a loading state until the diff is rendered.
result: [pending]

### 7. redactInstead link in the restore modal callout
expected: When the restore modal warns about a secret, the link switches to the redaction modal of the same version.
result: [pending]

### 8. Sentry and SPA long-edit hand-over (OD-4)
expected: A long edit session in SPA mode keeps the leave warning, the stale token and error reporting working after a navigation.
result: [pending]

## Summary

total: 8
passed: 0
issues: 0
pending: 8
skipped: 0
blocked: 0

## Gaps
