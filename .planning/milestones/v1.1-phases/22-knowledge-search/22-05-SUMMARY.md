---
phase: 22-knowledge-search
plan: 05
subsystem: knowledge-search
tags: [isolation, canary, partner-channel, pest]

requires:
  - phase: 22-knowledge-search
    provides: "plans 22-01 to 22-04: KnowledgeSearch (search, recent), SearchHeadlines, SearchFilters, KnowledgeSearchPage, the Partner matrix row"
provides:
  - "KnowledgeSearchVisibilityTest: canary proof that search, recent lists, the headline read and the page give no result, count, title or snippet to any account that may not open the article"
  - "ChannelProbe::knowledgeSearchSegments(): the search page requested as Partner A with every canary needle in the query string, plus its Livewire component, consumed by the Audit suite"
affects: []

actuals:
  tokens: 9500
  tasks: 2
  commits: 2
commits: 2
plan_head_before: 2dfd27ea78ff95f18444988c227cd4bc3e19f12d
plan_head_after: 22f1c98350e44968bd48851f78985b3013123de4

tech-stack:
  added: []
  patterns:
    - "canary seed per kind in one helper that returns canaries and ids by label; the Admin control comes before each non-Admin loop"
    - "an answer for an existing canary is compared in status and body with the answer for a never stored one"

key-files:
  created:
    - tests/Isolation/KnowledgeSearchVisibilityTest.php
  modified:
    - tests/Support/ChannelProbe.php

key-decisions:
  - "The headline replay is run with the live ids of the Admin's prefix search plus the ids of the archived rows, so a forged id list is covered as well"
  - "Test messages use toBe(..., message) and array_key_exists, because Pest's toHaveKey and toContain take a value or further needles in the position of a message"

requirements-completed: [SRCH-03]

coverage:
  - id: D1
    description: "The Admin finds every live canary (general A and B, hub, sub-page, retrospective) with a total of 1, the hub through the text of its follow-up row (section follow_ups), and finds no archived article and no sub-page of an archived hub"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Isolation/KnowledgeSearchVisibilityTest.php (first three cases)"
        status: unknown
    human_judgment: false
  - id: D2
    description: "A guest, a Partner of either client, a Partner without a client and a user without a role get no row and a total of 0 for every canary and CANARY, nothing from recent() and nothing from SearchHeadlines replayed with the Admin's ids"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Isolation/KnowledgeSearchVisibilityTest.php (the guest/non-Admin query case and the headline replay case)"
        status: unknown
    human_judgment: false
  - id: D3
    description: "Each non-Admin account gets 403 on the page URL and on its Livewire component with no canary text, a guest is redirected to the login, and an existing canary is answered identically to a never stored one"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Isolation/KnowledgeSearchVisibilityTest.php (the 403 case and the existence case)"
        status: unknown
    human_judgment: false
  - id: D4
    description: "The Partner channel probe requests the search page with every needle and the common prefix as Partner A, expects 403 for each, and expects the mounted component to be refused"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Audit/ChannelMatrixTest.php through ChannelProbe::uiSegments()"
        status: unknown
    human_judgment: false

duration: not timed
completed: 2026-11-29
status: complete
---

# Phase 22 Plan 05: Canary Visibility Proof of the Search Summary

**Canary knowledge of every kind is proven invisible to every non-Admin account through the query class, the recent lists, the headline read and the page, and the Audit suite now requests the search page as Partner A with every canary needle in its query string.**

## Performance

- **Duration:** not timed
- **Tasks:** 2 of 2
- **Files:** 1 created, 1 modified
- **Verification state:** nothing database-backed ran. Project rules forbid migrations and test runs in a worktree (no `vendor`, shared development database). Checked statically: `php -l`, the plan greps, Pint `--test` with the main checkout's binary, `scripts/check-sensitive.sh`, and lefthook (sensitive-content, gitleaks) on both commits. The post-merge DDEV run is the verdict.

## Accomplishments

