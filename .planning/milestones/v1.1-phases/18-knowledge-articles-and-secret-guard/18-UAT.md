---
status: complete
phase: 18-knowledge-articles-and-secret-guard
source: 18-01-SUMMARY.md, 18-02-SUMMARY.md, 18-04-SUMMARY.md, 18-05-SUMMARY.md, 18-06-SUMMARY.md, 18-08-SUMMARY.md, 18-09-SUMMARY.md, 18-10-SUMMARY.md, 18-11-SUMMARY.md, 18-12-SUMMARY.md, 18-14-SUMMARY.md
started: 2026-11-30T06:34:35Z
updated: 2026-11-30T09:48:17.877Z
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
note: Code-block copy works on the view page and inside a modal (verified in headless Chrome). The failing buttons are the Kopírovat buttons of two modals, logged as gap G-18-2.

### 4. Secret Guard Blocks Unambiguous Secrets
expected: Saving an article whose body contains a fake AWS access key or a fake PEM private key is refused with a message naming the rule and line. There is no "save anyway" option and nothing is saved.
result: pass

### 5. Secret Guard Ambiguous Acknowledgment
expected: Saving a body containing a line like password=hunter2example is refused first, with an "Uložit článek i přesto" action. Using it saves the article, which ends up marked sensitive.
result: pass

### 6. Edit Creates a New Version
expected: Editing an article and changing its body saves as "Verze 2". A resave with only trailing-whitespace changes reports no change and creates no new version. The history shows both versions.
result: pass
note: User first wanted the history collapsed by default, then decided to keep it as it is. No gap.

### 7. Stale Save Warning
expected: Open the same article edit page in two tabs. Save in tab A, then save in tab B. Tab B shows a persistent warning with a "Načíst aktuální verzi" action and nothing is overwritten.
result: pass

### 8. Archive and Restore
expected: Archiving an article asks for confirmation ("Archivovat článek?") and then removes it from the active list with a notification. Restoring it brings it back with its versions intact.
result: pass

### 9. Partner Cannot See Knowledge
expected: Logged in as a Partner (client account), the knowledge section is not in the navigation and opening its URL directly returns 403. No article data is reachable.
result: pass

### 10. Re-check G-18-2 and G-18-5: Kopírovat in the three copy modals
expected: In the 'Markdown pro AI' article modal, the task modal 'Zadání úkolu v Markdownu' and the one-time token modal, clicking Kopírovat copies the text (paste it to check), shows a success toast, and the button sits on the same footer line as Zavřít (token modal: both footer buttons on one line; Escape and click-away still do not close it). Check light and dark mode.
result: pass

### 11. Re-check G-18-2: Kopírovat failure path
expected: With the clipboard unavailable (delete navigator.clipboard in the dev tools console), clicking Kopírovat selects the textarea text and shows a warning toast "Kopírování se nepovedlo" with a Ctrl+C / Cmd+C hint; nothing throws in the console.
result: pass

### 12. Re-check G-18-4: Folders panel alignment
expected: On the knowledge list at 1024 px or wider, with and without a selected folder, in light and dark mode, the top edge of the Složky panel is level with the top edge of the articles table; with a folder selected the chip sits above the table.
result: pass

### 13. Re-check G-18-1: Navigation group order
expected: The sidebar shows the Znalosti group after Signál and before Správa.
result: pass

## Summary

total: 13
passed: 13
issues: 0
pending: 0
skipped: 0
blocked: 0

## Gaps

- gap_id: G-18-1
  resolved_by: 18-15-PLAN.md
  resolved_at: 2026-11-30
  truth: "The Knowledge navigation group sits after the Signál group and before the Správa group"
  status: resolved
  reason: "User reported: the knowledge group should be placed after the Signál group, but before the Správa group"
  severity: minor
  test: 1
  root_cause: "The group order is set only by the array order in ->navigationGroups([...]) in AdminPanelProvider; plan 18-07 (R-18-07-5) pinned Znalosti before Signal. This is a changed requirement, not a defect."
  artifacts:
    - path: "app/Providers/Filament/AdminPanelProvider.php"
      issue: "navigationGroups lists knowledge, signal, system; comment names the old order"
    - path: "app/Filament/Concerns/InKnowledgeGroup.php"
      issue: "docblock says the group sits before Signal"
    - path: "tests/Feature/Knowledge/KnowledgeArticleResourceTest.php"
      issue: "test pins ['Znalosti', 'Signal', 'Správa']"
  missing:
    - "Swap the first two navigationGroups entries to signal, knowledge, system and update the comment"
    - "Fix the InKnowledgeGroup docblock"
    - "Update the test to expect ['Signal', 'Znalosti', 'Správa']"
  debug_session: ".planning/debug/knowledge-nav-group-order.md"



