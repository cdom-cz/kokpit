---
phase: 22-knowledge-search
plan: 02
subsystem: knowledge-search
tags: [postgres, triggers, pg_trgm, full-text-search, filament, pest]

requires:
  - phase: 22-knowledge-search
    provides: "plan 22-01: kokpit_cs configuration, generated search_vector, four nullable section columns, SearchQuery, KnowledgeSearch, KnowledgeSearchPage, knowledge.search.* copy"
  - phase: 21-incidents-and-retrospectives
    provides: "incident causes, timeline entries, actions and follow-ups tables and the row Actions that lock the hub"
provides:
  - "kokpit_refresh_incident_search_text(uuid) and kokpit_sync_incident_search_text() database functions"
  - "four AFTER row triggers that keep the section columns of an incident hub current for every writer"
  - "backfill of incidents that already had rows"
  - "six GIN trigram indexes knowledge_articles_{column}_search_index over kokpit_search_text(column)"
  - "KnowledgeSearch trigram (substring) leg per word, title tier on the trigram leg, incident-number tier"
  - "short-query and no-usable-words notices on the search page"
  - "KnowledgeSearchSchemaTest, KnowledgeSearchCorpus::hubWithRows() and technical()"
affects: [22-03, 22-04, 22-05, 22-06]

actuals:
  tokens: 31000
  tasks: 3
  commits: 3
plan_head_before: 25f6b08d7b6d8f94b5c1bd17cf7437f41a229399
plan_head_after: 5c319d31594759463e22ce017975c914455be8ff

tech-stack:
  added: []
  patterns:
    - "database triggers write a derived search document on the parent row, touching only the search columns (no updated_at, edited_at, version_no, no Eloquent event)"
    - "per-word group = prefix full-text leg OR substring leg over every TEXT_COLUMNS entry through AccentInsensitiveSearch"
    - "incident number is an alternative match plus the first ORDER BY term"

key-files:
  created:
    - database/migrations/2026_11_29_000200_add_knowledge_search_row_text.php
    - tests/Feature/Schema/KnowledgeSearchSchemaTest.php
  modified:
    - app/Domain/Knowledge/Models/KnowledgeArticle.php
    - app/Domain/Knowledge/Queries/KnowledgeSearch.php
    - app/Filament/Pages/KnowledgeSearchPage.php
    - resources/views/filament/pages/knowledge-search.blade.php
    - tests/Support/KnowledgeSearchCorpus.php
    - tests/Feature/Search/AccentInsensitiveSearchTest.php
    - tests/Feature/Knowledge/KnowledgeSearchQueryTest.php
    - tests/Feature/Knowledge/KnowledgeSearchPageTest.php

key-decisions:
  - "Trigger and index names, the 50 000 cap and the aggregation format follow R-22-02-1 exactly; all four triggers fire on INSERT OR DELETE OR UPDATE OF the text columns and incident_id only"
  - "The title tier on the trigram leg uses the same LIKE expression and bound pattern as the helper, so the title index matches"
  - "Wildcard proof uses 5%0 and a_b, not 100%: the prefix full-text leg of 100 legitimately matches 1000 (see deviations)"

patterns-established:
  - "Schema test helpers prefixed knowledgeSearchSchema; EXPLAIN taken from the query log of the real search call"

requirements-completed: [SRCH-02, SRCH-04]

