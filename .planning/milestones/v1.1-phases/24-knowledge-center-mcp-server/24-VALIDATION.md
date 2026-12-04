---
phase: "24"
slug: knowledge-center-mcp-server
status: draft
nyquist_compliant: false
wave_0_complete: false
created: "2026-12-02"
---

# Phase 24 — Validation Strategy

> Per-phase validation contract for feedback sampling during execution.

---

## Test Infrastructure

| Property | Value |
|----------|-------|
| **Framework** | Pest v5 on PHPUnit; `laravel/mcp` test helpers (`KokpitServer::tool(...)`, `assertOk`, `assertSee`, `assertHasErrors`, `assertNotRegistered`) |
| **Config file** | `phpunit.xml` (suites Unit, Feature, Arch, Isolation, Audit, Concurrency), `tests/Pest.php` |
| **Quick run command** | `ddev exec vendor/bin/pest tests/Feature/Mcp` (after merge into the HEAD branch) |
| **Full suite command** | `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` plus `ddev exec vendor/bin/pest --testsuite=Audit` |
| **Static analysis / style** | `vendor/bin/phpstan analyse` (level 8), `vendor/bin/pint --test` |
| **Estimated runtime** | ~300 seconds (full suite) |

---

## Sampling Rate

Worktree versus DDEV (plan-check Info 11): development happens in git worktrees, which have no vendor/ directory and must not touch the shared database. In a worktree only `php -l`, the plans' grep gates, the composer lock gate and `scripts/check-sensitive.sh` run. Pint, PHPStan, Pest, migrations, `composer install` and `composer check-licenses` run only after the wave is merged into the HEAD branch, in DDEV, one process at a time, never `pest --parallel` (.claude/CLAUDE.md). The earlier wording "Pint and static analysis in the worktree" was wrong and is replaced by this paragraph.

Fast feedback versus full gate (plan-check Warning 8, PD-24-21 in 24-01-PLAN.md), both accepted:

