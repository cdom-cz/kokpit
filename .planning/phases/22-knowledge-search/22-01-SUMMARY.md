---
phase: 22-knowledge-search
plan: 01
subsystem: knowledge-search
tags: [postgres, full-text-search, tsvector, filament, livewire, pest]

requires:
  - phase: 21-incidents-and-retrospectives
    provides: incident hubs, sub-pages and retrospectives in knowledge_articles, their resources and view screens
provides:
  - "public.kokpit_cs text-search configuration (unaccent then simple), guarded creation"
  - "knowledge_articles.search_vector (generated, weighted A title, B body, C four row sections) and its GIN index"
  - "four nullable section text columns with kind and 50 000 character CHECK constraints (filled by 22-02 triggers)"
  - "SearchQuery, KnowledgeSearch, SearchHit: parser, scoped search with lexicographic ranking, result DTO"
  - "KnowledgeSearchPage (slug knowledge-search), last item of the Knowledge group, Admin only"
  - "knowledge.search.* Czech copy of the whole phase"
  - "Partner matrix row and test corpus Tests\\Support\\KnowledgeSearchCorpus"
affects: [22-02, 22-03, 22-04, 22-05, 22-06]

actuals:
  tokens: 16700
  tasks: 3
  commits: 3
plan_head_before: 6422273e7459ae68734823f813a7d3de1a4b86cd
plan_head_after: 1f5ff23ef68fb346348143ad1cb87469cdbf5f13

tech-stack:
  added: []
  patterns:
    - "search class adds predicates to a scoped Eloquent builder only (forViewer / within), never its own base"
    - "tsquery text built in PHP from letter, digit and mark runs only, always a bound value"
    - "lexicographic order: title tier, ts_rank_cd, edited_at, id (a single score does not rank titles above bodies)"
    - "page state: untyped #[Url] q, form draft in $data, results recomputed per render, never a public property"

key-files:
  created:
    - database/migrations/2026_11_29_000100_add_knowledge_search_document.php
    - app/Domain/Knowledge/Queries/SearchQuery.php
    - app/Domain/Knowledge/Queries/KnowledgeSearch.php
    - app/Domain/Knowledge/Queries/SearchHit.php
    - app/Filament/Pages/KnowledgeSearchPage.php
    - resources/views/filament/pages/knowledge-search.blade.php
    - tests/Support/KnowledgeSearchCorpus.php
    - tests/Feature/Knowledge/KnowledgeSearchPageTest.php
    - tests/Feature/Knowledge/KnowledgeSearchQueryTest.php
    - tests/Unit/Knowledge/SearchQueryTest.php
  modified:
    - lang/cs/knowledge.php
    - tests/Support/PartnerMatrix.php
    - tests/Feature/Knowledge/KnowledgeNavigationTest.php
    - tests/Feature/Knowledge/KnowledgeArticleResourceTest.php

key-decisions:
  - "affected_system stays out of the search document (PD-22-3); adding it later is one generated-column change plus one index"
  - "A word that has no token (for example ---) gets a literal false full-text leg in 22-01; 22-02 replaces it with the substring leg in the same per-word group"
  - "The page number is capped at 100000 in KnowledgeSearch so a forged page never becomes an overflowing offset"
  - "The no-result state is a minimal Filament empty state in 22-01; 22-04 owns the full state set"

patterns-established:
  - "Pest helper prefixes per file (knowledgeSearchPage, knowledgeSearchQuery, searchQuery) and one search helper per feature test file"
  - "Source scan on tokens of KnowledgeSearch.php for scope escapes (withoutGlobalScope, withTrashed, onlyTrashed, DB, from())"

requirements-completed: [SRCH-01, SRCH-02, SRCH-04]