coverage:
  - id: D1
    description: "A word that only a cause, timeline entry, action or follow-up (title or details) holds returns the incident hub, never the row"
    requirement: SRCH-04
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchQueryTest.php (the rows of an incident); tests/Feature/Knowledge/KnowledgeSearchPageTest.php (the rows of an incident)"
        status: unknown
    human_judgment: false
  - id: D2
    description: "Any writer, raw SQL included, keeps the hub document current without touching edited_at, version_no, updated_at or activity; a status change or task link does not touch the hub; backfill; 50 000 cap with a 31st row accepted"
    requirement: SRCH-04
    verification:
      - kind: integration
        ref: "tests/Feature/Schema/KnowledgeSearchSchemaTest.php (the row triggers, the cap of a section, the backfill and the rollback of the row text)"
        status: unknown
    human_judgment: false
  - id: D3
    description: "Fragments of paths, config files and flags are found (/Users/example/, nginx, --max-count); under 3 characters only prefix full-text runs; % and _ are literal; title above body on the trigram leg"
    requirement: SRCH-04
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchQueryTest.php (fragments of paths, config files and commands)"
        status: unknown
    human_judgment: false
  - id: D4
    description: "INC-0042, INC0042 and inc42 put the incident first; the bare number only under the incident kind filter; notices for short and punctuation-only queries"
    requirement: SRCH-02
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchQueryTest.php (the incident number); tests/Feature/Knowledge/KnowledgeSearchPageTest.php (the notices, an incident number)"
        status: unknown
    human_judgment: false
  - id: D5
    description: "GIN indexes on search_vector and the trigram columns are used by the query the application builds; eighteen shared trigram indexes; both search migrations roll back and forward"
    requirement: SRCH-04
    verification:
      - kind: integration
        ref: "tests/Feature/Schema/KnowledgeSearchSchemaTest.php (the indexes are used by the query the application builds); tests/Feature/Search/AccentInsensitiveSearchTest.php"
        status: unknown
    human_judgment: false

duration: not timed
completed: 2026-11-29
status: complete
---

# Phase 22 Plan 02: Row Text, Trigram Leg and Incident Number Summary

**The rows of an incident reach the hub's search document through four database triggers (capped at 50 000 characters per section), words of 3 or more characters also match as a trigram substring over six indexed columns, and an INC number lists its incident above every text hit.**

## Performance

- **Duration:** not timed
- **Tasks:** 3 of 3
- **Files:** 2 created, 8 modified
- **Verification state:** written and statically checked only. No migration, test or PHPStan run was possible in the worktree (project rule: migrations and the test verdict happen only after the merge into the HEAD branch, in DDEV). Everything marked "post-merge" is still to run.

## Accomplishments

- Migration `2026_11_29_000200_add_knowledge_search_row_text.php` (anonymous class, constants `SEARCH_COLUMNS` and `TRIGGERS`): `kokpit_refresh_incident_search_text(hub uuid)` rewrites the four section columns with `left(string_agg(...), 50000)` in row order (created time and id; timeline by `occurred_at`, id; a follow-up contributes title plus details); `kokpit_sync_incident_search_text()` refreshes OLD on DELETE and UPDATE and NEW on INSERT and on a changed `incident_id`; four AFTER row triggers fire on INSERT, DELETE and UPDATE OF the text columns and `incident_id` only (timeline also `occurred_at`), so a follow-up status change or task link never writes the hub; a backfill DO block; six `knowledge_articles_{column}_search_index` GIN trigram indexes. `down()` drops the indexes, triggers and both functions, then nulls the section columns of incident rows. The docblock records the trigger limits (table owner, `session_replication_role = replica`) and the rollback order against 2026_10_30.
- `KnowledgeArticle`: `MAX_SEARCH_SECTION_LENGTH = 50000`, `$hidden` for the five search columns, five `@property` lines and a docblock sentence that only the database writes them.
- `KnowledgeSearch`: `TEXT_COLUMNS`; each per-word group is the prefix full-text leg OR (word of 3 or more characters) one `AccentInsensitiveSearch::where(..., 'or')` per text column; the title tier per word is the weight-A full-text test OR the title LIKE expression with the same bound pattern; the incident number is an alternative to all word groups and the first ORDER BY term.
- `KnowledgeSearchPage` and view: `notice` (`short` / `no_words` / null) and one info `x-filament::callout` under the search card, with the 22-01 copy.
- Tests: `KnowledgeSearchSchemaTest` (new; configuration, generated vector and weights, both CHECKs, trigger definitions, per-table insert/update/delete, follow-up details, ordering, incident move, no-touch cases, history and activity untouched, cap, backfill and rollback, six index definitions, rollback of both migrations with the zlutoucky search working again, EXPLAIN of the real search query); `KnowledgeSearchCorpus::hubWithRows()` and `technical()`; query and page cases; `AccentInsensitiveSearchTest` now lists eighteen indexes and rolls this migration back before the 2026_10_30 `down()`.

## Task Commits