- **Fast feedback, per task commit:** worktree `php -l` and greps (seconds); after the wave merge, the task's targeted Pest files, `ddev exec php -d memory_limit=1G vendor/bin/pest <the plan's test files>` (well under a minute each)
- **Full gate, per wave merge (accepted long-running gate, about 300 seconds):** `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency`, `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Audit`, `ddev composer stan`, `ddev composer lint`, `ddev composer check-licenses`
- **Phase gate, after wave 6 (24-10, accepted long-running gate):** the full gate plus the 8-process, 3-round MCP idempotency concurrency test and the one-off `route:cache` check, then the manual smoke test with an MCP client before `/gsd-verify-work`
- **Max feedback latency:** fast feedback under 60 seconds per targeted file; the full and phase gates are accepted at about 300 seconds and more

---

## Per-Task Verification Map

| Task ID | Plan | Wave | Requirement | Threat Ref | Secure Behavior | Test Type | Automated Command | File Exists | Status |
|---------|------|------|-------------|------------|-----------------|-----------|-------------------|-------------|--------|
| 24-01-T1 | 24-01 | 1 | MCP-01 | T-24-SC | laravel/mcp legitimacy and its full lock delta with licenses confirmed by the owner before any Composer command | manual (blocking checkpoint) | — | n/a | ⬜ pending |
| 24-01-T2 | 24-01 | 1 | MCP-01, MCP-02 | T-24-01, T-24-02, T-24-03, T-24-SC | get_article returns the export byte for byte with knowledge:read; Partner and guest 401; missing ability hidden and refused; lock adds only laravel/mcp under MIT | feature | `pest tests/Feature/Mcp/GetArticleToolTest.php` | ❌ W0 (created by the task) | ⬜ pending |
| 24-01-T3 | 24-01 | 1 | MCP-01 | T-24-01 | Nine abilities on the token screen with Czech labels | feature | `pest tests/Feature/Api/ApiTokenScreenTest.php` | ✅ (extend) | ⬜ pending |
| 24-02-T1 | 24-02 | 2 | MCP-01, MCP-08 | T-24-07, T-24-10 | Six ability registries; single-ability tokens list exactly their tools; /mcp declared Admin-only in the Partner matrix | feature + audit | `pest tests/Feature/Mcp/McpServerTest.php tests/Audit/AccessMatrixTest.php` | ❌ W0 | ⬜ pending |
| 24-02-T2 | 24-02 | 2 | MCP-02 | T-24-08, T-24-09 | Every kind readable; one not-found for unknown, malformed, sensitive, archived, sub-page of an archived or sensitive hub; ceiling error | feature | `pest tests/Feature/Mcp/GetArticleToolTest.php` | ❌ W0 | ⬜ pending |
| 24-02-T3 | 24-02 | 2 | MCP-01 | T-24-07 | Legacy handshake, tools-only capabilities, IssueApiToken with the MCP abilities | feature | `pest tests/Feature/Mcp/McpServerTest.php tests/Feature/Api/IssueApiTokenTest.php` | ✅ (extend) / ❌ W0 | ⬜ pending |
| 24-03-T1 | 24-03 | 3 | MCP-02 | T-24-11 | search_knowledge finds visible articles with plain snippets; hidden articles and hidden-hub sub-pages never surface | feature | `pest tests/Feature/Mcp/KnowledgeReadToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-03-T2 | 24-03 | 3 | MCP-02 | T-24-11, T-24-13 | Filters and pages of 20 as in the panel; list_recent with the sub-page rule | feature | `pest tests/Feature/Mcp/KnowledgeReadToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-03-T3 | 24-03 | 3 | MCP-02 | T-24-12, T-24-14 | Folder and tag counts over visible articles only; knowledge tags only; panel counts unchanged | feature | `pest tests/Feature/Mcp/KnowledgeReadToolsTest.php tests/Feature/Knowledge/FolderTreeTest.php` | ❌ W0 | ⬜ pending |
| 24-04-T1 | 24-04 | 3 | MCP-03, MCP-04, MCP-07 | T-24-15, T-24-16, T-24-18 | create_article through SaveArticle; guard refuses ambiguous and blocking without values; share flag never set; source mcp | feature | `pest tests/Feature/Mcp/CreateArticleToolTest.php tests/Feature/Operations/ActivitySourceTest.php` | ❌ W0 | ⬜ pending |
| 24-04-T2 | 24-04 | 3 | MCP-01, MCP-07 | T-24-17, T-24-20 | Write calls in the api-write bucket, reads in api-read, Czech 429; token_id on MCP activity rows only | feature | `pest tests/Feature/Mcp/McpWriteChannelTest.php` | ❌ W0 | ⬜ pending |
| 24-04-T3 | 24-04 | 3 | MCP-03 | T-24-19 | Idempotent replay, mismatch, in-progress, invalid key, release on failure, per-token keys | feature | `pest tests/Feature/Mcp/McpWriteChannelTest.php` | ❌ W0 | ⬜ pending |
| 24-05-T1 | 24-05 | 3 | MCP-05 | T-24-21, T-24-22 | list_projects and get_project equal the REST lookups; archived excluded; uniform not-found | feature | `pest tests/Feature/Mcp/CrmReadToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-05-T2 | 24-05 | 3 | MCP-05 | T-24-21, T-24-23 | Clients with id and name only | feature | `pest tests/Feature/Mcp/CrmReadToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-05-T3 | 24-05 | 3 | MCP-05 | T-24-21, T-24-24 | Tasks with REST fields only; project and status filters; paging | feature | `pest tests/Feature/Mcp/CrmReadToolsTest.php tests/Feature/Api/LookupTest.php` | ❌ W0 | ⬜ pending |
| 24-06-T1 | 24-06 | 4 | MCP-03 | T-24-25 | update_article with base version and redaction number; stale refused in Czech | feature | `pest tests/Feature/Mcp/UpdateArticleToolTest.php` | ❌ W0 | ⬜ pending |
| 24-06-T2 | 24-06 | 4 | MCP-03, MCP-07 | T-24-26, T-24-27, T-24-28, T-24-29 | Every kind under its rules; hub metadata; retrospective sections; sensitive mark only; sharing withdrawal; guard; hidden-hub sub-page not found | feature | `pest tests/Feature/Mcp/UpdateArticleToolTest.php` | ❌ W0 | ⬜ pending |
| 24-06-T3 | 24-06 | 4 | MCP-04 | T-24-30 | create_tag dedupes case and diacritics; canonical names on attach; tags-only update without a version | feature | `pest tests/Feature/Mcp/KnowledgeTagToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-07-T1 | 24-07 | 4 | MCP-06, MCP-07 | T-24-33, T-24-34, T-24-35 | create_task gap-free KEY-N, refused create consumes no number, idempotent replay, escaped plain text | feature | `pest tests/Feature/Mcp/TaskWriteToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-07-T2 | 24-07 | 4 | MCP-06 | T-24-31 | update_task allowlist; billing keys and board flag unreachable; panel notifications | feature | `pest tests/Feature/Mcp/TaskWriteToolsTest.php tests/Feature/Tasks/TaskUpdateTest.php` | ❌ W0 | ⬜ pending |
| 24-07-T3 | 24-07 | 4 | MCP-06 | T-24-32 | Comments always internal, no Partner notification, no activity row, idempotent | feature | `pest tests/Feature/Mcp/TaskWriteToolsTest.php tests/Feature/Tasks/PartnerTaskCommentsTest.php` | ❌ W0 | ⬜ pending |
| 24-08-T1 | 24-08 | 5 | MCP-03, MCP-07 | T-24-36 | create_incident with metadata and the next INC number | feature | `pest tests/Feature/Mcp/IncidentToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-08-T2 | 24-08 | 5 | MCP-02, MCP-03 | T-24-36, T-24-38, T-24-40 | Rows in one transaction; a refused row leaves nothing and no lost number; idempotent; hub rows beside the export, no task id | feature | `pest tests/Feature/Mcp/IncidentToolsTest.php tests/Feature/Mcp/GetArticleToolTest.php` | ❌ W0 | ⬜ pending |
| 24-08-T3 | 24-08 | 5 | MCP-03, MCP-07 | T-24-36, T-24-37, T-24-38, T-24-39 | Rows added, changed and removed on a visible hub through the ChangeIncident* Actions; guard on add and update; hidden hubs and foreign rows refused; removal audited | feature | `pest tests/Feature/Mcp/IncidentToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-09-T1 | 24-09 | 5 | MCP-03, MCP-07 | T-24-41 | add_incident_page through AddIncidentPage, ArticleWriteInput::forUpdate and SaveArticle | feature | `pest tests/Feature/Mcp/PageRetrospectiveToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-09-T2 | 24-09 | 5 | MCP-03 | T-24-41, T-24-42, T-24-43 | Sub-pages only on visible hubs; guard; idempotent; sensitive mark | feature | `pest tests/Feature/Mcp/PageRetrospectiveToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-09-T3 | 24-09 | 5 | MCP-03 | T-24-42 | One live retrospective, a sensitive one not found | feature | `pest tests/Feature/Mcp/PageRetrospectiveToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-10-T1 | 24-10 | 6 | MCP-01, MCP-08 | T-24-44 | Matrix declares the 22 tools next to the endpoint row; every token state 401 on every verb; per-ability tool walk | audit | `pest tests/Audit/McpAccessTest.php` | ❌ W0 | ⬜ pending |
| 24-10-T2 | 24-10 | 6 | MCP-02, MCP-07, MCP-08 | T-24-45, T-24-46 | Canaries leak through no tool or error; the sensitive hub's id and reference never appear; value-free Czech errors; MCP seam rules | audit + feature + arch | `pest tests/Audit/McpCanaryAuditTest.php tests/Feature/Mcp/ToolErrorsTest.php tests/Arch/McpSeamTest.php` | ❌ W0 | ⬜ pending |
| 24-10-T3 | 24-10 | 6 | MCP-03 (D-12), all | T-24-47, T-24-48 | One article from 8 parallel calls with one key; phase gate incl. Audit, PHPStan, Pint, licenses, route cache | concurrency + gate | `pest tests/Concurrency/McpIdempotencyConcurrencyTest.php` then the phase gate | ❌ W0 | ⬜ pending |

