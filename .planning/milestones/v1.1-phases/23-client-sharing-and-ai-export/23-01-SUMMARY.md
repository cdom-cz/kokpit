---
phase: 23-client-sharing-and-ai-export
plan: 01
subsystem: knowledge-sharing
tags: [laravel, eloquent, global-scope, policy, partner-isolation, pest]

requires:
  - phase: 22-knowledge-search
    provides: KnowledgeSearch query class that follows the model scope
provides:
  - "KnowledgeArticle::constrainForPartner(): the one Partner share scope (own client, shared, kind general, not sensitive, not archived, project visible, client not archived)"
  - "KnowledgeArticleImage::constrainForPartner(): the image scope that follows the article scope"
  - "KnowledgeArticlePolicy (viewAny, view re-asks the scoped query, share and export false for every Partner) and KnowledgeArticleImagePolicy"
  - "KnowledgeAttachmentController: a Partner of a client gets the bytes of a shared image or the same 404 as an unknown id"
  - "KnowledgeFixtures::shared() and tests/Isolation/SharedKnowledgeVisibilityTest.php"
affects: [23-02, 23-03, 23-04, 23-05, 23-06, 23-07, 23-08, 23-09, 23-10]

actuals:
  tokens: 24000
  tasks: 3
  commits: 3
plan_head_before: 1c7e2f52fbea96bc967fe7141b8d83df94e69a57
plan_head_after: 2424200a945c7ee33457d542236b9a48bba5d08f

tech-stack:
  added: []
  patterns:
    - "Partner scope of a model with a parent project: nested whereNull / orWhereIn over Project::query()->select('projects.id'), so the article and project rules cannot diverge"
    - "policy view re-asks the scoped query (Model::query()->whereKey()->exists()) because Livewire rehydration skips global scopes"
    - "an image scope is one whereIn over the scoped parent query, a NULL parent never matches"

key-files:
  created:
    - app/Domain/Knowledge/Policies/KnowledgeArticlePolicy.php
    - app/Domain/Knowledge/Policies/KnowledgeArticleImagePolicy.php
    - tests/Isolation/SharedKnowledgeVisibilityTest.php
  modified:
    - app/Domain/Knowledge/Models/KnowledgeArticle.php
    - app/Domain/Knowledge/Models/KnowledgeArticleImage.php
    - app/Providers/AccessServiceProvider.php
    - app/Http/Controllers/KnowledgeAttachmentController.php
    - tests/Support/KnowledgeFixtures.php
    - tests/Isolation/KnowledgeVisibilityTest.php
    - tests/Isolation/IncidentVisibilityTest.php
    - tests/Feature/Knowledge/KnowledgeAttachmentRouteTest.php

key-decisions:
  - "No new decision: the plan's rulings R-23-01-1 to R-23-01-8 and PD-23-2, PD-23-6, PD-23-7, PD-23-8 were applied as written"

patterns-established:
  - "Pest helper prefix sharedKnowledgeVisibility (file-local helpers) and knowledgeAttachmentHiddenImages in the route test"

requirements-completed: [SHARE-02, SHARE-03, SHARE-04, SEC-04]

status: complete
---

# Phase 23 Plan 01: Article and image share scope, policies and image route Summary

**One client-bound Partner scope on knowledge articles and their images, two real policies replacing the admin-only policy for these two models, and an image route that answers a Partner with the bytes of a shared image or the same 404 as an unknown id.**

## Accomplishments

