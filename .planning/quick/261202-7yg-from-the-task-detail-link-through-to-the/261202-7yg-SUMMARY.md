---
phase: 261202-7yg-from-the-task-detail-link-through-to-the
plan: 261202-7yg
subsystem: filament-ui
tags: [breadcrumbs, navigation, tasks, projects, partner]
requires: []
provides:
  - "ShowsCodeBreadcrumbs trait: record crumb shows the record code, with optional parent crumbs"
  - "TaskResource::projectOf() (public) and TaskResource::projectUrl(): guarded Admin project link"
  - "PartnerTaskResource::projectUrl(): guarded Partner project link"
affects: [admin task pages, admin project pages, partner task and project pages]
tech-stack:
  added: []
  patterns: ["trait overriding InteractsWithRecord::getBreadcrumbs (insteadof on a Page)", "link built only when canAccess() and canView() pass"]
key-files:
  created:
    - app/Filament/Concerns/ShowsCodeBreadcrumbs.php
    - tests/Feature/Tasks/TaskProjectBreadcrumbsTest.php
  modified:
    - app/Filament/Resources/TaskResource.php
    - app/Filament/Support/TaskColumns.php
    - app/Filament/Resources/TaskResource/Pages/ViewTask.php
    - app/Filament/Resources/TaskResource/Pages/EditTask.php
    - app/Filament/Resources/ProjectResource/Pages/ViewProject.php
    - app/Filament/Resources/ProjectResource/Pages/EditProject.php
    - app/Filament/Resources/ProjectResource/Pages/ProjectBoard.php
    - app/Filament/Partner/Resources/PartnerTaskResource.php
    - app/Filament/Partner/Resources/PartnerTaskResource/Pages/ViewPartnerTask.php
    - app/Filament/Partner/Resources/PartnerProjectResource/Pages/ViewPartnerProject.php
decisions:
  - "Project crumb sits between the list crumb and the record crumb; headings are unchanged"
  - "Links are guarded by the target resource canAccess() and canView(); Partner never links to the Admin project resource"
metrics:
  commits: 3
  tasks: 3
status: complete
actuals:
  tasks: 3
  commits: 3
plan_head_before: 75240c8800b0286a5b1ed99484d725042ada0927
plan_head_after: 4b7e0a65d0dcad116a4a82ffa00a5bdaf8d146b6
commits: 3
---

# Phase 261202-7yg Plan 261202-7yg: Task to project link and code-only breadcrumbs Summary

One shared breadcrumb trait makes every task and project record crumb show only the code (project key, task reference), and the task pages now link through to the project on both the Admin and the Partner side, guarded by the target resource's access rule and policy.

## Commits

- c0407ba0 feat(tasks): link task page to its project and show code-only crumbs (Task 1, tracer)
- 09dd6e8c feat(projects): show only the project key in admin crumbs (Task 2)
- 4b7e0a65 feat(partner): link partner task to its project and show code-only crumbs (Task 3)

## What was built

- `ShowsCodeBreadcrumbs` trait (`#[Unexposed] getBreadcrumbs()`): resource list crumb, parent crumbs, the record code (linked to view/edit as the stock crumb), then the screen label. Parts are combined with array spread, never `+`.
- Admin task view and edit: `Úkoly > KEY > KEY-N > screen`; the KEY crumb and the Projekt entry link to the Admin project page, also for an archived project (the entry still shows `KEY · name`, read through `TaskResource::projectOf()` with archived rows).
- Admin project view, edit and board: only the key as record crumb; the board ends with `kokpit.task_board.project_action` (trait conflict resolved with `insteadof InteractsWithRecord`).
- Partner task and project pages: code-only crumbs; the project crumb and the Projekt entry link to the Partner project page via `PartnerTaskResource::projectUrl()`.
- Pest coverage in `tests/Feature/Tasks/TaskProjectBreadcrumbsTest.php` (crumbs of every changed page, both links, archived project, headings, guards incl. client B, hidden own project, Admin/Partner cross checks, 403 on the Admin project page for a Partner).

## Verification status

Worktree checks done: `php -l` on all changed files, grep gates, Pint (`--test`, passed), `scripts/check-sensitive.sh` and the lefthook hook (sensitive-content, gitleaks) on each commit. The Pest suite, PHPStan and migrations were NOT run here (worktree rule); run after the merge into the HEAD branch:

`ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Tasks tests/Feature/Projects tests/Isolation tests/Audit tests/Arch` (no --parallel), then `ddev exec vendor/bin/pint --test` and `ddev exec vendor/bin/phpstan analyse --no-progress --memory-limit=1G`.

Points worth watching in that run: the trait-use block with `insteadof` in `ProjectBoard` (PHP trait method resolution with the abstract `getRecord()`), and the `toBe([...])` crumb assertions that mix URL keys with an integer-keyed last label.

## Deviations from Plan

None - plan executed as written. (Test helper `taskCrumbsTask` takes the acting user as a parameter instead of creating another admin; `ViewPartnerProject` falls back to an empty code for a non-Project record, the plan left the fallback open.)

## Known Stubs

None.

## Threat Flags

None. All new links are built only when the target resource passes `canAccess()` and `canView()` (T-01, T-02); the public `getBreadcrumbs()` and `getBreadcrumb()` carry `#[Unexposed]` (T-03).

## Self-Check: PASSED

Created files exist (trait, test file); commits c0407ba0, 09dd6e8c, 4b7e0a65 are ancestors of HEAD.