Task numbering concurrency (KEY-N) and incident number concurrency are not re-proven over MCP: the MCP tools call CreateTask and SaveArticle::createOfKind unchanged, so the existing tests/Concurrency/TaskNumberConcurrencyTest.php and IncidentNumberConcurrencyTest.php cover them; 24-07 and 24-08 prove the refused create and the replay. The research row "McpTaskNumberingTest" is replaced by this note.

*Status: ⬜ pending · ✅ green · ❌ red · ⚠️ flaky*

---

## Wave 0 Requirements

Every Wave 0 file is created test-first by the task that needs it (no separate scaffold plan):

- [ ] `tests/Support/McpHttp.php` — JSON-RPC body and header builder for both protocol eras (24-01 T2)
- [ ] `tests/Feature/Mcp/*.php` — GetArticleTool (24-01, 24-02, 24-08), McpServer (24-02), KnowledgeReadTools (24-03), CreateArticleTool and McpWriteChannel (24-04), CrmReadTools (24-05), UpdateArticleTool and KnowledgeTagTools (24-06), TaskWriteTools (24-07), IncidentTools (24-08), PageRetrospectiveTools (24-09), ToolErrors (24-10)
- [ ] `PartnerMatrix::mcpEndpoint()` (24-02) and `::mcpTools()` (24-10); `tests/Audit/McpAccessTest.php` and `tests/Audit/McpCanaryAuditTest.php` (24-10)
- [ ] `tests/Arch/McpSeamTest.php` (24-10)
- [ ] `tests/Concurrency/McpIdempotencyConcurrencyTest.php` with `mcp-idempotency-worker.php` (24-10)
- [ ] `composer require laravel/mcp:^1.3` and the `ApiAbility` cases with lang keys (24-01), the activity `source` CHECK migration (24-04)

---

## Manual-Only Verifications

| Behavior | Requirement | Why Manual | Test Instructions |
|----------|-------------|------------|-------------------|
| Real MCP client connects with a static bearer token and lists tools | MCP-01 | Third-party client compatibility cannot be asserted in Pest | Issue a token, connect Claude Code or MCP Inspector to `/mcp`, list tools, call one read and one write tool |
| `route:cache` works with the MCP route registration | MCP-01 | Needs the production optimize pipeline | Run `php artisan route:cache` in DDEV and repeat a tool call |

---

## Validation Sign-Off

- [ ] All tasks have `<automated>` verify or Wave 0 dependencies
- [ ] Sampling continuity: no 3 consecutive tasks without automated verify
- [ ] Wave 0 covers all MISSING references
- [ ] No watch-mode flags
- [ ] Feedback latency < 300s
- [ ] `nyquist_compliant: true` set in frontmatter

**Approval:** pending
