---
phase: 261202-sgz-add-mcp-connection-setup-guide-modal-on-
plan: 261202-sgz
subsystem: api-tokens
tags: [mcp, filament, modal, clipboard]
status: complete
requires:
  - the /mcp endpoint and its ability gate (Phase 24)
  - CopyToClipboardAction and kokpit-clipboard.js
provides:
  - MCP connection guide modal on the API token screen
  - ApiAbility::mcp()
affects: [api-tokens screen]
tech-stack:
  added: []
  patterns:
    - one Section per copyable snippet, so each copy button finds its own textarea
key-files:
  created:
    - app/Filament/Support/McpConnectionGuideAction.php
    - tests/Feature/Api/McpConnectionGuideTest.php
  modified:
    - app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php
    - app/Domain/Identity/ApiAbility.php
    - lang/cs/kokpit.php
decisions:
  - The server address is url('mcp') at runtime; the snippets carry only a placeholder or an environment variable, never a token
  - Limits are read from config at render time; the listed abilities are guarded against the /mcp ability gate by a test
requirements-completed: [MCP-01]
metrics:
  duration: about 6 min
  completed: 2026-12-02
actuals:
  tokens: 7236
  tasks: 3
  commits: 3
commits: 3
plan_head_before: adb743316963e11d04a884c9a7a63769d7afde8e
plan_head_after: f65d459e234b194702e6aa090d1d36daf2a4179c
---

# Quick Task 261202-sgz: MCP connection guide modal Summary

A gray "Připojení přes MCP" header button on the API token screen opens a close-only Czech modal with the runtime MCP URL, a Claude Code command, a `.mcp.json` config, the access rules, the MCP abilities, the per-token limits and the error answers.

## Tasks

| Task | Name | Commit |
| ---- | ---- | ------ |
| 1 | Header button and close-only modal with the runtime URL | f9c940b4 |
| 2 | Claude Code command and JSON config with their copy buttons | f34ae417 |
| 3 | Access, abilities, limits and error facts; `ApiAbility::mcp()` | f65d459e |

## Verification

Run in the worktree:

- `php -l` on every touched PHP file: passed.
- `pint --test` (binary of the main checkout) on the touched files: passed.
- `scripts/check-sensitive.sh` on the touched files and the lefthook pre-commit hook (sensitive content, gitleaks) on all three commits: clean.
- The grep gates of the plan: hold.
- `git diff --stat` against the base lists only the five planned files; `routes/ai.php` is untouched.

Not run (the worktree has no vendor directory and no database): Pest and PHPStan. The new tests have never been executed.

Still to do after the merge, in DDEV:

- `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Api/McpConnectionGuideTest.php tests/Feature/Api/ApiTokenScreenTest.php tests/Feature/Mcp/McpServerTest.php tests/Audit/McpAccessTest.php`
- the full suite and PHPStan
- a manual look in light and dark mode, including both copy buttons

Tracer gate: the cheap checks of Task 1 were re-run and passed; its Pest check is deferred to after the merge.

## Deviations from Plan

**1. [Rule 1 - Bug] Tests force the scheme as well as the root URL**
- **Found during:** Task 1
- **Issue:** `URL::forceRootUrl('https://...')` alone is not enough: `UrlGenerator::formatRoot()` replaces the scheme with the scheme of the current request, so the expected `https` strings would depend on the environment's `APP_URL`.
- **Fix:** the helper `mcpGuideForceRoot()` also calls `URL::forceScheme('https')`.
- **Files modified:** tests/Feature/Api/McpConnectionGuideTest.php
- **Commit:** f9c940b4

**2. TDD order not observable**
- Tasks 2 and 3 are `tdd="true"`; the tests were written before or with the code, but no RED or GREEN run was possible in the worktree. Each task has one commit, as the plan describes.

**3. Command refusals by the worktree isolation guard**
- The guard refused a few compound shell commands as too complex to verify. The same steps were run as separate plain commands, and the file changes of the refused Task 3 command were made with the Edit tool. No Write or Edit call was denied.
- The branch and base assertions were therefore checked by reading the output of plain git commands.

## Notes

- No entry was added to `.planning/WINDOWS.md` for the deferred Pest run; the project rule defers it to the merged branch.
- STATE.md and ROADMAP.md were not changed; PLAN, SUMMARY and STATE are left uncommitted for the orchestrator.

## Known Stubs

None. `VAS_TOKEN` is an intentional placeholder in the command the user completes.

## Self-Check: PASSED

- Both created files exist and are part of the commits.
- Commits f9c940b4, f34ae417 and f65d459e are on the worktree branch.