- gap_id: G-18-4
  resolved_by: 18-15-PLAN.md
  resolved_at: 2026-11-30
  truth: "On the knowledge list, the top edge of the left Složky (folders) panel is aligned with the top edge of the articles table"
  status: resolved
  reason: "User reported: the left folders column sits visually above the content part (table); the top edges should be aligned (screenshot: folders panel starts about 23 px higher than the table)"
  severity: cosmetic
  test: 2
  root_cause: "The right column Group keeps Filament's default 24 px grid gap, and its first child (the chip View) renders empty without a selected folder but still occupies a grid cell, pushing the table about 24 px down."
  artifacts:
    - path: "app/Filament/Resources/KnowledgeArticleResource/Pages/ListKnowledgeArticles.php"
      issue: "content() Group has the default gap; chip View is always a grid cell"
    - path: "resources/css/kokpit-diff.css"
      issue: ".kokpit-tree-chip-row margin-bottom 8px is doubled by the Group gap when a chip shows"
  missing:
    - "Add ->gap(false) to the Group in ListKnowledgeArticles::content()"
    - "Verify with and without a selected folder, at 1024 px or wider, in dark mode"
  debug_session: ".planning/debug/knowledge-folders-panel-alignment.md"

- gap_id: G-18-2
  resolved_by: 18-17-PLAN.md
  resolved_at: 2026-11-30
  truth: "The Kopírovat button in the 'Markdown pro AI' article modal and the 'Zadání úkolu v Markdownu' task modal copies the Markdown text to the clipboard and gives feedback"
  status: resolved
  reason: "User reported: neither Kopírovat button works (article modal 'Markdown pro AI' and task modal 'Zadání úkolu v Markdownu'); screenshots provided"
  severity: major
  test: 3
  root_cause: "The inline Alpine click handler embeds json_encode output; its double quotes are printed by the Blade attribute bag as \\" which HTML does not treat as an escape, so x-on:click is cut short, Alpine raises a syntax error and the click does nothing. Proven by parsing the rendered action with an HTML5 parser; all three copy modals (article, task, API token) share the shape. knowledge-copy.js is not at fault."
  artifacts:
    - path: "app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php"
      issue: "copyMarkdownForAiAction: inline Alpine click handler built with json_encode breaks the x-on:click attribute"
    - path: "app/Filament/Resources/TaskResource/Pages/ViewTask.php"
      issue: "same pattern in the task Markdown copy modal"
    - path: "app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php"
      issue: "same pattern (not reported broken, shares the handler)"
  missing:
    - "Build the click expression in one factory using Illuminate\\Support\\Js::from() so no double quote is printed"
    - "Shared kokpit-clipboard.js handler with failure feedback and a textarea selection fallback"
    - "Confirm in a real browser after the fix (human check)"
  debug_session: ".planning/debug/knowledge-copy-in-modal.md"

- gap_id: G-18-5
  resolved_by: 18-17-PLAN.md
  resolved_at: 2026-11-30
  truth: "In the copy modals the Kopírovat button sits on the same line as the Zavřít button"
  status: resolved
  reason: "User reported: the Kopírovat button should be on the same line as Zavřít (screenshots: Kopírovat is a form field below the text area, Zavřít is a separate footer row)"
  severity: cosmetic
  test: 3
  artifacts:
    - path: "app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php"
      issue: "copy button is rendered inside the modal body, not as a modal footer action"
    - path: "app/Filament/Resources/TaskResource/Pages/ViewTask.php"
      issue: "same layout in the task modal"
  missing:
    - "Render Kopírovat as a modal footer action next to Zavřít (or as the modal's submit action) in both modals; apply the same layout to the API token modal for consistency"
