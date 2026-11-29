---
phase: 22-knowledge-search
plan: 03
subsystem: knowledge-search
tags: [postgres, ts_headline, snippets, xss, filament, blade, pest]

requires:
  - phase: 22-knowledge-search
    provides: "plan 22-01 search page, SearchQuery, KnowledgeSearch, SearchHit and the knowledge.search.* copy; plan 22-02 row-section columns, trigram leg and the technical() and hubWithRows() corpora"
provides:
  - "SearchSnippet: the only place that writes the mark tag; fromHeadline, hasMark, plain, fromFragment, leading"
  - "SearchHeadlines: phase-two ts_headline for the ids of the visible page on a clone of the scoped builder, section choice, fragment fallback, cut flags"
  - "SearchHit with snippet, matchedSection, cutStart, cutEnd"
  - "page row view model (kind, location, hub number and status, sub-page breadcrumb, client and project, section label)"
  - "filament.knowledge.search-result row partial and the kokpit-search stylesheet (light and dark), registered as a Filament asset"
affects: [22-04, 22-05]

actuals:
  tokens: 21500
  tasks: 3
  commits: 3
commits: 3
plan_head_before: 0f080303f7e9bc41fe7c061e1cf5db3517443ab1
plan_head_after: f0666ae3c01cf053674ceeaa9d578f3dc60e093c

tech-stack:
  added: []
  patterns:
    - "escape every segment first, then wrap the marked ones; the mark tag literal exists in one file"
    - "database markers are control characters, not tags: strip them from the source in SQL, translate angle brackets to two more control characters before ts_headline"
    - "phase two reads only the ids of the visible page, through a clone of the same scoped builder"
    - "snippet window of a fragment is cut from the ORIGINAL text through a folded-offset to original-offset map"

key-files:
  created:
    - app/Domain/Knowledge/Support/SearchSnippet.php
    - app/Domain/Knowledge/Queries/SearchHeadlines.php
    - resources/views/filament/knowledge/search-result.blade.php
    - resources/css/kokpit-search.css
    - tests/Unit/Knowledge/SearchSnippetTest.php
    - tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php
  modified:
    - app/Domain/Knowledge/Queries/KnowledgeSearch.php
    - app/Domain/Knowledge/Queries/SearchHit.php
    - app/Filament/Pages/KnowledgeSearchPage.php
    - app/Providers/KnowledgeServiceProvider.php
    - resources/views/filament/pages/knowledge-search.blade.php
    - tests/Feature/Knowledge/KnowledgeSearchPageTest.php

key-decisions:
  - "Section choice order is the body, then causes, timeline, actions, follow-ups; the first field with a highlight wins, then the first field the substring leg matched, then the opening words of the body"
  - "The substring-leg test per field ORs every trigram word of the query, not only the first one, so a field that matches any of them is found"
  - "Combining marks fold to nothing in the offset map and are pulled back into the highlight, so a decomposed letter is matched by its ASCII spelling and highlighted whole"
  - "The row link is labelled by its title through aria-labelledby, the title attribute sits on the title element (not on the anchor)"

requirements-completed: [SRCH-03]

coverage:
  - id: D1
    description: "Each result shows one snippet of about 200 characters from ts_headline for the 20 rows of the visible page, with the matched word highlighted"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php (a body match, the headline phase)"
        status: unknown
    human_judgment: false
  - id: D2
    description: "Any markup of an article body is visible text in the snippet; the mark is the only element; forged marker characters highlight nothing; the mark tag is written only in SearchSnippet and no search view uses a raw echo"
    requirement: SRCH-03
    verification:
      - kind: unit
        ref: "tests/Unit/Knowledge/SearchSnippetTest.php (fromHeadline, leading, fromFragment)"
        status: pass
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php (every KnowledgeHostileCorpus case, stored marker characters, the source scans)"
        status: unknown
    human_judgment: false
  - id: D3
    description: "A hub found through a row names its section (Shoda v:); a path fragment found by the substring leg is highlighted in a window of the original text; a title-only hit shows the opening words"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchPageTest.php (the section a hub matched in); tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php (a fragment found only by the substring leg)"
        status: unknown
    human_judgment: false
  - id: D4
    description: "Row content: kind badge, folder path or Bez složky, hub number and status, sub-page breadcrumb, client and project (archived included, sub-page those of its hub), clamped title with the full title attribute, no tags or date; ellipses exactly when cut"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchPageTest.php (the content of a result row, the ellipses of a snippet, the stylesheet of the rows)"
        status: unknown
    human_judgment: false
  - id: D5
    description: "In a real browser, in light and dark mode, a hostile body renders as literal text with only the mark live and a readable mark contrast"
    requirement: SRCH-03
    verification:
      - kind: manual_procedural
        ref: "open /admin/knowledge-search?q=nginx in light and dark mode on the fictional corpus (22-03-PLAN Task 2 human-check)"
        status: unknown
    human_judgment: true

