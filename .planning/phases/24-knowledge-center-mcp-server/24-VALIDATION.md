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

- **After every task commit:** Pint and static analysis in the worktree; targeted `pest tests/Feature/Mcp/<file>` after the merge
- **After every plan wave:** Full Feature + Arch + Isolation + Concurrency suite and the Audit suite in DDEV
- **Before `/gsd-verify-work`:** Full suite and Audit green, `composer check-licenses`, one-off `route:cache` check, manual smoke test with an MCP client
- **Max feedback latency:** 300 seconds

---

## Per-Task Verification Map

| Task ID | Plan | Wave | Requirement | Threat Ref | Secure Behavior | Test Type | Automated Command | File Exists | Status |
|---------|------|------|-------------|------------|-----------------|-----------|-------------------|-------------|--------|
| 24-XX-XX | TBD | TBD | MCP-01 | — | Unauthenticated, revoked, expired, Partner tokens get 401 on every verb; abilities enforced per tool | audit | `pest tests/Audit/McpAccessTest.php` | ❌ W0 | ⬜ pending |
| 24-XX-XX | TBD | TBD | MCP-02 | — | Sensitive and archived articles never returned, counted or snippeted | feature | `pest tests/Feature/Mcp/KnowledgeReadToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-XX-XX | TBD | TBD | MCP-03 | — | Stale version/redaction refused; secret guard blocks without echoing values; sharing never set | feature | `pest tests/Feature/Mcp/KnowledgeWriteToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-XX-XX | TBD | TBD | MCP-03 | — | Idempotent replay, mismatch and in-progress for `create_article` | feature + concurrency | `pest tests/Feature/Mcp/McpIdempotencyTest.php tests/Concurrency/McpIdempotencyConcurrencyTest.php` | ❌ W0 | ⬜ pending |
| 24-XX-XX | TBD | TBD | MCP-04 | — | Tag creation dedupes case/diacritics variants; client tags never exposed | feature | `pest tests/Feature/Mcp/KnowledgeTagToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-XX-XX | TBD | TBD | MCP-05 | — | CRM reads return only REST resource keys; archived excluded; uniform 404 | feature | `pest tests/Feature/Mcp/CrmReadToolsTest.php` | ❌ W0 | ⬜ pending |
| 24-XX-XX | TBD | TBD | MCP-06 | — | Task numbering gap-free under concurrency; billing keys ignored; comments always internal | feature + concurrency | `pest tests/Feature/Mcp/TaskWriteToolsTest.php tests/Concurrency/McpTaskNumberingTest.php` | ❌ W0 | ⬜ pending |
| 24-XX-XX | TBD | TBD | MCP-07 | — | Activity rows carry `source = mcp` and metadata only | feature | `pest tests/Feature/Mcp/McpActivityTest.php` | ❌ W0 | ⬜ pending |
| 24-XX-XX | TBD | TBD | MCP-08 | — | Partner matrix complete for the endpoint and every tool; canaries leak nothing | audit | `pest --testsuite=Audit` | ❌ W0 | ⬜ pending |
| 24-XX-XX | TBD | TBD | MCP-01..08 | — | MCP code uses no raw tables, no scope bypass, no Markdown renderer; every tool extends `KokpitTool` and is registered | arch | `pest tests/Arch/McpSeamTest.php` | ❌ W0 | ⬜ pending |

*Status: ⬜ pending · ✅ green · ❌ red · ⚠️ flaky*

---

## Wave 0 Requirements

- [ ] `tests/Support/McpHttp.php` — JSON-RPC body and header builder for both protocol eras
- [ ] `tests/Feature/Mcp/*.php` — feature test files listed above
- [ ] `tests/Audit/McpAccessTest.php` and `PartnerMatrix::mcpEndpoint()` data
- [ ] `tests/Arch/McpSeamTest.php`
- [ ] `tests/Concurrency/McpIdempotencyConcurrencyTest.php` and `McpTaskNumberingTest.php`
- [ ] `composer require laravel/mcp:^1.3`, activity `source` CHECK migration, `ApiAbility` cases and lang keys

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
