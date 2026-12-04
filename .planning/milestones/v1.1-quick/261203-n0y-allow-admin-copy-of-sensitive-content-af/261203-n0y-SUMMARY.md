---
phase: 261203-n0y-allow-admin-copy-of-sensitive-content-af
plan: 261203-n0y
status: complete
subsystem: knowledge, mcp
tags: [sensitive-content, ai-export, livewire, mcp, security]
requires:
  - Phase 23 canonical Markdown export and Copy as Markdown for AI action
  - Phase 24 MCP knowledge tools
provides:
  - ArticleMarkdownExport::handleAfterSensitiveWarning() and isSensitiveContent()
  - warning and confirmed preview of sensitive content on the four view screens
  - fixed Czech MCP answer mcp.errors.sensitive for sensitive content named by id
affects: [SEC-04, AI-02, MCP-02, MCP-03, MCP-07, MCP-08]
key-files:
  created:
    - app/Mcp/Support/SensitiveContentRefused.php
  modified:
    - app/Domain/Knowledge/Export/ArticleMarkdownExport.php
    - app/Domain/Knowledge/Exceptions/SensitiveArticleNotExportable.php
    - app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
    - app/Filament/Resources/KnowledgeArticleResource/Pages/ViewKnowledgeArticle.php
    - app/Mcp/Support/ArticleReader.php
    - app/Mcp/Support/ToolErrors.php
    - app/Mcp/Support/IncidentRows.php
    - app/Mcp/Support/ArticleWriteInput.php
    - app/Mcp/Tools/Knowledge
    - app/Mcp/Servers/KokpitServer.php
    - lang/cs/knowledge.php
    - lang/cs/mcp.php
decisions:
  - "Sensitive content covers a sensitive article or incident and every sub-page of a sensitive incident; the exporter is fail-closed with one opt-in used only by the confirm step (WR-04)"
  - "The confirmed text travels only through a locked page property consumed once, never through action arguments"
  - "MCP treats every sub-page of an archived hub as not found, while the panel treats a sub-page of an archived sensitive hub as sensitive"
estimate:
  tokens: 130000
actuals:
  tokens: 31600
  tasks: 3
  commits: 3
commits: 3
plan_head_before: 3364408da0b3c739883189a00f8c0be2cf779748
plan_head_after: c80377f7182ddd2729b9f6a00156fd97e515f033
metrics:
  completed: 2026-12-03
---

# Quick Task 261203-n0y: Confirmed AI copy of sensitive content and MCP sensitive refusal

The Admin can now copy sensitive knowledge as Markdown for AI after confirming a warning, every other export path stays
fail-closed (WR-04 closed), and MCP answers a fixed Czech message that points to that panel path instead of not found.

## Tasks

| Task | Commit | Result |
| ---- | ------ | ------ |
| 1. Fail-closed exporter, warning and confirmed preview in the panel | 87001629a0428caaf6e3c97c5c27cd9391c9ecc6a0428c | done |
| 2. MCP sensitive message on the read and every write path | fd437c22 | done |
| 3. Amendment notes in the planning docs | c80377f7 | done, text only, no status change |

## Verification (main tree, DDEV, one process at a time)

- Task 1 targeted files: 590 passed (11732 assertions).
- Task 2 MCP tests, MCP audits and McpSeamTest: 322 passed (60890 assertions).
- Tests of the review fix commits c0a5440b, e02bd2dc and 3364408d (first run): 852 passed (3377 assertions); no fix
  commit was needed.
- Full suite (Unit, Arch, Feature, Isolation, Concurrency, Audit) at c80377f7: 10669 passed, 3 skipped (231765
  assertions), 1639.54 s, exit 0. The 3 skips are the "many pages" cases of WorkReportPdfTest, untouched here.
- `composer stan`: no errors. `composer lint`: passed.
- The grep gates of all three tasks passed; the lefthook hook (sensitive content, gitleaks) ran on every commit.
- RED was observed before each implementation (11 failures in Task 1, 17 in Task 2).

DDEV runs with mutagen: the first test run after an edit read stale files, so `ddev mutagen sync` was run before every
later run.

## Deviations from Plan

**1. [Rule 1 - Bug] ArticleReader::sensitive() requires a live hub for every sub-page**

- Found during: Task 2.
- Issue: the query described in the plan matched any live article with its own `sensitive` flag, so a sensitive sub-page
  of an archived hub would get the sensitive text. The must-have truth requires not found for every sub-page of an
  archived hub.
- Fix: the sub-page branch requires a live parent; GetArticleToolTest covers the case.
- Commit: fd437c22.

Small additions: the three new helpers in ArticleScreens are private and called through `self::`; the `mcp.php` header
comment notes that the sensitive text quotes a panel action label. Each task is one commit, as the plan asks, so there
is no separate RED commit.

## Outstanding

- Human check (end of phase, not run): as the Admin, open a sensitive article and a non-sensitive sub-page of a
  sensitive incident, click Kopírovat jako Markdown pro AI, confirm the warning and copy the text; a non-sensitive
  article still opens the preview at once. Optionally ask a connected MCP client to read a sensitive article.

## Known limits

- The server cannot tell whether the warning was displayed: an Admin session that sends mount and callMountedAction by
  hand does what the confirm click does. Non-Admins get 404.
- The confirm handler does not re-check that the warning mode was the one mounted. A hand-made callMountedAction on an
  open preview of non-sensitive content runs it (Admin only; covered by no test).

## Known Stubs

None.

## Threat Flags

None beyond the plan's threat model.

## Self-Check: PASSED
