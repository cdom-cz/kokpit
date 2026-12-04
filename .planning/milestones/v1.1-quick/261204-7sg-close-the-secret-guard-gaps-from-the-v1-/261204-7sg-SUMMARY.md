---
phase: 261204-7sg-close-the-secret-guard-gaps-from-the-v1-
plan: 261204-7sg
subsystem: knowledge
tags: [secret-guard, incidents, knowledge, mcp, security]
status: complete
requires:
  - IncidentEntryGuard and SecretScanner (Phase 21, Phase 18)
provides:
  - "FieldSecretGuard::assertClean(field, texts): any finding is a field error naming rule and line"
  - ArticleKindColumns::guardedTexts()
  - EntryGuardCallouts trait (guard UI for any Livewire component with Filament actions)
  - Secret scan of affected_system, follow-up task title and description, folder names and new knowledge tag names
affects:
  - SaveArticle, UpdateIncidentDetails, CreateTaskFromFollowUp, CreateFolder, RenameFolder, CreateKnowledgeTag
  - ViewIncident, IncidentFollowUpsRelationManager, UpdateArticleTool
key-files:
  created:
    - app/Domain/Knowledge/Actions/FieldSecretGuard.php
    - app/Filament/Resources/IncidentResource/Concerns/EntryGuardCallouts.php
    - tests/Feature/Knowledge/SecretGuardGapsTest.php
    - tests/Feature/Mcp/SecretGuardGapsToolsTest.php
  modified:
    - app/Domain/Knowledge/Actions/ArticleKindColumns.php
    - app/Domain/Knowledge/Actions/SaveArticle.php
    - app/Domain/Knowledge/Actions/CreateKnowledgeTag.php
    - app/Domain/Knowledge/Actions/CreateFolder.php
    - app/Domain/Knowledge/Actions/RenameFolder.php
    - app/Domain/Knowledge/Actions/UpdateIncidentDetails.php
    - app/Domain/Knowledge/Actions/CreateTaskFromFollowUp.php
    - app/Filament/Resources/IncidentResource/Concerns/GuardsEntrySecrets.php
    - app/Filament/Resources/IncidentResource/Pages/ViewIncident.php
    - app/Filament/Resources/IncidentResource/RelationManagers/IncidentFollowUpsRelationManager.php
    - app/Mcp/Tools/Knowledge/UpdateArticleTool.php
    - lang/cs/knowledge.php
    - tests/Feature/Knowledge/KnowledgeLangTest.php
key-decisions:
  - "PD-A: any finding in affected_system on incident create refuses, Ambiguous included, on panel and MCP"
  - "PD-B: any finding in a folder name or a new knowledge tag name refuses; existing tags are attached unscanned"
  - "PD-C: an acknowledged follow-up finding marks the incident hub sensitive and writes one secret_acknowledged row on the hub"
requirements-completed: [SEC-01, SEC-02, SEC-03, INC-01, INC-05, ORG-01, ORG-03, MCP-03, MCP-04]
duration: 10min
completed: 2026-12-04
commits: 3
plan_head_before: c9c622f0aed28700b6d35adbef49cdf2b9904ea9
plan_head_after: 1f00dc055a2b98f6e3604d71b6cc49ef759e2960
actuals:
  tokens: 23217
  tasks: 3
  commits: 3
---

# Quick task 261204-7sg: Close the secret guard gaps from the v1.1 audit Summary

The three unscanned write paths of the v1.1 milestone audit (incident affected system, follow-up to task, folder and tag names) now go through the secret scanner on the panel and over MCP. **Not yet proven by tests:** no Pest, PHPStan or DB-backed command ran in the worktree (see "Verification").

## Tasks

| Task | Commit | What it does |
| ---- | ------ | ------------ |
| 1 | `01fbd730` | `FieldSecretGuard` and `ArticleKindColumns::guardedTexts()`; `SaveArticle::createOfKind` scans affected_system before the body guard and the INC number allocation, with no acknowledgment |
| 2 | `55c27a3a` | Folder create and rename, `create_tag`, and every article save that would create a new knowledge tag refuse any finding |
| 3 | `1f00dc05` | Changed affected_system (details dialog, `update_article`) and follow-up task texts go through `IncidentEntryGuard`; guard UI extracted to `EntryGuardCallouts`; `update_article` passes `acknowledge: false` |

