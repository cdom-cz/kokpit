---
phase: 23-client-sharing-and-ai-export
plan: 09
subsystem: knowledge-partner-audit
tags: [pest, partner-audit, canary, livewire, isolation]

requires:
  - phase: 23-01
    provides: the Partner share scope, KnowledgeArticlePolicy and the uniform 404 of the image route
  - phase: 23-02
    provides: the shared general canary, the matrix declarations and the Czech copy of the phase
  - phase: 23-05
    provides: PartnerKnowledgeResource, ListPartnerKnowledge, ViewPartnerKnowledge
  - phase: 23-07
    provides: ArticleMarkdownExport and the copyMarkdownForAi action
  - phase: 23-08
    provides: the 404 of the four Admin view screens of the export path
provides:
  - "CanaryRegistry::articleStateTitle() and stateImageName(), and per client eight knowledge canaries (shared, unshared, sensitive, archived, hidden project, incident hub, sub-page, retrospective) with one image each"
  - "tests/Audit/KnowledgeCanaryAuditTest.php: the Partner audit walk over every knowledge surface (16 cases)"
  - "pinned Partner-readable column lists of knowledge_articles and knowledge_article_images"
  - "dataset phase 23 copy: the 52 strings of the groups sharing, export and partner pinned key by key"
  - "ROADMAP success criterion 5 in the D-17 wording; the two CONTRIBUTING sentences corrected"
affects: []

tech-stack:
  added: []
  patterns:
    - "a needle set per side built from titles and file names, split into `hidden` (every needle but the shared canary's) and `all`, so one helper asserts both the allowed and the forbidden strings"
    - "an Admin control before every Partner refusal block, so no refusal is vacuous"
    - "a snapshot rendered by the Admin and replayed by the Partner through mountAction, expecting 404 before any action resolves"

key-files:
  created:
    - tests/Audit/KnowledgeCanaryAuditTest.php
  modified:
    - tests/Support/CanaryRegistry.php
    - tests/Isolation/PartnerSafeColumnsTest.php
    - tests/Feature/Knowledge/KnowledgeLangTest.php
    - .planning/ROADMAP.md
    - CONTRIBUTING.md

key-decisions:
  - "No new decision: R-23-09-1 to R-23-09-6 and PD-23-1, PD-23-4, PD-23-6, PD-23-7, PD-23-9, PD-23-12, PD-23-17 were applied as written, with the deviations below"

requirements-completed: [SHARE-04, SEC-04]

duration: 75min
completed: 2026-11-29
status: complete
commits: 3
plan_head_before: 7f3c4a2692e79af3ef03245f8e8b6e8820028f69
plan_head_after: 487c393cf6ae5eae1c0c33d2a75de6f31c99fc41
actuals:
  tokens: 26000
  tasks: 3
  commits: 3
---

# Phase 23 Plan 09: Knowledge canary audit, column pins and copy pins Summary

**Every knowledge visibility state now exists as a canary of both clients with an image of its own, and one Audit test walks every Partner surface to show that Partner A reaches only the shared general canary of the own client and its image; the readable columns of both knowledge tables and the Czech copy of the phase are pinned, and the roadmap and the contributor guide read as built.**

## Accomplishments