duration: not timed
completed: 2026-11-29
status: complete
---

# Phase 22 Plan 03: Snippets and Result Rows Summary

**Every search result is now a full row: kind, location, client and project, a clamped title and one safe snippet where the match is highlighted. The mark tag is written in `SearchSnippet` only, after every segment is escaped, so markup in a body is always visible text.**

## Performance

- **Duration:** not timed
- **Tasks:** 3 of 3
- **Files:** 6 created, 6 modified
- **Verification state:** the pure unit file ran for real, everything database-backed is still open. The project rules forbid migrations and test runs against the shared database inside a worktree, so the feature tests, the Arch scan and PHPStan were written and checked statically only. The post-merge DDEV run is the verdict.

## Accomplishments

- `SearchSnippet` (pure, no framework state): `fromHeadline()` splits on the START and STOP control characters, keeps one run per marked stretch (a stray STOP, a second START or an unclosed START never gives an open or nested tag), restores LT and GT to angle brackets inside each segment, removes the other C0 controls and DEL, escapes with `e()` and only then wraps the marked runs. `hasMark()`, `plain()`, `leading()` (first 200 code points cut at a space) and `fromFragment()` (folds the original text code point by code point with `Any-Latin; Latin-ASCII; Lower()`, keeps a folded-to-original offset map, finds the first occurrence of any word, cuts a window of about 200 code points of the original text snapped to spaces, highlights every occurrence inside it, drops combining marks from the folding and brings them back into the highlight, strips stored marker characters first). It is the only file that contains the mark tag literal.
- `SearchHeadlines::for()`: one query on a clone of the scoped builder, `whereKey(ids)`, per field (body, causes, timeline, actions, follow-ups) the `ts_headline` of the source `translate(translate(coalesce(field,''), chr(2..5), ''), '<>', chr(4)||chr(5))` with `StartSel`/`StopSel` as control characters, `left`/`right` 512 characters for the cut test, and the boolean of the substring test. The first field with a highlight wins and names its section; else the first substring-matched field is read in a second scoped query and windowed in PHP; else the body headline without a highlight, or `leading()` of the body when there is no tsquery. An id the scoped builder does not return gets no entry (D-17).
- `KnowledgeSearch::search()` calls `SearchHeadlines::for($this->scoped, ...)` for the ids of the page only and builds `SearchHit` with the snippet, `matchedSection`, `cutStart` and `cutEnd`; the parent relation now also selects `client_id` and `project_id` for the breadcrumb row.
- `KnowledgeSearchPage::getViewData()` returns `rows`: kind label and colour, location (`folder`, `incident`, `page`), folder path from one `FolderTree::load()`, hub number and status, sub-page breadcrumb, client and project names of the hub for a sub-page, from one `Client` and one `Project` query with `withTrashed()` per render.
- Row partial `filament.knowledge.search-result`: meta line with the kind badge, folder names with 12px chevrons or "Bez složky", number and status badges, the sub-page breadcrumb, client and project with 16px icons and sr-only words, the title, the optional "Shoda v:" badge and the snippet element with the optional "…" at either end. The page view only includes it per row.
- `resources/css/kokpit-search.css`: every selector under `.kokpit-search-*` or `.dark .kokpit-search-*`; row divider, padding 16px (24px from md), hover and focus-visible ring, title clamped to 2 lines, snippet 14px clamped to 3 lines with `overflow-wrap: anywhere`, the mark colours of the UI spec in both modes; registered as a Filament asset in `KnowledgeServiceProvider`.

## Task Commits

1. **Task 1: tracer** - `b17f0c1c` feat(knowledge): show escaped highlighted snippets on search results
2. **Task 2: full result row** - `c2fcfc72` feat(knowledge): show kind, location, client and section on search result rows
3. **Task 3: fragment tests** - `f0666ae3` test(knowledge): cover fragment snippets, folding offsets and title-only hits

## Deviations from Plan

### Adjustments

