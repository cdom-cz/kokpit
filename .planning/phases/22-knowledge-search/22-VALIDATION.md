---
phase: "22"
slug: "knowledge-search"
status: draft
nyquist_compliant: true
wave_0_complete: true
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

Every command below runs as `ddev exec php -d memory_limit=1G vendor/bin/pest ...` on the HEAD branch after the merge of its wave (and after `ddev exec php artisan migrate` for waves 1 and 2), one process at a time, never `--parallel`. In the worktree each task runs only its `php -l` and grep gate. Test files are created by the task that needs them (tests first inside the task), so no separate Wave 0 plan exists.

| Task ID | Plan | Wave | Req | Behavior | Test Type | Automated Command | File Exists | Status |
|---------|------|------|-----|----------|-----------|-------------------|-------------|--------|
| 22-01-T1 | 01 | 1 | SRCH-01, SRCH-02 | Page finds `zlutoucky` -> `Příliš žluťoučký kůň`, links to the view; Partner, partner without client, user without role 403; guest to login | feature (tracer) | `pest tests/Feature/Knowledge/KnowledgeSearchPageTest.php` | created in task | ⬜ |
| 22-01-T2 | 01 | 1 | SRCH-02, SRCH-04 | Parser caps, NFC, safe tsquery, INC parse; prefix, AND, title above body (50 repeats), newest first; archived never; sub-pages and retrospectives found; sub-page of archived hub not | unit + feature | `pest tests/Unit/Knowledge/SearchQueryTest.php tests/Feature/Knowledge/KnowledgeSearchQueryTest.php` | created in task | ⬜ |
| 22-01-T3 | 01 | 1 | SRCH-01 | Hledání last in Znalosti; no knowledge in the header global search; D-12 targets; pages of 20 (45 articles) survive reload; Czech count forms | feature | `pest tests/Feature/Knowledge/KnowledgeNavigationTest.php tests/Feature/Knowledge/KnowledgeArticleResourceTest.php tests/Feature/Knowledge/KnowledgeSearchPageTest.php tests/Feature/Search/AccentInsensitiveSearchTest.php` | update existing | ⬜ |
| 22-02-T1 | 02 | 2 | SRCH-04 | Row text of causes, timeline, actions, follow-ups returns the hub; triggers for every writer; no history change; 50 000 cap; backfill | schema + feature (tracer) | `pest tests/Feature/Schema/KnowledgeSearchSchemaTest.php tests/Feature/Knowledge/KnowledgeSearchQueryTest.php tests/Feature/Knowledge/KnowledgeSearchPageTest.php tests/Feature/Schema/IncidentTablesTest.php` | created in task | ⬜ |
| 22-02-T2 | 02 | 2 | SRCH-04 | `/Users/example/`, `nginx` in `/etc/nginx/nginx.conf`, `--max-count`; wildcards literal; EXPLAIN uses the GIN indexes; rollback and roll-forward of both migrations; eighteen `_search_index` indexes | schema + feature | `pest tests/Feature/Search/AccentInsensitiveSearchTest.php tests/Feature/Schema/KnowledgeSearchSchemaTest.php tests/Feature/Knowledge/KnowledgeSearchQueryTest.php` | update existing | ⬜ |
| 22-02-T3 | 02 | 2 | SRCH-02 | `INC-0042` first above text hits; bare `42` only with kind Incident; short-query and no-words notices | feature | `pest tests/Feature/Knowledge/KnowledgeSearchQueryTest.php tests/Feature/Knowledge/KnowledgeSearchPageTest.php` | yes | ⬜ |
| 22-06-T1 | 06 | 2 | SRCH-02 | `kokpit:deploy:verify` sixth check: `public.kokpit_cs` present and folding, fails without unaccent | feature (tracer) | `pest tests/Feature/Operations/DeployVerifyCommandTest.php` | update existing | ⬜ |
| 22-06-T2 | 06 | 2 | SRCH-02 | README and CONTRIBUTING name the configuration, triggers, snippet rule and guarding tests | grep + checker | `grep -qF "kokpit_cs" README.md && grep -qF "kokpit_cs" CONTRIBUTING.md && scripts/check-sensitive.sh README.md CONTRIBUTING.md` | update existing | ⬜ |
| 22-03-T1 | 03 | 3 | SRCH-03 | Escape-then-mark; hostile corpus parsed with `Dom\HTMLDocument`: only `<mark>` inside the snippet; sentinels in a body harmless; headlines for the visible ids only; `<mark>` written only by SearchSnippet | unit + feature + arch (tracer) | `pest tests/Unit/Knowledge/SearchSnippetTest.php tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php tests/Arch/KnowledgeSeamTest.php` | created in task | ⬜ |
| 22-03-T2 | 03 | 3 | SRCH-03 | Row meta (kind, folder path, INC and status, sub-page breadcrumb, client and project via the hub), "Shoda v:" section badge, ellipses, stylesheet | feature + human-check | `pest tests/Feature/Knowledge/KnowledgeSearchPageTest.php tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php` | yes | ⬜ |
| 22-03-T3 | 03 | 3 | SRCH-03, SRCH-04 | Trigram-only fragment window on the original text, typography and ligatures, title-only opening words | unit + feature | `pest tests/Unit/Knowledge/SearchSnippetTest.php tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php` | yes | ⬜ |
| 22-04-T1 | 04 | 4 | SRCH-03 | Kind filter end to end in the URL; forged kind dropped; bare number with kind Incident | feature (tracer) | `pest tests/Feature/Knowledge/KnowledgeSearchQueryTest.php tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php tests/Feature/Knowledge/KnowledgeSearchPageTest.php` | yes | ⬜ |
| 22-04-T2 | 04 | 4 | SRCH-03 | Tag (AND), folder subtree, client, project, sub-page via hub; client narrows projects; forged values dropped silently | feature | `pest tests/Feature/Knowledge/SearchFiltersTest.php tests/Feature/Knowledge/KnowledgeSearchQueryTest.php tests/Feature/Knowledge/KnowledgeSearchPageTest.php` | created in task | ⬜ |
| 22-04-T3 | 04 | 4 | SRCH-03 | Help + recent (no sub-pages), filters-only list, empty and empty-library states, reset, loading, failure toast with a content-free report | feature + human-check | `pest tests/Feature/Knowledge/KnowledgeSearchPageTest.php tests/Feature/Knowledge/KnowledgeSearchQueryTest.php tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php tests/Feature/Knowledge/SearchFiltersTest.php` | yes | ⬜ |
| 22-05-T1 | 05 | 5 | SRCH-03 | Canaries of every kind and a row canary: Admin finds them; Partner A, Partner B, partner without client, user without role get no result, count, title or snippet (also with the Admin's ids replayed); guest to login; identical answers for existing and absent canaries | isolation (tracer) | `pest tests/Isolation/KnowledgeSearchVisibilityTest.php` | created in task | ⬜ |
| 22-05-T2 | 05 | 5 | SRCH-03 (D-17) | Channel probe: search page with every needle in `q` and its Livewire component refused for Partner A | audit | `pest --testsuite=Audit` | update existing | ⬜ |

*Status: ⬜ pending · ✅ green · ❌ red · ⚠️ flaky*

---

## Wave 0 Requirements

Covered inside the plans (tests first in the task that needs them):

- [ ] `tests/Feature/Schema/KnowledgeSearchSchemaTest.php` — configuration, generated column, triggers, caps, backfill, EXPLAIN, rollback (22-02-T1, T2)
- [ ] `tests/Unit/Knowledge/SearchQueryTest.php` (22-01-T2), `tests/Unit/Knowledge/SearchSnippetTest.php` (22-03-T1, T3)
- [ ] `tests/Feature/Knowledge/KnowledgeSearchQueryTest.php` (22-01-T2), `KnowledgeSearchPageTest.php` (22-01-T1), `KnowledgeSearchSnippetTest.php` (22-03-T1), `SearchFiltersTest.php` (22-04-T2)
- [ ] `tests/Isolation/KnowledgeSearchVisibilityTest.php` — canaries (22-05-T1)
- [ ] Updates: `AccentInsensitiveSearchTest.php` (22-02-T2), `KnowledgeNavigationTest.php` and `KnowledgeArticleResourceTest.php` (22-01-T3), `PartnerMatrix.php` (22-01-T1), `ChannelProbe.php` (22-05-T2), `DeployVerifyCommandTest.php` (22-06-T1)
- [ ] Corpus fixture helper `tests/Support/KnowledgeSearchCorpus.php` (22-01-T2, extended in 22-02)

---

## Manual-Only Verifications

`workflow.human_verify_mode` is end-of-phase: these run once after the phase, in addition to the automated tests that cover the same behaviour.

| Behavior | Plan / Task | Why manual |
|----------|-------------|------------|
| Result row look, mark contrast and focus ring in light and dark mode; hostile script text visible as characters in a real browser | 22-03-T2 | UI-SPEC backstop asks for a browser-level check beyond the DOM assertion |
| Help block, list headings, empty states, reset controls and the loading indicator of a slow search | 22-04-T3 | visual and timing check of the states |

---

## Validation Sign-Off

- [ ] All tasks have `<automated>` verify or Wave 0 dependencies
- [ ] Sampling continuity: no 3 consecutive tasks without automated verify
- [ ] Wave 0 covers all MISSING references
- [ ] No watch-mode flags
- [ ] Feedback latency < 120s
- [ ] `nyquist_compliant: true` set in frontmatter

**Approval:** pending
