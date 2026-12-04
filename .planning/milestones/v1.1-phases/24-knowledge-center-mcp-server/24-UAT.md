---
status: complete
phase: 24-knowledge-center-mcp-server
source: [24-VERIFICATION.md, 24-01-SUMMARY.md to 24-15-SUMMARY.md, quick 261202-ueo, quick 261202-new, quick 261203-n0y]
started: 2026-12-02T19:00:00Z
updated: 2026-12-03T18:26:47.662Z
---

## Current Test

[testing complete]

## Tests

### 1. Cold Start Smoke Test
expected: After a full restart of the local instance (ddev restart) the app boots without errors, no migration is pending, the panel login and dashboard load, and an unauthenticated POST to /mcp answers 401.
result: pass

### 2. Connect a real MCP client with OAuth
expected: Adding the server to Claude Code with only the /mcp URL starts a browser sign-in; after the panel login and the consent screen the client is connected, and the connection is listed in the panel under the MCP connections screen.
result: pass

### 3. List tools and read an article
expected: The client lists all 22 tools; get_article on a fictional article returns the canonical Markdown export.
result: pass

### 4. Create an article
expected: create_article with a fictional title returns an id and version 1; the article appears in the panel with the source MCP in its history.
result: pass

### 5. Read CRM data and update a task description
expected: list_projects returns the REST lookup fields; get_task returns description and description_fingerprint; update_task with description_based_on writes the description, and a stale fingerprint is refused with a Czech message.
result: pass

### 6. Sensitive content stays closed
expected: get_article on a sensitive article named by id returns no content, only the Czech message pointing to the panel copy; in the panel the AI Markdown copy shows a warning and copies only after confirmation.
result: pass

### 7. Disconnect the client
expected: Disconnecting the client on the MCP connections screen makes its next tool call fail with an authentication error.
result: pass

## Summary

total: 7
passed: 7
issues: 0
pending: 0
skipped: 0
blocked: 0

## Gaps

[none yet]