1. **Task 1: tracer, row triggers and the hub document** - `1323447` feat(knowledge): index incident row text into the hub search document
2. **Task 2: trigram leg, number tier, shared Search convention test** - `1610557` feat(knowledge): add substring leg and incident number tier to search
3. **Task 3: notices on the page** - `5c319d3` feat(knowledge): explain short and unusable queries on the search page

## Deviations from Plan

### Adjustments

**1. [Rule 3 - Environment] Nothing could be run**
- **Reason:** CLAUDE.md "Worktrees, Tests and Migrations": no migrations, no DB in a worktree; the worktree has no `vendor`. A temporary symlink to the main checkout's vendor made PHPStan boot the main checkout (production config guard), so it gave no result and the link was removed.
- **Done instead:** `php -l` on every touched file, the plan greps, Pint `--test` with the main checkout's binary (passed), `scripts/check-sensitive.sh` (clean), lefthook (sensitive-content, gitleaks) on each commit.
- **Open for the merge step:** `ddev exec php artisan migrate`, then the Pest commands of the plan one process at a time, the Concurrency suite once for the wave, PHPStan.

**2. [Scope - Task layout] Commits grouped by file, not by plan task content**
- The migration was written whole (indexes of item (5) included, planned for Task 2) and the trigram and number tiers live in one file, so the commits are grouped by file: Task 1 = migration, model, corpus, schema test; Task 2 = `KnowledgeSearch`, `AccentInsensitiveSearchTest`, query test (which also holds the Task 1 hub cases and the Task 3 number cases); Task 3 = page, view, page test (which also holds the Task 1 hub page case). The ledger file of the plan commit count could not be written either (sandbox), so `commits: 3` is measured against the spawn base.

**3. [Rule 1 - Test correctness] 100% wildcard proof replaced**
- **Plan:** "100% finds an article holding 100% and not one holding only 1000".
- **Problem:** the prefix full-text leg (`100:*`) legitimately matches the lexeme `1000`, and the legs are united (D-06), so that assertion cannot hold.
- **Fix:** the literal-wildcard proof uses `5%0` (does not find `500`/`5000`) and `a_b` (does not find `axb`), where neither full-text prefix leg can match the decoy; `100%` still finds its article.

### TDD note (tasks 2 and 3 carry `tdd="true"`)

Tests and implementation were written in the same task and committed together: the tests need the migrated database, which a worktree must not touch, so no RED run or RED commit exists. The first real run is the post-merge one.

## Issues Encountered

Points to watch in the post-merge run:

- The schema test reads trigger definitions through `pg_get_triggerdef` and expects the text `AFTER INSERT OR DELETE OR UPDATE OF title, details, incident_id`; PostgreSQL's quoting of `"text"` is not asserted on purpose.
- The fragment cases rely on the parser keeping `/etc/nginx/nginx.conf` and `/Users/example/...` as one `file` lexeme (as the plan states) and on `a_b` and `5%0` splitting into separate lexemes. If a decoy turns out to match through full-text, adjust the decoy, not the legs.
- The EXPLAIN test takes the SELECT with `limit` from the query log of one real `search('nginx')` call and expects `Bitmap Index Scan` on the vector, body and follow-up indexes; the planner may use a BitmapOr over all seven.
- The rollback-of-both case drops and recreates `public.kokpit_cs` inside the test transaction; the czech corpus is created before and searched after.

## Known Stubs

None. The 22-01 seam (a word with no token gets a literal `false` leg) is replaced: such a word of 3 or more characters now matches through the substring leg; a word with no leg at all keeps the safe `false` default (the parser never produces one).

## Threat Flags

None beyond the plan's register. T-22-05 (triggers on every writer plus the two CHECKs), T-22-06 (`left(..., 50000)`; 30 rows of 2000 characters and a 31st insert tested), T-22-07 (escaped pattern, 3-character minimum, GIN indexes, EXPLAIN test) and T-22-08 (triggers fire on text columns only; Actions lock hub first) are covered as planned.

## Self-Check

- Files exist: the migration, `KnowledgeSearchSchemaTest.php` and all modified files are in the worktree and committed.
- Commits exist: `1323447`, `1610557`, `5c319d3` are ancestors of HEAD.
- Not verified (post-merge): migration, Pest runs, PHPStan, Concurrency suite.

## Self-Check: PASSED (static checks only; runtime checks pending the merge)
