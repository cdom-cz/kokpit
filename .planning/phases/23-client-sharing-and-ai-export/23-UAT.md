---
status: complete
phase: 23-client-sharing-and-ai-export
source: [23-01-SUMMARY.md, 23-02-SUMMARY.md, 23-03-SUMMARY.md, 23-04-SUMMARY.md, 23-05-SUMMARY.md, 23-06-SUMMARY.md, 23-07-SUMMARY.md, 23-08-SUMMARY.md, 23-09-SUMMARY.md, 23-10-SUMMARY.md]
started: 2026-12-03T12:35:20Z
updated: 2026-12-03T12:47:36.739Z
---

## Current Test

[testing complete]

## Tests

### 1. Share an article with its client
expected: As Admin, a fictional general article linked to a client offers "Sdílet s klientem". A confirmation dialog names the client. After confirming, the article shows the "Sdíleno s klientem" badge and offers "Ukončit sdílení". An article without a client link, an incident and a retrospective do not offer sharing.
result: pass

### 2. Partner list and detail in light and dark mode
expected: As a fictional Partner of that client, "Znalosti" lists the shared article with columns Název, Projekt, Změněno and a title filter; a long title is clamped with a tooltip. The detail shows a muted meta line under the heading, a body card styled like the Admin view and the article's images. No folder, tag, version, count or action is visible, in light and dark mode.
result: pass

### 3. Stop sharing hides the article from the Partner
expected: Admin uses "Ukončit sdílení" and confirms. The article disappears from the Partner list, and opening its previous detail URL as the Partner shows not found.
result: pass

### 4. Marking a shared article sensitive or changing its client withdraws sharing
expected: Share an article again, then edit it and tick "Citlivý článek" (or change the client) and save. A warning says sharing was ended with the reason, the badge is gone and the Partner no longer sees the article.
result: pass

### 5. Copy as Markdown for AI
expected: On a non-sensitive article, "Kopírovat jako Markdown pro AI" opens a modal with a monospace preview (YAML header, blank line, unchanged body). "Kopírovat" sits next to "Zavřít", shows a success notification, and pasting into a plain text editor gives exactly the preview text.
result: pass

### 6. Sensitive article cannot be exported
expected: On a sensitive article the "Kopírovat jako Markdown pro AI" button is visible but greyed out and cannot be opened; the tooltip with the reason appears on hover and on keyboard focus.
result: pass

## Summary

total: 6
passed: 6
issues: 0
pending: 0
skipped: 0
blocked: 0

## Gaps

[none yet]
