---
phase: 18-knowledge-articles-and-secret-guard
plan: 15
subsystem: knowledge-ui
tags: [filament, navigation, layout, gap-closure]
gap_ids: [G-18-1, G-18-4]
requires: []
provides:
  - "Admin menu order: ungrouped entries, Signal, Znalosti, Správa"
  - "Knowledge list right column without the schema grid gap"
affects: [knowledge-list, admin-navigation]
key-files:
  modified:
    - app/Providers/Filament/AdminPanelProvider.php
    - app/Filament/Concerns/InKnowledgeGroup.php
    - tests/Feature/Knowledge/KnowledgeArticleResourceTest.php
    - app/Filament/Resources/KnowledgeArticleResource/Pages/ListKnowledgeArticles.php
    - tests/Feature/Knowledge/FolderTreeListTest.php
decisions:
  - "R-18-15-1: registered group order is Signal, Znalosti, Správa (supersedes R-18-07-5)"
  - "R-18-15-2: ->gap(false) on the right column Group; chip row keeps its own 8 px margin; no CSS change"
  - "R-18-15-3: DOM test (Dom\\HTMLDocument) proves the class list; pixel check is a human check"
status: complete
commits: 2
plan_head_before: 3a8758ede27b4881d164da07245b30752b7d0df7
plan_head_after: 8e77d32f
actuals:
  tasks: 2
  commits: 2
---

# Phase 18 Plan 15: Menu order and list alignment gap closure Summary

Swapped the first two navigation groups so Znalosti sits between Signal and Správa (G-18-1), and removed the 24 px schema grid gap from the knowledge list right column with `->gap(false)` so the table aligns with the folders panel (G-18-4).

## Tasks

| Task | Name | Commit |
|------|------|--------|
| 1 | Znalosti group after Signal and before Správa | 0aecf573 |
| 2 | Folders panel and articles table share a top edge | 8e77d32f |

## What changed

- `AdminPanelProvider::navigationGroups()`: Signal entry first, then Znalosti, then Správa; the comment names "then Signal, Znalosti and Správa".
- `InKnowledgeGroup` docblock names the new place.
- Order test renamed to "places the group Znalosti after Signal and before Správa" and expects Signal, Znalosti, Správa.
- `ListKnowledgeArticles::content()`: `->gap(false)` on the `kokpit-tree-main` Group, with a docblock sentence on why.
- New test "renders the right column of the list without the schema grid gap" (DOM, with and without a selected folder).

## Deviations from Plan

None - plan executed as written. Minor note: the plan-commit ledger file under the shared git dir could not be written from the isolated worktree, so the base commit (HEAD at start, 3a8758ed) was recorded directly in the frontmatter.

## Verification

Worktree only (per project rules): `php -l` clean on all five files, `scripts/check-sensitive.sh` clean, lefthook (sensitive-content, gitleaks) passed on both commits. Pest was NOT run (needs the DDEV database of the main checkout); the post-merge commands in the plan remain to be run:

- `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/KnowledgeArticleResourceTest.php tests/Feature/Knowledge/KnowledgeNavigationTest.php tests/Feature/Knowledge/FolderTreeListTest.php`
- Human pixel check of the list alignment (1024 px or wider, with and without a folder, light and dark) goes into the end-of-phase UAT.

## Known Stubs

None.

## Threat Flags

None.

## Self-Check: PASSED

Both commits exist (0aecf573, 8e77d32f); all five touched files present.