- `KnowledgeSearchVisibilityTest` (seven cases, helpers prefixed `knowledgeSearchVisibility`): `knowledgeSearchVisibilitySeed()` writes a general article of each of two clients, an incident hub of client A with a follow-up row carrying its own canary (the database trigger copies it into the hub's search document), the hub's overview sub-page, a retrospective of a factory project of client A, an archived general article and an archived hub with a live sub-page, each with a runtime `Canary::canary()` in title and body.
- The Admin cases assert a total of 1 for every live canary (with the exact id), the hub found through the follow-up text with `matchedSection` `follow_ups`, a total of 0 for the archived article, the archived hub and its sub-page, a total of 5 for the prefix `CANARY`, and recent lists of 4 (no sub-page) and 1 (kind `incident_page`).
- The non-Admin cases (guest first, then the Admin control, then Partner A, Partner B, Partner without a client, user without a role) assert a total of 0 and no item for every canary and `CANARY`, and 0 from `recent()` with no filter and with the sub-page kind. The headline replay passes the ids of the Admin's search plus the archived ids to `SearchHeadlines::for(KnowledgeArticle::query(), ...)` and expects `[]` for every account (the Admin gets an entry for every live id and none for an archived one).
- The page cases: a guest is redirected to the login with no `CANARY` in the body; the Admin opens the page and the component and sees the title; each non-Admin account gets 403 on the URL and on `Livewire::withQueryParams(...)->test(...)` with no `CANARY` in the body; an existing canary and a never stored canary give the same status and the same body.
- `ChannelProbe::knowledgeSearchSegments()`, called at the end of `uiSegments()` after `walkLists()`: a GET of `KnowledgeSearchPage::getUrl(['q' => $term])` for every term of `searchTerms()` (every needle of both clients and the prefix) must answer 403, then `Livewire::test(KnowledgeSearchPage::class)->assertForbidden()` in a try; offenders are collected and asserted like `exportSegments()`; every answer becomes a segment with owners null.

## Task Commits

1. **Task 1: tracer, canary isolation test** - `f61e1675` test(knowledge): prove search shows nothing a viewer cannot open
2. **Task 2: Partner channel probe segment** - `22f1c983` test(audit): probe the knowledge search page with every canary needle

## Deviations from Plan

### Adjustments

**1. [Rule 3 - Environment] Nothing database-backed run**
- Worktree rule from CLAUDE.md. The phase gate (Pest `Unit,Arch,Feature,Isolation,Concurrency`, then `--testsuite=Audit`, then PHPStan) is open for the merge step, one process at a time, never `--parallel`.

**2. [Rule 3 - Environment] The two mutation checks not run**
- Task 1 step 2 (replace `KnowledgeArticle::query()` in `KnowledgeSearch::forViewer()` with an unscoped builder, expect the non-Admin cases red) and Task 2 step 2 (expect 200 instead of 403 in the segment, expect `ChannelMatrixTest` to fail naming the search page) need a database and are open for the post-merge run on the HEAD branch. Neither mutation was committed.

**3. [Plan wording] Added a guest and a few Admin cases**
- The guest is asserted at the query-class level (before any sign-in) and the Admin recent lists and the follow-up section are asserted, so each non-Admin "empty" answer has a non-empty Admin control.

**4. [Test craft] Labels without short words**
- Canary labels are single long words (for example `searchhub`) so the words ANDed by the parser are never one- or two-letter prefixes that could match unrelated text.

## Issues Encountered

Points to watch in the post-merge run:

- The follow-up case expects `matchedSection` `follow_ups`. It relies on the hub body (which holds only the hub canary) giving no `ts_headline` highlight for the follow-up query, because its words do not satisfy the AND query, so the follow-up section wins. If PostgreSQL marks a partial match in the body, adjust the assertion to the hub id only.
- The existence comparison compares full 403 bodies. If the error page ever echoes the request URL, both assertions fail on purpose (the canary may not appear in a response); the test would then need a placeholder replacement of the query value.
- `Livewire::withQueryParams()` is used to carry the canary into the component; if the page's `#[Url]` property is not filled from it in a test, the `assertForbidden()` still holds because the access rule runs at boot.
- `ChannelProbe::knowledgeSearchSegments()` issues one GET per search term (every needle of every registered entity), which makes the shared UI memo run a few hundred more requests once per test.

## Known Stubs

None.

## Threat Flags

None beyond the plan's register. T-22-17 (canary isolation test per account and kind, including row text, archived knowledge and the replayed ids) and T-22-18 (channel probe segment, consumed by ChannelMatrixTest) are covered as planned; the mutation checks that prove the tests are not vacuous are pending the merge.

## Self-Check

- Files exist: `tests/Isolation/KnowledgeSearchVisibilityTest.php` (created) and `tests/Support/ChannelProbe.php` (modified) are in the worktree and committed.
- Commits exist: `f61e1675` and `22f1c983` are ancestors of HEAD; `git rev-list --count 2dfd27ea..HEAD` was 2 before this summary.
- Acceptance greps hold: `function knowledgeSearchVisibilitySeed`, `Canary::partnerFor(null)`, `IncidentFollowUp`, `KnowledgeFixtures::archived`, `SearchHeadlines::for`, `Canary::userWithoutRole`, `use App\Filament\Pages\KnowledgeSearchPage;`, `KnowledgeSearchPage::getUrl(['q' =>`, `knowledgeSearchSegments()`.
- Not verified (post-merge): the Pest runs of both tasks, the Audit suite, PHPStan, the two mutation checks.

## Self-Check: PASSED (static checks only; database-backed checks pending the merge)
