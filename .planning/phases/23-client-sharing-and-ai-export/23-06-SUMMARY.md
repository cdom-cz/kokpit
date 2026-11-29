---
phase: 23-client-sharing-and-ai-export
plan: 06
subsystem: knowledge-sharing
tags: [error-pages, navigation, partner-isolation, pest, access-rules]

requires:
  - phase: 23-02
    provides: Czech copy knowledge.partner.load_failed.* and knowledge.partner.navigation
  - phase: 23-05
    provides: PartnerKnowledgeResource with the ungrouped Znalosti navigation item
provides:
  - "resources/views/errors/500.blade.php and 503.blade.php: the app-wide Czech load-failure state, reading no handler variable"
  - "PartnerLoadFailureTest: proof that a 5xx shows the Czech state with a retry link and nothing of the failure, and that the not-visible case stays the 404"
  - "Partner navigation tests rewritten to the Phase 23 rule (one ungrouped Znalosti item for a Partner with a client, none without)"
  - "Admin Znalosti tabs of the client and project pages keep Audience::AdminOnly with a reason that names the Partner knowledge list"
affects: [23-08, 23-09, 23-10]

tech-stack:
  added: []
  patterns:
    - "Standalone Blade error view (no layout, no handler variable, light and dark via a style block) for an app-wide generic failure state"
    - "Navigation tests tell a group label from an item label (the Admin group and the Partner item share the word Znalosti)"

key-files:
  created:
    - resources/views/errors/500.blade.php
    - resources/views/errors/503.blade.php
    - tests/Feature/Knowledge/PartnerLoadFailureTest.php
  modified:
    - tests/Isolation/KnowledgeScreensTest.php
    - tests/Feature/Knowledge/KnowledgeNavigationTest.php
    - app/Filament/Resources/ClientResource/RelationManagers/ClientKnowledgeRelationManager.php
    - app/Filament/Resources/ProjectResource/RelationManagers/ProjectKnowledgeRelationManager.php

key-decisions:
  - "The 5xx views carry a small style block in the document head, because an inline style attribute cannot express the prefers-color-scheme dark variant the plan asks for"
  - "The globally-searchable test now forbids a search flag declared as anything but false, because the Partner resource must declare the flag false (it names a record title attribute)"

requirements-completed: [SHARE-02, SHARE-04]

duration: 25min
completed: 2026-11-29
status: complete
commits: 3
plan_head_before: 818e6d942f818ec04f1e3881904aa93496288481
plan_head_after: 89970bdec24c26c9b5c91fe0642ea9a8a66c572a
actuals:
  tokens: 9000
  tasks: 3
  commits: 3
---

# Phase 23 Plan 06: Load-failure page, Partner navigation tests and tab reasons Summary

**An app-wide standalone Czech 500/503 page with a retry link that prints nothing of the failure, the Phase 18 and 19 navigation tests restated for the Partner Znalosti item, and the two Admin Znalosti tabs still Admin-only with a reason that names the Partner list.**

## Accomplishments

- Task 1 (tracer): `500.blade.php` and `503.blade.php` are standalone HTML documents (`lang="cs"`, viewport meta, title of the heading, no layout include, light and dark styles) holding the heading, the body paragraph and a link `<a href="" target="_top">` labelled Zkusit znovu. Only `{{ }}` output; no `$exception` or any handler variable is read (T-23-19). `PartnerLoadFailureTest` registers two test-only routes in the `web` group (one throws a RuntimeException with a fictional message, one `abort(503)`), sets `app.debug` false and asserts: the 500 and 503 pages for a Partner, the same 500 for the Admin, the absence of the message, `RuntimeException` and the route path, and that the Partner view URL of an unknown UUID is still a plain 404 without the load-failure copy (D-18).
- Task 2: both navigation test files state the Phase 23 rule. A Partner with a client has exactly one item labelled Znalosti, outside every group, and none of the Admin group, Obecné znalosti, Incidenty, Retrospektivy, Hledání. A Partner without a client has no Znalosti item and none of those. Group labels and item labels are told apart through new helpers. The Admin cases and every refusal case are unchanged. The globally-searchable case now runs for the Admin and a Partner of a client.
- Task 3: only the `reason` argument of `#[AccessRule(Audience::AdminOnly, ...)]` changed in `ClientKnowledgeRelationManager` and `ProjectKnowledgeRelationManager`; the audience, trait, query, columns and docblocks are untouched.