coverage:
  - id: D1
    description: "Hledání is the last item of the Znalosti group for the Admin, absent for a Partner, and the header search holds no knowledge"
    requirement: SRCH-01
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeNavigationTest.php; tests/Feature/Knowledge/KnowledgeSearchPageTest.php#keeps knowledge out of the header search while the page finds it"
        status: unknown
    human_judgment: false
  - id: D2
    description: "zlutoucky, ZLUTOUCKY and Žluťoučký find Příliš žluťoučký kůň; konfig finds konfigurace; words AND; title above body; newest first"
    requirement: SRCH-02
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchQueryTest.php; tests/Unit/Knowledge/SearchQueryTest.php"
        status: unknown
    human_judgment: false
  - id: D3
    description: "Sub-pages and retrospectives are found, archived knowledge and sub-pages of an archived hub are not"
    requirement: SRCH-04
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchQueryTest.php#finds a general article, a hub, a sub-page and a retrospective, and never archived knowledge"
        status: unknown
    human_judgment: false
  - id: D4
    description: "Pages of 20 with the page in the URL, each kind linked to its own view screen, Czech count forms in a polite live region"
    requirement: SRCH-01
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchPageTest.php (where a result opens, pages of 20 and the count line)"
        status: unknown
    human_judgment: false

duration: not timed
completed: 2026-11-29
status: complete
---

# Phase 22 Plan 01: Knowledge Search Tracer Summary

**Admin-only "Hledání" page over a PostgreSQL full-text document (`kokpit_cs` unaccent configuration, generated weighted `search_vector`), with a never-throwing query parser and a search class that only adds predicates to the scoped `KnowledgeArticle` builder, ranked title tier first and paged by 20.**

## Performance

- **Duration:** not timed
- **Tasks:** 3 of 3
- **Files:** 10 created, 4 modified
- **Verification state:** written and statically checked only. No test, migration or static analysis was run, because the project rules forbid both in a worktree (shared development database). Everything below marked "post-merge" is still to run on the HEAD branch.

## Accomplishments

- Migration `2026_11_29_000100_add_knowledge_search_document.php`: guarded creation of `public.kokpit_cs` (a `pg_ts_config` existence check, so an operator may pre-create it), four nullable section columns with the kind CHECK and the 50 000 character CHECK, the generated `search_vector` (title A, body `body_md` B, four sections C, no `affected_system`), the GIN index `knowledge_articles_search_vector_index`, and a `down()` that drops the column before the configuration. The docblock records the frozen-column rule, the rights profile and the operator pre-creation path.
- `SearchQuery`: NFC normalisation, whitespace collapse, control character removal, caps of 200 code points, 10 words and 64 per word; tokens are runs of letters, digits and marks, so no quote, backslash, operator or parenthesis can reach `to_tsquery`; incident number from `INC-0042` forms, and from a bare number only when the kind filter is exactly the incident kind; `isShort`, `isUnusable`, `usesTrigram`.
- `KnowledgeSearch`: starts from `KnowledgeArticle::query()` (so `DeniesPartners` and the SoftDeletes scope hold), ANDs one `search_vector @@ to_tsquery('public.kokpit_cs', ?)` group per word, excludes sub-pages of an archived hub through `whereHas('parent')` on the scoped relation, orders by title tier, `ts_rank_cd`, `edited_at`, `id`, selects display columns only and pages by 20.
- `KnowledgeSearchPage` and its view: `AccessRule(AdminOnly)`, slug `knowledge-search`, sort 40, untyped `#[Url]` `q`, form draft in `$data`, submit-only search that resets the page, `resultUrl()` to the view screen of each of the four resources, `role="search"` form, `aria-live="polite"` count line with Czech plural forms, `x-filament::pagination` when more than one page. Only `{{ }}` output.
- The whole `knowledge.search.*` Czech copy of 22-UI-SPEC is in `lang/cs/knowledge.php`, so later plans of the phase do not edit it.
- Partner matrix row for the page; navigation tests and `KnowledgeArticleResourceTest` expect `Obecné znalosti, Incidenty, Retrospektivy, Hledání`, and the Partner cases assert `Hledání` is absent.

## Task Commits