## Decisions

- **PD-A, affected_system on create:** any finding refuses, Ambiguous included, on the panel and over MCP. The create screen's only acknowledgment (save anyway) is bound to the hash of the body, so reusing it would acknowledge a finding the Admin never saw. An Ambiguous value can be acknowledged in the details dialog after the incident exists.
- **PD-B, folder and tag names:** any finding refuses, Ambiguous included. No name dialog offers acknowledgment and nothing can carry a sensitive mark. Only names that would create a new knowledge tag are scanned; an existing tag (matched case-insensitively, as `syncKnowledgeTags` attaches) stays attachable. No panel page, Action or MCP tool renames a knowledge tag.
- **PD-C, follow-up to task:** an acknowledged Ambiguous finding marks the incident hub sensitive and writes one `secret_acknowledged` row on the hub (rules, entry, entry_id, task_id). The task has no sensitive flag.

## Out of scope

- The second suggestion of 21-REVIEW WR-03 (refuse or confirm a sensitive hub into a client-visible project).
- The CRM MCP task tools.
- MCP tool description wording.
- Any migration (none was needed).
- Rescanning values stored before this change: existing affected_system values, folder names and tag names are left as they are.

## Verification

Run in the worktree, all passed:

- The grep and awk gates of the three verify blocks.
- `php -l` on the changed files.
- `scripts/check-sensitive.sh` on the changed files and on each staged diff; lefthook (sensitive-content, gitleaks) ran on every commit.
- `pint --test` on the changed files, using the main checkout's Pint binary (the worktree has no `vendor/`).
- A throwaway script outside the repository ran the pure-PHP `SecretScanner` over the fictional sample strings; each sample was flagged or clean as the tests expect.

**Not run (must run on the HEAD branch after the merge):**

- All Pest tests, including the two new files. None of the new tests has ever executed.
- PHPStan (`ddev exec composer stan`).
- The tracer feedback gate after Task 1 could only re-run the static gates; the end-to-end slice is unproven until the post-merge run.

Post-merge commands:

1. The three POST-MERGE commands of the plan's tasks, in order.
2. `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency,Audit` (never `--parallel`).
3. `ddev exec composer stan` and `ddev exec composer lint`.

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 3 - Blocking] Pinned the two new language keys in KnowledgeLangTest**
- **Found during:** Task 3
- **Issue:** `KnowledgeLangTest` pins the exact set of keys under `incident_entries`, so the two new field labels the plan requires would have failed "pins every Phase 21 knowledge string and no more".
- **Fix:** added `knowledge.incident_entries.fields.affected_system` and `.description` to `phase21KnowledgeCopy()`.
- **Files modified:** `tests/Feature/Knowledge/KnowledgeLangTest.php` (not in the plan's file list)
- **Commit:** `1f00dc05`

### Minor adjustments

- The MCP `update_article` tests send `base_version` and `base_redaction_no`, the tool's real argument names (the plan wrote "version, redaction_no").
- One sentence of the `CreateKnowledgeTag` docblock was reworded: "unguarded" there meant the advisory lock and would now read as "not scanned" (commit `55c27a3a`).
- The plan commit ledger file was not written into the git directory; `plan_head_before` is the base commit given to this agent and verified at start.
- STATE.md, ROADMAP.md and the windows ledger were not touched, as instructed for this quick task. No docs artifact is committed.

## Known Stubs

None.

## Self-Check: PASSED

- The four created files exist in the worktree.
- Commits `01fbd730`, `55c27a3a` and `1f00dc05` are in `c9c622f0..HEAD`.
- This check covers presence only, not test results.

## Post-merge verification and owner decision (HEAD branch)

The "not yet proven" notes above describe the worktree state and are superseded by this section.

- Full suite after the merge: 10707 passed, 3 skipped. The two dialog assertions in `SecretGuardGapsTest` were corrected first (test-only).
- Owner decision 2026-12-04: PD-A and PD-B stay; PD-C is narrowed. For a client-visible project the follow-up task refuses every finding and offers no acknowledgment (commit `80524b45`). Other projects keep PD-C.
- After `80524b45`: Arch, Knowledge and Mcp tests 1941 passed; PHPStan and Pint clean. The full suite was not rerun after this commit.