**1. [Rule 3 - Environment] Feature tests, migration and static analysis not run**
- **Reason:** CLAUDE.md "Worktrees, Tests and Migrations": no migrations and no test verdict in a worktree, which has no `vendor` and no database.
- **Done instead:** `php -l` on every PHP file, the plan greps, `scripts/check-sensitive.sh`, Pint `--test` (main checkout binary), lefthook (sensitive-content, gitleaks) on each commit. The pure unit file `tests/Unit/Knowledge/SearchSnippetTest.php` (41 cases) and the existing `SearchQueryTest.php` were actually run with Pest from the main checkout's vendor against the worktree sources through a scratch autoloader outside the repository, and passed. Both Blade views were compiled with Blade (component tags stripped) and linted.
- **Open for the merge step:** `ddev exec php artisan filament:assets`, then the Pest commands of the plan one process at a time, PHPStan.

**2. [Scope - Task layout] Task 1 carries the production code of Tasks 2 and 3**
- `SearchSnippet` was written whole (including `fromFragment()` and `leading()`) and `SearchHeadlines` already reads all five fields, the cut flags and the fragment branch, because splitting one class across commits would have meant rewriting it. Task 2 therefore holds the page view model, the full row, the stylesheet and the provider, and Task 3 holds only the tests of the fragment and title-only branches. No behaviour of the plan is missing.

**3. [Scope - Task layout] The first row view model lived in the page view**
- Task 1's file list does not include `KnowledgeSearchPage.php`, so its commit builds the minimal row array (hit, url, kind label and colour) in the page view; Task 2 replaced it with the `rows` view model of the page, as the plan describes.

**4. [Plan wording] Title attribute and accessible name**
- The plan puts the title attribute on the anchor; the behaviour list says "the title element carries the full title in its title attribute". The attribute is on the title element, and the anchor is labelled by that element through `aria-labelledby`, so the accessible name of the link is the title (UI-SPEC).

**5. [Plan wording] Substring test over every trigram word**
- The plan says "for the first trigram word"; the per-field boolean ORs every trigram word of the query, because the AND of the words can be satisfied by different words in different fields and any of them may be the one worth highlighting.

### TDD note (tasks 2 and 3 carry `tdd="true"`)

Tests and implementation were written together and committed together (Tasks 1 and 2), so no separate RED commit exists; the database-backed tests could not be run before implementation in a worktree. The unit tests of `SearchSnippet` were run green before the commits.

## Issues Encountered

Points to watch in the post-merge run, all about PostgreSQL text-search behaviour that could not be executed here:

- The tests assume `ts_headline` with `MaxFragments=0` starts at the first match (or earlier) and, for a short body, runs to its end. Fixtures put the matched word at the very start of a short body for the "no ellipsis" case, and assert only the start and end of a long body for the "both ellipses" case. If the headline includes more leading context than expected, adjust the fixtures, not the cut rule.
- The cut test compares the plain headline with the first and last 512 characters of the source after trimming non-word characters at the compared end. A periodic body (the same sentence repeated) would hide a cut; the long-body fixture uses numbered words.
- The path cases assume the default parser keeps `/etc/nginx/nginx.conf` as one file token, so the full-text leg gives no highlight and the fragment window is used. If a parser version splits it, the headline highlight is used instead and the tests still pass (they assert a mark of the word and the visible path, not which branch produced it).
- The hostile-case test searches a fictional word placed before the payload; it asserts that every element in a snippet is a mark, that the payload's angle brackets are visible text, and that no script or attribute of the page carries the payload marker.

## Known Stubs

None.

## Threat Flags

None beyond the plan's register. T-22-10 (escape then mark, sentinels instead of tags, DOM test over the hostile corpus, token scans), T-22-11 (marker characters stripped in SQL, ignored and removed again in PHP, unit and feature tests) and T-22-12 (phase two on the same scoped builder with `whereKey`, client and project names from the Admin-only models in the page) are covered as planned.

## Self-Check

- Files exist: all 6 created and 6 modified files are in the worktree and committed.
- Commits exist: `b17f0c1c`, `c2fcfc72`, `f0666ae3` are ancestors of HEAD.
- Acceptance greps hold: `'<mark>'` literal, `ts_headline`, `translate(translate(`, `kokpit-search-snippet`, `KnowledgeHostileCorpus::cases()`, `search_follow_ups`, `knowledge.search.section_match`, `OutlinedChevronRight`, `.kokpit-search-snippet mark`, `overflow-wrap: anywhere`, `kokpit-search` in the provider, `function fromFragment`, `function leading`, `Transliterator::create`, `nginx.conf` in the unit test.
- Not verified (post-merge): `filament:assets`, the Pest runs of the plan, PHPStan, the human check of the row look in light and dark mode.

## Self-Check: PASSED (static checks and the pure unit file only; database-backed checks pending the merge)
