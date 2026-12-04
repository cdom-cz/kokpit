---
phase: 24-knowledge-center-mcp-server
plan: 11
subsystem: mcp
tags: [mcp, knowledge, retrospective, information-disclosure, gap-closure]
requires:
  - phase: 24-knowledge-center-mcp-server
    provides: open_retrospective tool, ArticleReader, CreateRetrospective (plans 24-09, 24-10)
provides:
  - open_retrospective whose answer never depends on the visibility of an existing retrospective
affects: [24-15]
tech-stack:
  added: []
  patterns: [answer shape is a function of the project and of "created" only]
key-files:
  created: []
  modified:
    - app/Mcp/Tools/Knowledge/OpenRetrospectiveTool.php
    - tests/Feature/Mcp/PageRetrospectiveToolsTest.php
    - tests/Audit/McpCanaryAuditTest.php
key-decisions:
  - "R-24-11-1 same-answer (owner, chat, 2026-12-02): created true carries article_id, kind, project_id, created, version, redaction_no, sections; every other case carries only kind, project_id, created false, sections"
  - "The tool never reads the sensitive flag of the result article; a created retrospective is resolved through ArticleReader::visible() before its id is answered"
status: complete
completed: 2026-12-02
commits: 2
plan_head_before: 14913f53e30ceb87901d02a1f7d8259c8c47085a
plan_head_after: 2d6292d1b19c3c21baf837a59dfaedacbd54fe66
actuals:
  tokens: 9000
  tasks: 2
  commits: 2
---

# Phase 24 Plan 11: open_retrospective same-answer Summary

open_retrospective now answers a project with a sensitive live retrospective exactly like one with a visible retrospective (created false, no id, version or redaction number), closing the T-24-42 existence oracle (24-VERIFICATION.md truth 9, WR-02).

## Accomplishments

- `OpenRetrospectiveTool::run()` calls `CreateRetrospective::handle()` once; only when `$result->created` is true and `ArticleReader::visible()` resolves the new article does it answer the created-true shape. Every other case answers `kind, project_id, created false, sections`. `->sensitive` is no longer read anywhere in the file.
- Class docblock (R-24-11-2) states the two shapes, the per-call property and the accepted residual; the English tool description names both shapes and how to find an existing retrospective (list_recent with kind retrospective and project filter, get_article, update_article).
- Tests: the oracle-asserting test is replaced by a visible-versus-hidden equality test (project_id removed, answers identical, no hidden id or title in the raw answer); a no-write test snapshots knowledge_articles, knowledge_article_versions rows and the activity_log count around a call on a project with a sensitive retrospective; the "opens by key" test now expects created false without ids on the second call and finds the article through list_recent. The canary audit expects the same-answer shape for `retro_project_key` and keeps the archived-project not-found cases; the hidden retrospective id and title were already among the hidden needles.

## Task Commits

1. Tasks 1 and 2 (tool, feature tests): `eb421a75` fix(mcp): answer open_retrospective alike for hidden and visible retrospectives
2. Task 2 (canary audit): `2d6292d1` test(mcp): prove the open_retrospective same-answer in the canary audit

## Owner decision and locked decisions

Decision `same-answer`, answered by the user in chat on 2026-12-02 (reversible, no stored data).
- D-14 and D-20 hold for every single call. D-09 and MCP-03 unchanged (a retrospective can still be created over MCP). PD-24-7 unchanged (get-or-create, no idempotency key).
- Ruling R-24-09-2 ("a second call returns created false and the same article_id") is changed: the created-false answer carries no article_id, version or redaction_no.
- Rejected: `neutral-refusal` (keeps a one-bit single-call differential), `drop-tool` (contradicts D-09 and MCP-03, changes the 22-tool contract), keeping not-found with an override, a fabricated id for the hidden case.
- Threat T-24-49 mitigated; T-24-51 mitigated by the no-write test; T-24-50 accepted (see below).

## Accepted residual

An open-then-list inference over two calls remains: open_retrospective answers created false, then list_recent with kind retrospective and the project filter finds nothing, so a retrospective exists that this server does not show. Accepted by the user with the choice of same-answer (T-24-50).

## Deviations from Plan

### Requirements: deviation from the verifier's wording

The verifier asked to run CreateRetrospective only after the visibility decision. This plan still runs it first. Justification: a visibility pre-check outside the Action's per-project advisory lock races with a concurrent create, and seeing a sensitive live row before the Action needs a query outside ArticleReader, which PD-24-15 forbids. For a project that already holds a live retrospective the Action only locks, reads and returns it; the no-write test (row snapshots of knowledge_articles, knowledge_article_versions and the activity_log count) proves it writes nothing, which is the substance of the verifier's item.

### Auto-fixed Issues

None. One planning note: the no-write test snapshots both knowledge tables by full row content and the activity_log by count (not by rows), which is sufficient to detect any added row.

## Known Stubs

None.

## Unverified in the worktree

No Pest, migration or PHPStan run (project rule). Verified here: `php -l` on all three files, Pint `--test` passes, `scripts/check-sensitive.sh` clean, lefthook hooks (sensitive-content, gitleaks) passed on both commits, grep acceptance lines (no `->sensitive` in the tool, `CreateRetrospective::class` once, no `retrospective_not_available` in lang/cs/mcp.php, 16 top-level tests in PageRetrospectiveToolsTest). Post-merge, in DDEV: Pest on PageRetrospectiveToolsTest, CreateRetrospectiveTest, McpServerTest and the Audit suite, then the full gate, `ddev composer stan`, `ddev composer lint`.

## Self-Check: PASSED

- app/Mcp/Tools/Knowledge/OpenRetrospectiveTool.php, tests/Feature/Mcp/PageRetrospectiveToolsTest.php, tests/Audit/McpCanaryAuditTest.php exist and are committed
- commits eb421a75 and 2d6292d1 are on the branch
