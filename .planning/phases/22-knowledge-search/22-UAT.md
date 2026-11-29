---
status: testing
phase: 22-knowledge-search
source: [22-VERIFICATION.md]
started: 2026-11-29T00:00:00Z
updated: 2026-11-29T00:00:00Z
---

## Current Test

number: 1
name: Mark contrast and escaped markup in light and dark mode
expected: |
  The snippet shows the tag and script text as visible characters, only the matched word is highlighted by the mark element, and the mark contrast is readable in both modes.
awaiting: user response

## Tests

### 1. Mark contrast and escaped markup in light and dark mode
expected: Open the search page in a real browser in light and dark mode and search a fictional word that appears in the body of an article that also contains raw HTML and a script tag as text. The tag and script text show as visible characters, only the matched word is highlighted, and the contrast is readable in both modes.
result: [pending]

### 2. Result row appearance at the three Filament breakpoints
expected: A populated list (kind badge, location line, client and project, title clamped to 2 lines, snippet clamped to 3 lines, a long unbroken path or command) reads cleanly in light and dark mode, long unbroken text wraps instead of overflowing, the "Shoda v:" section badge is legible, and the loading dimming and empty states look as UI-SPEC describes.
result: [pending]

### 3. Mutation checks of plan 22-05 (optional hardening)
expected: (1) Temporarily remove the scope from KnowledgeSearch::forViewer() and run tests/Isolation/KnowledgeSearchVisibilityTest.php; (2) change the expected 403 of the search segment in tests/Support/ChannelProbe.php to 200 and run the Audit channel test. Both turn the respective test red; revert afterwards.
result: [pending]

## Summary

total: 3
passed: 0
issues: 0
pending: 3
skipped: 0
blocked: 0

## Gaps