1. **Task 1: tracer** - `cb82722a` feat(knowledge): add admin-only knowledge search page with full-text document
2. **Task 2: ranking and parser** - `41196ec1` feat(knowledge): rank titles above bodies and harden the search parser
3. **Task 3: menu, targets, pagination tests** - `1f5ff23e` test(knowledge): cover search menu entry, result targets and pagination

## Deviations from Plan

### Auto-fixed Issues

None of Rules 1 to 3 was triggered by a failing run, because nothing could be run in the worktree.

### Adjustments

**1. [Rule 3 - Environment] Tests, migration and static analysis not run**
- **Reason:** CLAUDE.md "Worktrees, Tests and Migrations": no migrations from a worktree, final test run only after the merge into the HEAD branch. The worktree also has no `vendor` directory.
- **What was done instead:** `php -l` on every PHP file, the plan greps, `scripts/check-sensitive.sh`, and Pint (`--test`, run with the main checkout's binary against the worktree files; one `single_quote` fix applied to a test file). PHPStan was not run.
- **Consequence:** the pest commands of the three tasks and `ddev exec php artisan migrate` are open for the merge step.

**2. [Rule 3 - Tooling] Plan commit ledger not written**
- **Reason:** the per-plan ledger file lives in the shared git directory, which the worktree sandbox refuses to write. `plan_head_before` is the known spawn base (`6422273e...`), and `commits: 3` was measured with `git rev-list --count` against it.

**3. [Scope - Task layout] Small additions beyond the listed files' minimum**
- The view renders a minimal Filament empty state ("Nic jsme nenašli" with its body) when a query has no hit, so a submit never lands on a blank card. 22-04 owns the full no-result, filter and error states and may replace it.
- The Task 1 tests use their own two-article fixture; `KnowledgeSearchCorpus` arrives in Task 2 as planned and is used by the Task 3 tests.
- `KnowledgeSearchCorpus::czech()` returns the keys `horse`, `config`, `other`.

### TDD note (tasks 2 and 3 carry `tdd="true"`)

The failing-test-first step (RED) could not be executed or committed separately: the tests need the migrated development database, which a worktree must not touch. Tests and implementation were written in the same task, and each task is a single commit. A `## TDD Gate Compliance` reviewer should read this as: no `test(22-01)` RED commit precedes the `feat` commits, and no RED evidence exists. The first real run of the new tests happens post-merge and is the true verdict.

## Issues Encountered

None that blocked the work. Points to watch in the post-merge run:

- The restore case of an archived hub was left out on purpose (risk of a model-level guard I could not run); it is not in the plan's behavior list.
- `ts_rank_cd` equality is assumed for the equal-match ordering tests (`many()` titles differ only by a digit and bodies hold no query word). If a rank tie does not hold, adjust the fixtures, not the order rule.
- The 45-article page test relies on `Paginator` resolving `?page=` through Livewire's paginator resolver; the submit-resets-page test reads `paginators.page`.

## Known Stubs

- `app/Domain/Knowledge/Queries/KnowledgeSearch.php`: a word with no token (for example `---`) adds a literal `false` full-text leg, so it matches nothing in 22-01. This is the documented seam where 22-02 adds the substring (trigram) leg inside the same per-word group; the section columns `search_causes`, `search_timeline`, `search_actions`, `search_follow_ups` are likewise NULL until the 22-02 triggers fill them. Neither blocks the goal of this plan.

## Threat Flags

None beyond the plan's register. T-22-01 to T-22-04 are covered as planned: Admin-only access rule plus matrix row and page tests, tsquery built from letter, digit and mark runs and bound, size caps and display columns only, scoped builder plus a token scan against scope escapes.

## Self-Check

- Files exist: all 10 created files and the 4 modified files are in the worktree and committed (`git status` clean after the final commit before this summary).
- Commits exist: `cb82722a`, `41196ec1`, `1f5ff23e` are ancestors of HEAD.
- Not verified (post-merge): `ddev exec php artisan migrate`, the Pest runs listed in the plan, PHPStan.

## Self-Check: PASSED (static checks only; runtime checks pending the merge)