## Task Commits

1. Task 1 (tracer): `dd577d20` feat(errors): add the Czech load-failure page for 500 and 503
2. Task 2: `9522a8e8` test(knowledge): state the Partner Znalosti item in the navigation tests
3. Task 3: `89970bde` docs(knowledge): reword the access reason of the Admin Znalosti tabs

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 1 - Bug] Globally-searchable test failed on the Partner resource's explicit flag**
- **Found during:** Task 2
- **Issue:** `makes no resource of the knowledge article globally searchable...` asserted that no resource source contains `$isGloballySearchable` at all. `PartnerKnowledgeResource` (23-05) deliberately declares `protected static bool $isGloballySearchable = false;` (it names a record title attribute, so without the flag it would be searchable), so the case went red after the merge of 23-05. This was one of the known red cases named by the orchestrator.
- **Fix:** the regex now rejects a declaration of the flag with any value other than `false`; `canGloballySearch()` is asserted false for the Admin and for a Partner of a client. The intent (no resource is searchable, none opts in) is preserved.
- **Files modified:** tests/Feature/Knowledge/KnowledgeNavigationTest.php
- **Commit:** 9522a8e8

**2. [Convention] Style block instead of inline style attributes in the error views**
- **Issue:** R-23-06-2 asks for inline styles with a light and a dark variant; a style attribute cannot carry `prefers-color-scheme`.
- **Fix:** a small `<style>` block in the document head (the page is standalone and cannot use the compiled panel CSS). Same approach as the meta view of 23-05.
- **Commit:** dd577d20

## Verification Status

Per the project rule (worktrees share the database) no Pest run, migration or PHPStan run happened here. Done in the worktree: `php -l` on every touched PHP file, Pint (`--test`, passed on all touched PHP files, run from the main checkout binary because the worktree has no vendor directory), the plan's greps (heading and retry keys in both views, `target="_top"` once, no `{!!`, no `$exception`, `function partnerLoadFailure` present, `not->toContain('Znalosti')` 0 in both navigation tests, Hledání and Retrospektivy present in KnowledgeScreensTest, the new reason once and `Audience::AdminOnly` once in both tab classes, the old reason gone), `scripts/check-sensitive.sh` and the lefthook hook on every commit.

To run after the wave 3 merge on the HEAD branch in DDEV, one process at a time, never `--parallel`:

`ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/PartnerLoadFailureTest.php tests/Isolation/KnowledgeScreensTest.php tests/Feature/Knowledge/KnowledgeNavigationTest.php tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php tests/Isolation/KnowledgeTabsTest.php tests/Feature/Knowledge/KnowledgeTabsTest.php tests/Arch/PanelRegistryTest.php`

Points worth watching in that run (assertions written without being able to run them):
- `PartnerLoadFailureTest` registers routes after boot with `Route::middleware('web')->get(...)`; if the router resolves them only after a refresh, the 500 cases would answer 404.
- The 500 case depends on `resources/views/errors/500.blade.php` being picked up by Laravel's error view lookup with `app.debug` false.
- `IncidentScreensTest` line ~470 (`gives a Partner with a client no Incidenty entry and no Znalosti group`) still encodes the old rule; it belongs to plan 23-10 and was not touched.

## Known Stubs

None.

## Threat Flags

None. T-23-19 (5xx page disclosing detail) is mitigated by the standalone view and its test; T-23-28 (Admin knowledge entry in a Partner menu) by the rewritten navigation tests.

## Self-Check: PASSED

- Files exist: both error views, PartnerLoadFailureTest, both navigation tests, both relation managers.
- Commits `dd577d20`, `9522a8e8`, `89970bde` are ancestors of HEAD.
