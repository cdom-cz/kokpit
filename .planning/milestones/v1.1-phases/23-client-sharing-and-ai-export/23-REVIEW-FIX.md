---
phase: 23-client-sharing-and-ai-export
fixed_at: 2026-12-03T15:34:12Z
review_path: .planning/phases/23-client-sharing-and-ai-export/23-REVIEW.md
iteration: 1
findings_in_scope: 4
fixed: 3
skipped: 1
status: partial
---

# Phase 23: Code Review Fix Report

**Fixed at:** 2026-12-03T15:34:12Z
**Source review:** .planning/phases/23-client-sharing-and-ai-export/23-REVIEW.md
**Iteration:** 1

**Summary:**

- Findings in scope: 4
- Fixed: 3
- Skipped: 1

The three commits are on `feature/CERP-11` (fast-forward, not pushed).

## Fixed Issues

### WR-01: Sharing reports success although the Partner cannot see the article

**Status:** fixed: requires human verification
**Files modified:** `app/Domain/Knowledge/Actions/SharingHiddenReason.php` (new),
`app/Filament/Resources/KnowledgeArticleResource.php`,
`app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php`,
`app/Filament/Resources/KnowledgeArticleResource/Concerns/ManagesVersionActions.php`,
`resources/views/filament/knowledge/article-meta.blade.php`, `lang/cs/knowledge.php`,
`tests/Feature/Knowledge/KnowledgeLangTest.php`, `tests/Feature/Knowledge/SharingHiddenReasonTest.php` (new)
**Commit:** c0a5440b
**Applied fix:** Sharing stays allowed. The share dialog, the shared badge, the version restore confirmation and the
restore-from-archive confirmation say why the Partner cannot see the article (client archived, linked project
archived, or linked project not visible to the client). The owner decision names the version restore confirmation and
the review quotes the restore-from-archive text, so both are covered. The list column tooltip and the success toast
after sharing are unchanged.

### WR-02: A Partner can still fetch images that were removed or redacted from a shared article

**Status:** fixed: requires human verification
**Files modified:** `app/Domain/Knowledge/Models/KnowledgeArticleImage.php`,
`app/Http/Controllers/KnowledgeAttachmentController.php`,
`.planning/phases/23-client-sharing-and-ai-export/23-CONTEXT.md`, `tests/Support/KnowledgeFixtures.php`,
`tests/Isolation/SharedKnowledgeVisibilityTest.php`, `tests/Feature/Knowledge/KnowledgeAttachmentRouteTest.php`,
`tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php`, `tests/Audit/PartnerActionsTest.php`
**Commit:** e02bd2dc
**Applied fix:** The Partner image scope also requires a reference from the current version of the visible article.
The Admin is unchanged. An amendment note was added under D-11. Existing Partner tests now create the reference with
the new `KnowledgeFixtures::shownImage()`. A browser may still keep its private copy for up to five minutes.

### WR-03: MCP writes to a shared article reach the client at once, and a withdrawal over MCP is silent

**Status:** fixed: requires human verification
**Files modified:** `app/Domain/Knowledge/Models/KnowledgeArticle.php`,
`app/Domain/Knowledge/Actions/SaveArticle.php`, `app/Domain/Knowledge/Actions/SharingWithdrawal.php`,
`app/Domain/Knowledge/Notifications/ArticleSharingWithdrawnNotification.php` (new),
`app/Domain/Knowledge/Notifications/KnowledgeNotifier.php` (new), `app/Mcp/Tools/Knowledge/UpdateArticleTool.php`
(docblock only), `lang/cs/knowledge.php`, `tests/Feature/Knowledge/KnowledgeLangTest.php`,
`tests/Feature/Mcp/UpdateArticleToolTest.php`, `tests/Support/ChannelMatrix.php`
**Commit:** 3364408d
**Applied fix:** The model hook ends the sharing when the title or the body changes while an MCP request runs
(recognised by `ActivitySource`, not by a tool argument). `SaveArticle` sends every active Admin a persistent database
notification for any withdrawal caused by an MCP write (content change, sensitive mark, client change). The MCP answer
is unchanged and panel writes keep the sharing.

Notes for the owner:

- `update_article` is the only current MCP tool that can rewrite a shared article. The other write tools create new
  articles or change incident rows, and neither can be shared.
- The detection relies on the `/mcp` route middleware. A query-builder update skips model hooks (the latent gap of
  IN-01).
- The existing test that expected a body-only MCP update to keep the sharing was replaced.
- The new notification class is declared in `tests/Support/ChannelMatrix.php` with the audience `admin`. That matrix
  is owner-confirmed, so the new row needs a look.
- D-11 received an amendment note as requested. No amendment was added for the WR-03 decision (it narrows D-06 for
  MCP writes), because none was asked for.

## Skipped Issues

### WR-04: The panel exports a sub-page of a sensitive incident, which MCP refuses

**File:** `app/Domain/Knowledge/Export/ArticleMarkdownExport.php:68-76`
**Reason:** superseded by an owner decision, handled in a separate quick task. The export and MCP sensitive handling
were not changed.
**Original issue:** The exporter and the disabled state of the action look only at the article's own `sensitive` flag,
while `ArticleReader` hides sub-pages of a sensitive hub from MCP.

Info findings (IN-01 to IN-04) are outside the `critical_warning` scope.

## Verification

- In the isolated worktree, before each commit: `php -l`, `pint --test` on the changed PHP files, the sensitive-content
  check and gitleaks through the pre-commit hook.
- In the main checkout, after the fast-forward, on the host (not DDEV): PHPStan on the changed application code with no
  errors; the `Arch` and `Unit` suites, 1416 passed.
- Not run: the `Feature`, `Isolation`, `Concurrency` and `Audit` suites, which need the database. None of the new or
  updated tests for the three findings has been executed.
- Not checked: the new dialogs, badge and bell notification were not viewed in a browser.
- No migrations are needed.

---

_Fixed: 2026-12-03T15:34:12Z_
_Fixer: Claude (gsd-code-fixer)_
_Iteration: 1_

## Follow-up (quick task 261203-n0y, 2026-12-03)

- WR-04 was closed by quick task 261203-n0y under the owner decision: sensitive content, including a sub-page of a
  sensitive incident, is copied by the Admin only after a confirmed warning, and MCP explains the refusal (commits
  87001629a0428caaf6e3c97c5c27cd9391c9ecc6, fd437c22, c80377f7).
- The tests of the WR-01 to WR-03 commits ran afterwards in DDEV: 852 passed. Full suite at c80377f7: 10669 passed,
  3 skipped, 0 failed. This supersedes the "Not run" line above. The manual UI checks are still open.