- **Canary registry (R-23-09-1).** `articleStateTitle()` (the canary, a space, the state; `hidden_project` written as hidden project) and `stateImageName()` (canary, hyphen, label, `.png`). The `KnowledgeArticle` fixture writes, after its existing rows, a project of the client that is not client-visible and four general articles: unshared, sensitive, archived (shared flag on, then soft-deleted) and hidden_project (shared flag on, linked to that project). The `KnowledgeArticleImage` fixture binds one image to each of those four and to the incident hub, the sub-page and the retrospective (the archived article is found with `withTrashed()`). Every exact-title and `canary.png` lookup keeps finding the same row; the fixture comment says why each row is hidden. `CanaryRegistryTest` is not edited: a Partner still sees exactly one article and one image per client.
- **The audit walk (R-23-09-2), 16 cases.** Admin control (all eight articles and eight images of both clients readable); Partner model queries with, without and only trashed rows plus the version, folder, redaction and version-image queries; the Znalosti list page; the detail URL of every state of both clients (200 for the shared one, uniform 404 for the rest, no needle, no Verze/Složka/Citlivý//versions on the shared detail); the image route (200 for the shared image, 404 for the other fifteen with a stored object under each, so only the scope can refuse); the Livewire list with every needle of both sides typed into the title filter; a Livewire mount of the Partner detail for every other state (404); the four Admin view screens for all 16 ids (404, and the Admin opens each); every other Admin knowledge screen (lists, create, and edit, versions, compare, version for every canary of the kind the resource serves) as 403; the knowledge search page and its component for every title needle (403, the Admin finds the canary); the panel's global search for every needle; a snapshot rendered by the Admin and replayed by Partner A to mount `stopSharing`, `shareWithClient` or `copyMarkdownForAi` on the article, hub, sub-page and retrospective screens (404, no text); forged `ShareArticle`, `StopSharingArticle` and `ArticleMarkdownExport` calls for all 16 canaries, an unknown UUID and `not-a-uuid` (AuthorizationException and ModelNotFoundException, no flag and no activity row changed, with the Admin control exporting the shared and the archived canary and refused only the sensitive one); the Gate (share and export denied on every canary, view allowed only on the shared one of client A, the Admin allowed); a Partner without a client and a user without a role (403 on every surface) and a guest (login redirect); and the declarations (PartnerKnowledgeResource Partner-only, the share and export rows false, the article and image ui and download cells foreign).
- **Column pins (R-23-09-3).** `knowledge_articles` (29 columns, including the generated `search_vector`) and `knowledge_article_images` (11 columns) pinned as sorted literals with a review message.
- **Copy pins (R-23-09-4).** Dataset `phase 23 copy` with all 52 keys of `sharing`, `export` and `partner` (compared against `lang/cs/knowledge.php` by a scratch script: identical), a resolve test, an exact-key-set test, a no-empty-and-not-the-key test, a Partner no-internal-word test (`verz|složk|štítk|druh|autor|citliv`), a placeholder test and a no-kind-change test.
- **Roadmap and contributing (R-23-09-5, R-23-09-6).** Success criterion 5 is now "its AI export and its Copy as Markdown for AI action cannot be run (the action stays visible but disabled, D-17), and requesting its export directly is refused" (one line, no other roadmap change). The Phase 18 bullet says Phase 23 replaced `DeniesPartners` on the article and image models with the client share scope; the Phase 20 bullet says a Partner of a client gets only the images of the articles shared with the own client and the same 404 as an unknown id for every other image. Every backticked name `RepositoryFilesTest` checks is still in both bullets.

## Task Commits

1. Task 1 (tracer): `c9b97fe6` test(knowledge): seed a canary of every visibility state and walk the Partner surfaces
2. Task 2: `a0305b9d` test(knowledge): extend the Partner audit over components, forged calls and search
3. Task 3: `487c393c` docs(knowledge): pin the Phase 23 copy and align the roadmap and contributing notes

## Deviations from Plan

### Auto-fixed Issues

**1. [Test design] The body of a state article equals its title, not the bare state word**
- **Found during:** Task 1
- **Issue:** R-23-09-1 says "the state as body text". A body of the single word unshared or sensitive is a generic English word, so a needle made of it could match unrelated page text, and a body equal to the bare canary (as the hub, sub-page and retrospective bodies already are) is the text the shared canary legitimately shows.
- **Fix:** the body of each of the four general state articles is its own `articleStateTitle()`, so every needle of a state is unique to that state. The incident hub, sub-page and retrospective keep their existing bare-canary bodies, so the needle set is the titles and file names.
- **Files modified:** tests/Support/CanaryRegistry.php
- **Commit:** c9b97fe6

**2. [Plan correction] The share action is named `shareWithClient`**
- **Issue:** the plan names the share action `share`; the code (23-03) names it `shareWithClient`. The replay case mounts `shareWithClient`, `stopSharing` and `copyMarkdownForAi`, and mounts the share actions only on the article screen (the hub, sub-page and retrospective screens carry only the copy action).
- **Commit:** a0305b9d

**3. [Plan correction] No knowledge resource is globally searchable**
- **Issue:** the plan's behavior list expects the global search to be a real channel for knowledge. The panel opts resources in (`globalSearchResourceOptIn`) and no knowledge resource opted in (`KnowledgeNavigationTest`, `KnowledgeArticleResourceTest`), so no needle can ever be found there.
- **Fix:** the test asserts `canGloballySearch()` is false for the four Admin knowledge resources and the Partner resource, runs the real provider as Partner A for every needle (no needle, no knowledge category), and proves the channel is not vacuous through the Admin finding the canary project by its name.
- **Commit:** a0305b9d

**4. [Dispatch correction applied] 404 only for a panel-capable Partner**
- The four export-path view screens answer 404 only to Partner A (a Partner with a client). A Partner without a client and a user without a role are refused by the panel with 403, and a guest is redirected, so those actors have their own case and no expectation of 404.
- **Commit:** a0305b9d

**5. [Process] The audit file was committed in two steps**
- The tracer commit holds the registry and the first five cases of the audit file (Admin control, queries, list page, detail URLs, image route); the second commit adds the remaining eleven cases. No production file changed (the plan expected none), and no failing case needed a production fix because no test could be run.

## Verification Status

Per the project rule (worktrees share the database) no Pest run, migration or PHPStan run happened here. Done in the worktree: `php -l` on every touched PHP file, Pint (`--test`, main checkout binary) on all four test files, the plan's grep acceptance checks (`articleStateTitle` 1, `stateImageName` 1, `function knowledgeCanaryAudit` 14, `PartnerKnowledgeResource::getUrl` 5, `ArticleMarkdownExport::class` 1, `ShareArticle::class` 1, `KnowledgeSearchPage` 5, `'knowledge_articles'` and `'knowledge_article_images'` present in the column pins, `phase 23 copy` 3, `cannot be run` 1, the old criterion wording 0, the new Phase 20 sentence 1, the old Phase 20 sentence 0, `Phase 23 replaced` 1), the lang dataset against `lang/cs/knowledge.php` (52 keys, identical), `scripts/check-sensitive.sh` on every touched file, and the lefthook hook (sensitive-content, gitleaks) on every commit.

The phase gate runs after the merge of wave 5 on the HEAD branch in DDEV, one process at a time, never `--parallel`: `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency`, then `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Audit`, then `ddev exec vendor/bin/pint --test`, `ddev exec vendor/bin/phpstan analyse --no-progress --memory-limit=1G` and `ddev composer check-licenses`. The focused commands are `pest tests/Audit/KnowledgeCanaryAuditTest.php tests/Isolation/CanaryRegistryTest.php tests/Isolation/RouteWalkTest.php`, `pest tests/Audit/KnowledgeCanaryAuditTest.php tests/Isolation/PartnerSafeColumnsTest.php` and `pest tests/Feature/Knowledge/KnowledgeLangTest.php tests/Feature/Repo/RepositoryFilesTest.php`.

Points worth watching in that run (assertions written without being able to execute them):
- The Admin renders of `ViewIncident`, `ViewIncidentPage` and `ViewRetrospective` for the canary rows (the replay case and the Admin GET controls) and `assertOk()` on the Admin view of each canary kind.
- `getTableRecords()` on the instance of the Livewire list after `filterTable()` (the list uses simple pagination; the helper only iterates it).
- The sorted column lists were derived from the migrations by hand (29 and 11 columns); a column the migrations do not show (for example a generated one the schema builder lists differently) would fail the two pins and the fix is to correct the literal.
- Adding a project and four articles per client to the registry changes what the Admin sees in every audit that seeds it; every existing lookup is by exact title or name, and a Partner still sees exactly one article, one image and one project, so the other audits should be unaffected.

## Known Stubs

None.

## Threat Flags

None. The plan adds tests, fixtures and documentation only; threats T-23-25 (a state leaking through an uncovered surface) and T-23-26 (an unreviewed readable column) are mitigated by the audit walk and the two pins, and T-23-27 (the roadmap disagreeing with the build) by the amended criterion 5.

## Self-Check: PASSED

- Files exist: `tests/Audit/KnowledgeCanaryAuditTest.php`, `tests/Support/CanaryRegistry.php`, `tests/Isolation/PartnerSafeColumnsTest.php`, `tests/Feature/Knowledge/KnowledgeLangTest.php`, `.planning/ROADMAP.md`, `CONTRIBUTING.md`.
- Commits `c9b97fe6`, `a0305b9d` and `487c393c` are ancestors of HEAD.
