---
phase: 261202-new-fix-mcp-review-warnings-nullable-task-up
plan: 261202-new
subsystem: mcp
tags: [mcp, json-schema, plain-text, tasks]
status: complete
requires:
  - phase: 24-knowledge-center-mcp-server
    provides: update_task, get_task, PlainTextToHtml, PlainTextFromHtml, review warnings WR-01 and WR-03
provides:
  - update_task advertises description, start_date and due_date as nullable in tools/list
  - task description reads keep link targets as "label (url)" and number ordered lists
affects: [get_task, update_task]
tech-stack:
  added: []
  patterns:
    - "A value taken from an attribute is decoded once and escaped again before strip_tags"
key-files:
  created: []
  modified:
    - app/Mcp/Tools/Crm/UpdateTaskTool.php
    - app/Mcp/Support/PlainTextFromHtml.php
    - tests/Unit/Mcp/PlainTextFromHtmlTest.php
    - tests/Feature/Mcp/TaskWriteToolsTest.php
key-decisions:
  - "Link targets read as label (url); PlainTextToHtml stays unchanged, so a write stores them as visible text"
requirements-completed: [MCP-05, MCP-06]
actuals:
  tokens: 2950
  tasks: 2
  commits: 2
commits: 2
plan_head_before: b826efd9154d17ee3abb602bdf9a4b84d2fb81a9
plan_head_after: 620bd998f752f1bc5d61d3d2b9e80d0a523d5fed
duration: 3min
completed: 2026-12-02
---

# Quick Task 261202-new: MCP review warnings WR-01 and WR-03 Summary

**`update_task` now declares its three clearable fields as nullable, and the `get_task` description read keeps link targets and ordered list numbers.**

Code and tests are written and committed. No Pest, PHPStan or Pint run has happened yet; the final verdict comes after the merge.

## Tasks

| Task | Name | Commit | Files |
| ---- | ---- | ------ | ----- |
| 1 | Nullable `description`, `start_date`, `due_date` in tools/list (WR-01) | 7ee8a514 | UpdateTaskTool.php, TaskWriteToolsTest.php |
| 2 | Links as `label (url)`, numbered ordered lists, new parameter text (WR-03) | 620bd998 | PlainTextFromHtml.php, UpdateTaskTool.php, PlainTextFromHtmlTest.php, TaskWriteToolsTest.php |

## What changed

- `UpdateTaskTool::schema()`: `->nullable()` on the three fields; the `description` parameter text describes the read format. `run()` is unchanged.
- `PlainTextFromHtml`: a link step and a list step (stack of open lists). The strip-then-decode line is unchanged. `PlainTextToHtml` and `GetTaskTool` are untouched.
- Tests: seven new unit tests and two new feature tests.

## Verified in the worktree

- `php -l` passes on the four touched files.
- A throwaway host script (outside the repository, not committed) printed `ok`: the twelve behavior cases and four of the existing expectations, each with the PlainTextToHtml round trip. Against the old converter it failed on the first link case.
- All grep gates of both tasks hold; `scripts/check-sensitive.sh` is clean; both commits passed the lefthook hook (sensitive-content, gitleaks).

## Not verified until after the merge

- No Pest test has run, neither the new ones nor the existing ones (no `vendor/` in the worktree).
- The round trip through `RichText::clean` has not been run here. It rests on the planning prototype and on the new unit test.
- The `tools/list` shape of the nullable fields has not been observed; it rests on the serialiser facts in the plan.
- PHPStan and Pint have not run.

Run on the HEAD branch after the merge:

```
ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency
```

plus PHPStan and Pint. No migrations are involved. These unrun checks were not added to `.planning/WINDOWS.md`.

## Deviations from Plan

- The host check script was written to the session scratchpad instead of `${TMPDIR:-/tmp}`.
- Task 2 is marked `tdd="true"`, but has one commit, as the plan prescribes. There is no separate `test(...)` RED commit and no Pest RED evidence; the only failing run before the implementation was the host script.
- The tracer gate after Task 1 could repeat only the static checks; its feature test waits for the post-merge run.

Code changes follow the plan.

## Known limits

- Indentation at the start of a paragraph is not kept on a second read (a list item holding a block before a nested list). Documented in the class docblock.
- A write still stores plain paragraphs: link targets and list markers stay visible text, emphasis is lost.
- WR-02 and IN-01 to IN-06 of the review were out of scope.

## Known Stubs

None.

## Self-Check: PASSED

The four modified files exist and commits 7ee8a514 and 620bd998 are ancestors of HEAD. This covers presence only, not the test results listed above as pending.