- `KnowledgeArticle` swaps the deny-all trait for `IsolatesPartners` and gains `constrainForPartner()`: own client, `client_visible`, kind general, not sensitive, `deleted_at` null (explicit, because the image controller reads with `withTrashed()`), project null or in the scoped `Project` query (D-09), and an EXISTS on a non-archived client (PD-23-2). Every column is table-qualified.
- `KnowledgeArticleImage::constrainForPartner()` is one `whereIn(article_id, KnowledgeArticle::query()->select('knowledge_articles.id'))`; a pending image never matches.
- `KnowledgeArticlePolicy` and `KnowledgeArticleImagePolicy` (both `KokpitPolicy`) are registered in `AccessServiceProvider`; `view` re-asks the scoped query (PD-23-8); `share` and `export` exist and are false for every Partner (PD-23-6). Versions, folders, redactions and version image references keep `AdminOnlyPolicy`.
- `KnowledgeAttachmentController` step 4 now aborts 404 (not 403) when the article check fails; headers, ETag, 304-after-authorisation and streaming are unchanged. Accounts without a role or without a client keep the 403 of step 1.
- Tests: new `SharedKnowledgeVisibilityTest` (15 cases), the Partner route cases of `KnowledgeAttachmentRouteTest` rewritten (200, uniform 404 with the right ETag, 403, guest), and the deny-all assertions of `KnowledgeVisibilityTest` and `IncidentVisibilityTest` restated as the Phase 23 rule.

## Task Commits

1. Task 1 (tracer): `fb7f0200` feat(knowledge): share articles with a Partner through one client scope
2. Task 2: `68bc55fa` test(knowledge): prove every visibility rule of the Partner share scope
3. Task 3: `2424200a` test(knowledge): prove the image route for a Partner in every state

## Deviations from Plan

None - plan executed as written. Notes:

- The Task 2 and 3 tests were written with the code from Task 1 already in place, so the scope and the policies needed no adjustment after the tests were written (no test could be run in the worktree, see below).
- Pint reordered the trait lines of `KnowledgeArticle` (`use HasTags {...}` before `use IsolatesPartners, LogsAllowlistedActivity, SoftDeletes;`); formatting only.

## Verification Status

Per the project rule (worktrees, shared database) no Pest run, migration or PHPStan run happened in the worktree (PHPStan cannot start here either: the worktree has no `vendor/`). Done in the worktree: `php -l` on every touched file, the plan's grep acceptance checks (all as expected, e.g. `until Phase 23` 0, `DeniesPartners` use 0 in both models, `assertNotFound` 10 in the route test, 11 cases kept in `IncidentVisibilityTest`), Pint (passed) and `scripts/check-sensitive.sh` plus the lefthook hook on every commit.

To run after the wave 1 merge on the HEAD branch in DDEV, one process at a time, never `--parallel`:

`ddev exec php -d memory_limit=1G vendor/bin/pest tests/Isolation/SharedKnowledgeVisibilityTest.php tests/Isolation/KnowledgeVisibilityTest.php tests/Isolation/IncidentVisibilityTest.php tests/Feature/Knowledge/KnowledgeAttachmentRouteTest.php tests/Isolation/CanaryRegistryTest.php tests/Isolation/KnowledgeScreensTest.php tests/Isolation/KnowledgeSearchVisibilityTest.php tests/Arch/ModelDeclarationTest.php`, then `--testsuite=Audit` and `ddev exec vendor/bin/phpstan analyse --no-progress --memory-limit=1G`.

Points worth watching in that run: the Audit harness (PartnerMatrix, CanaryRegistry, RouteWalk) only passes with 23-02 merged as well; the Partner HTTP cases assume a Partner with a client passes the Filament panel authentication on the admin panel route (the old 403 test suggested so); a Partner `Client` archive in `SharedKnowledgeVisibilityTest` uses `Client::delete()` in a system run.

## Known Stubs

None.

## Threat Flags

None. The change narrows no boundary beyond the plan's threat model (T-23-01 to T-23-05); the 404 on the image route removes the 403 existence oracle for a Partner of a client.

## Self-Check: PASSED

- Files exist: both policies, `SharedKnowledgeVisibilityTest.php`, the modified models, provider, controller and tests.
- Commits `fb7f0200`, `68bc55fa`, `2424200a` are ancestors of HEAD.
