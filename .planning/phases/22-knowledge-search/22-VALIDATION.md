---
phase: "22"
slug: "knowledge-search"
status: draft
nyquist_compliant: false
wave_0_complete: false
created: "2026-11-28"
---

# Phase 22 — Validation Strategy

> Per-phase validation contract for feedback sampling during execution.

---

## Test Infrastructure

| Property | Value |
|----------|-------|
| **Framework** | Pest 5.3.7 (+ pest-plugin-laravel 5.0) |
| **Config file** | `phpunit.xml` (DB `kokpit_test`; suites Unit, Arch, Feature, Isolation, Concurrency, Audit) |
| **Quick run command** | `ddev exec php -d memory_limit=1G vendor/bin/pest --filter=KnowledgeSearch` (after merge, not in a worktree) |
| **Full suite command** | `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` (no `--parallel`) |
| **Estimated runtime** | ~600 seconds (full), ~60 seconds (quick) |

---

## Sampling Rate

- **After every task commit (worktree):** `vendor/bin/pint --test` on touched files and `scripts/check-sensitive.sh` (no DB)
- **After every plan wave:** the quick run command, after migrating on the HEAD branch
- **Before `/gsd-verify-work`:** full suite plus `--testsuite=Audit` must be green
- **Max feedback latency:** 120 seconds

---

## Per-Task Verification Map

| Req | Behavior | Test Type | Automated Command | File Exists |
|-----|----------|-----------|-------------------|-------------|
| SRCH-01 | Page last in Knowledge group, admin only, Partner 403; global search returns no knowledge result | feature + arch | `pest tests/Feature/Knowledge/KnowledgeSearchPageTest.php tests/Feature/Knowledge/KnowledgeNavigationTest.php` | ❌ W0 |
| SRCH-02 | Diacritics/case/prefix; title above body; AND of words; INC number first | feature (DB) | `pest tests/Feature/Knowledge/KnowledgeSearchQueryTest.php` | ❌ W0 |
| SRCH-02 | `kokpit_cs`, generated vector, triggers, section cap, indexes used | schema | `pest tests/Feature/Schema/KnowledgeSearchSchemaTest.php` | ❌ W0 |
| SRCH-03 | Snippet escaping, only `<mark>` live, sentinels harmless | feature | `pest tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php` | ❌ W0 |
| SRCH-03 | Filters, URL round trip, forged values dropped, pagination | feature (Livewire) | `pest tests/Feature/Knowledge/KnowledgeSearchPageTest.php` | ❌ W0 |
| SRCH-03/04 | Canary articles: no result, count, title or snippet for non-admin | isolation | `pest tests/Isolation/KnowledgeSearchVisibilityTest.php` | ❌ W0 |
| SRCH-04 | Sub-pages, paths, flags, follow-up text found | feature (DB) | `pest tests/Feature/Knowledge/KnowledgeSearchQueryTest.php` | ❌ W0 |
| D-17 | Page declared in `PartnerMatrix`; audit green | audit | `pest --testsuite=Audit` | update existing |

*Status: ⬜ pending · ✅ green · ❌ red · ⚠️ flaky*

---

## Wave 0 Requirements

- [ ] `tests/Feature/Schema/KnowledgeSearchSchemaTest.php` — configuration, generated column, triggers, caps, EXPLAIN, rollback
- [ ] `tests/Feature/Knowledge/KnowledgeSearchQueryTest.php`, `KnowledgeSearchSnippetTest.php`, `KnowledgeSearchPageTest.php`
- [ ] `tests/Isolation/KnowledgeSearchVisibilityTest.php` — canaries
- [ ] Update `AccentInsensitiveSearchTest.php`, `KnowledgeNavigationTest.php`, `PartnerMatrix.php`
- [ ] Corpus fixture helper in `tests/Support`

---

## Manual-Only Verifications

All phase behaviors have automated verification.

---

## Validation Sign-Off

- [ ] All tasks have `<automated>` verify or Wave 0 dependencies
- [ ] Sampling continuity: no 3 consecutive tasks without automated verify
- [ ] Wave 0 covers all MISSING references
- [ ] No watch-mode flags
- [ ] Feedback latency < 120s
- [ ] `nyquist_compliant: true` set in frontmatter

**Approval:** pending
