---
phase: "23"
slug: "client-sharing-and-ai-export"
status: draft
nyquist_compliant: false
wave_0_complete: false
created: "2026-11-29"
---

# Phase 23 — Validation Strategy

> Per-phase validation contract for feedback sampling during execution.

---

## Test Infrastructure

| Property | Value |
|----------|-------|
| **Framework** | Pest 5 on PHPUnit 13 with the Laravel plugin |
| **Config file** | `phpunit.xml`, `tests/Pest.php` (suites Unit, Feature, Arch, Isolation, Audit, Concurrency) |
| **Quick run command** | `ddev exec vendor/bin/pest tests/Feature/Knowledge/<File>Test.php` (after merge into the HEAD branch) |
| **Full suite command** | `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency`, then `--testsuite=Audit`, Pint and PHPStan |
| **Constraint** | No suites or migrations inside a worktree; no `--parallel` |

---

## Sampling Rate

- **After every task commit (worktree):** cheap checks only (Pint on touched files, PHPStan where it needs no DB)
- **After every plan wave (HEAD branch):** run the touched test files with `ddev exec vendor/bin/pest <files>`
- **Before `/gsd-verify-work`:** full suite, Audit suite, Pint and PHPStan green
- **Max feedback latency:** 300 seconds

---

## Per-Task Verification Map

See the Phase Requirements -> Test Map in `23-RESEARCH.md` (Validation Architecture). The planner fills task IDs per plan.

| Requirement | Test file(s) | File Exists | Status |
|-------------|--------------|-------------|--------|
| SHARE-01 | `tests/Feature/Knowledge/ShareArticleTest.php`, `ShareActionScreenTest.php`, `SharingWithdrawalTest.php` | ❌ W0 | ⬜ pending |
| SHARE-02, SHARE-03 | `tests/Isolation/SharedKnowledgeVisibilityTest.php`, `tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php`, `KnowledgeAttachmentRouteTest.php` | ❌ W0 / ✅ extend | ⬜ pending |
| SHARE-04, SEC-04 | `tests/Isolation/CanaryRegistryTest.php`, `RouteWalkTest.php`, Audit suite | ✅ extend | ⬜ pending |
| AI-01, AI-02 | `tests/Feature/Knowledge/ArticleMarkdownExportTest.php`, `CopyMarkdownForAiActionTest.php` | ❌ W0 | ⬜ pending |

*Status: ⬜ pending · ✅ green · ❌ red · ⚠️ flaky*

---

## Wave 0 Requirements

- [ ] new test files listed above
- [ ] `KnowledgeFixtures::shared(...)` helper
- [ ] extended `CanaryRegistry` knowledge fixture, `PartnerMatrix` rows, `RouteWalkTest` `my-knowledge` row
- [ ] promote `symfony/yaml` to `require`

---

## Manual-Only Verifications

All phase behaviors have automated verification.

---

## Validation Sign-Off

- [ ] All tasks have `<automated>` verify or Wave 0 dependencies
- [ ] Sampling continuity: no 3 consecutive tasks without automated verify
- [ ] Wave 0 covers all MISSING references
- [ ] No watch-mode flags
- [ ] Feedback latency < 300s
- [ ] `nyquist_compliant: true` set in frontmatter

**Approval:** pending
