---
phase: 24-knowledge-center-mcp-server
plan: 14
subsystem: mcp
tags: [mcp, knowledge, update_article, tags, gap-closure]
requires:
  - phase: 24-knowledge-center-mcp-server
    provides: "update_article and ArticleWriteInput (24-06)"
provides:
  - "update_article tags null removes every knowledge tag, like an empty list"
affects: [mcp, knowledge]
tech-stack:
  added: []
  patterns: ["a present argument key decides (null clears), an absent key keeps the stored value"]
key-files:
  created: []
  modified:
    - app/Mcp/Support/ArticleWriteInput.php
    - tests/Feature/Mcp/KnowledgeTagToolsTest.php
key-decisions:
  - "R-24-14-1: classificationForUpdate() reads array_key_exists('tags', $validated); null gives the empty list, an absent key keeps the stored tags. This overturns the 24-06 executor choice 'tags null keeps the stored tags'."
  - "R-24-14-2: schema description, updateSchema/forUpdate/classificationForUpdate docblocks all state: null or an empty list removes all tags, omit keeps them."
requirements-completed: [MCP-04]
duration: 15min
completed: 2026-12-02
status: complete
commits: 2
plan_head_before: 14913f53e30ceb87901d02a1f7d8259c8c47085a
plan_head_after: 91720638f9df3d0ab5a6def22c6e59708859158b
actuals:
  tokens: 6000
  tasks: 2
  commits: 2
---

# Phase 24 Plan 14: update_article tags null Summary

`update_article` with `tags: null` now removes all knowledge tags (same as an empty list), matching the three links of the tool and the nullable schema; omit still keeps them (closes review WR-05).

## Tasks

| Task | Name | Commit |
| ---- | ---- | ------ |
| 1 | Tracer: tags null removes every tag of a general article, no new version | 9a6da41d |
| 2 | Same contract for hubs and tag-less kinds, one contract text | 9172063 |

## What changed

- `ArticleWriteInput::classificationForUpdate()`: a present `tags` key decides (list gives its names, null gives the empty list, both through `CreateKnowledgeTag::canonicalNames()`); an absent key keeps the stored tags. The early returns for a sub-page and a retrospective and for "no classification key" are unchanged, so tags null for those kinds is ignored (PD-24-9) and a tags-only change is still `classification_changed` with no new version.
- Tags description in `updateSchema()` and the docblocks of `updateSchema()`, `forUpdate()` and `classificationForUpdate()` state the same contract. `->nullable()` stays on tags (count still 4).
- Tests (KnowledgeTagToolsTest, 7 to 13 cases): null clears on a general article with folder and client kept, version and edit time untouched; omit keeps; incident hub null clears and omit keeps; null accepted for a sub-page and a retrospective (title changes, nothing else); non-empty list still refused in Czech for those kinds; tools/list description contains the contract text.

## Deviations from Plan

None - plan executed as written. IN-02 (unused `Tag` import in ArticleWriteInput) left as is; Pint `--test` passes with it.

## Verification

Run in the worktree: `php -l` on both files, the plan greps (array_key_exists tags: 1; old null-coalescing line: 0; contract text: 1; nullable count: 4; `it(` count: 13), Pint `--test` (passed), `scripts/check-sensitive.sh` (clean), lefthook pre-commit (sensitive-content, gitleaks passed).

Not run (per project rules, worktree): Pest. Post-merge in DDEV still to run: `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Mcp/KnowledgeTagToolsTest.php tests/Feature/Mcp/UpdateArticleToolTest.php tests/Audit/McpAccessTest.php`. The new tests were not executed; assertions on sort order of tag names (plain `sort()` in the helper) and on version numbers of the hub case are unverified until then.

## Known Stubs

None.

## Threat Flags

None. T-24-59 mitigated (present tags key with null gives the empty list, tested for a general article and a hub).

## Self-Check: PASSED

- app/Mcp/Support/ArticleWriteInput.php and tests/Feature/Mcp/KnowledgeTagToolsTest.php exist and are committed.
- Commits 9a6da41 and 9172063 are ancestors of HEAD.
