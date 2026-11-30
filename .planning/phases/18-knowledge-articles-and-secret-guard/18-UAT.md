---
status: complete
phase: 18-knowledge-articles-and-secret-guard
source: 18-01-SUMMARY.md, 18-02-SUMMARY.md, 18-04-SUMMARY.md, 18-05-SUMMARY.md, 18-06-SUMMARY.md, 18-08-SUMMARY.md, 18-09-SUMMARY.md, 18-10-SUMMARY.md, 18-11-SUMMARY.md, 18-12-SUMMARY.md, 18-14-SUMMARY.md
started: 2026-11-30T06:34:35Z
updated: 2026-11-30T08:19:33.461Z
---

## Current Test

[testing complete]

## Tests

### 1. Cold Start Smoke Test
expected: Stop the running app and start it from scratch (ddev restart, migrate). It boots without errors, the knowledge migrations complete, and the admin panel loads with live data.
result: pass
note: User also observed the navigation group order is wrong, logged as gap G-18-1.

### 2. Create an Article with Preview
expected: As Admin, open the knowledge section and create an article with a title and Markdown body (heading, list, fenced code block, a "> [!WARNING]" callout). The Preview tab renders it with a styled callout labelled "Varování" and a copy button on the code block. Saving shows a notification and the article appears in the list as version 1.
result: pass

### 3. Code Block Copy Button
expected: On the article view page, the copy button on a code block copies the code text and briefly shows a "copied" label.
result: pass
note: Works on the view page; fails inside a modal window, logged as gap G-18-2.

### 4. Secret Guard Blocks Unambiguous Secrets
expected: Saving an article whose body contains a fake AWS access key or a fake PEM private key is refused with a message naming the rule and line. There is no "save anyway" option and nothing is saved.
result: pass

### 5. Secret Guard Ambiguous Acknowledgment
expected: Saving a body containing a line like password=hunter2example is refused first, with an "Uložit článek i přesto" action. Using it saves the article, which ends up marked sensitive.
result: pass

### 6. Edit Creates a New Version
expected: Editing an article and changing its body saves as "Verze 2". A resave with only trailing-whitespace changes reports no change and creates no new version. The history shows both versions.
result: pass
note: History section is always open; user wants it collapsed by default, logged as gap G-18-3.

### 7. Stale Save Warning
expected: Open the same article edit page in two tabs. Save in tab A, then save in tab B. Tab B shows a persistent warning with a "Načíst aktuální verzi" action and nothing is overwritten.
result: pass

### 8. Archive and Restore
expected: Archiving an article asks for confirmation ("Archivovat článek?") and then removes it from the active list with a notification. Restoring it brings it back with its versions intact.
result: pass

### 9. Partner Cannot See Knowledge
expected: Logged in as a Partner (client account), the knowledge section is not in the navigation and opening its URL directly returns 403. No article data is reachable.
result: pass

## Summary

total: 9
passed: 9
issues: 3
pending: 0
skipped: 0
blocked: 0

## Gaps

- gap_id: G-18-1
  truth: "The Knowledge navigation group sits after the Signál group and before the Správa group"
  status: failed
  reason: "User reported: the knowledge group should be placed after the Signál group, but before the Správa group"
  severity: minor
  test: 1
  artifacts: []
  missing: []

- gap_id: G-18-2
  truth: "The copy button on a code block copies the code text everywhere the block is rendered, including inside a modal window"
  status: failed
  reason: "User reported: copying from a modal window does not work; probably a general problem for modals, e.g. the task description modal too"
  severity: major
  test: 3
  artifacts: []
  missing: []

- gap_id: G-18-3
  truth: "The version history section is collapsed by default"
  status: failed
  reason: "User reported: the change history is always open; it should be collapsed by default"
  severity: minor
  test: 6
  artifacts: []
  missing: []
