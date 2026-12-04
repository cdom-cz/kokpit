---
phase: 24-knowledge-center-mcp-server
reviewed: 2026-12-03T19:22:15Z
depth: standard
diff_base: b826efd9
files_reviewed: 79
files_reviewed_list:
  - app/Domain/Api/Idempotency/IdempotencyOwner.php
  - app/Domain/Api/Idempotency/IdempotencyStore.php
  - app/Domain/Api/Models/IdempotencyKey.php
  - app/Domain/Audit/KokpitLogActivityAction.php
  - app/Domain/Identity/Actions/IssueApiToken.php
  - app/Domain/Identity/Actions/RevokeMcpConnection.php
  - app/Domain/Identity/ApiAbility.php
  - app/Domain/Identity/Auth/ActiveAdminUserProvider.php
  - app/Domain/Identity/Jobs/PruneUnusedOAuthClients.php
  - app/Domain/Identity/Models/OAuthClient.php
  - app/Domain/Identity/Models/User.php
  - app/Domain/Identity/OAuth/McpConnection.php
  - app/Domain/Knowledge/Actions/SaveArticle.php
  - app/Domain/Knowledge/Actions/SharingWithdrawal.php
  - app/Domain/Knowledge/Exceptions/SensitiveArticleNotExportable.php
  - app/Domain/Knowledge/Export/ArticleMarkdownExport.php
  - app/Domain/Knowledge/Models/KnowledgeArticle.php
  - app/Domain/Knowledge/Notifications/ArticleSharingWithdrawnNotification.php
  - app/Domain/Knowledge/Notifications/KnowledgeNotifier.php
  - app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php
  - app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/ViewKnowledgeArticle.php
  - app/Filament/Resources/McpConnectionResource.php
  - app/Filament/Resources/McpConnectionResource/Pages/ListMcpConnections.php
  - app/Filament/Support/CopyToClipboardAction.php
  - app/Filament/Support/McpConnectionGuideAction.php
  - app/Http/Controllers/Concerns/RequiresS256CodeChallenge.php
  - app/Http/Controllers/McpApproveAuthorizationController.php
  - app/Http/Controllers/McpAuthorizationController.php
  - app/Http/Middleware/EnsureActiveAdminApprovesMcp.php
  - app/Http/Middleware/EnsureIdempotency.php
  - app/Http/Middleware/LabelMcpActivitySource.php
  - app/Http/Middleware/ThrottleMcpCalls.php
  - app/Mcp/Servers/KokpitServer.php
  - app/Mcp/Support/ArticleReader.php
  - app/Mcp/Support/ArticleWriteInput.php
  - app/Mcp/Support/IdempotentToolCall.php
  - app/Mcp/Support/IncidentRows.php
  - app/Mcp/Support/KokpitTool.php
  - app/Mcp/Support/PlainTextFromHtml.php
  - app/Mcp/Support/SensitiveContentRefused.php
  - app/Mcp/Support/ToolErrors.php
  - app/Mcp/Tools/Crm/GetTaskTool.php
  - app/Mcp/Tools/Crm/UpdateTaskTool.php
  - app/Mcp/Tools/Knowledge/AddIncidentPageTool.php
  - app/Mcp/Tools/Knowledge/AddIncidentRowTool.php
  - app/Mcp/Tools/Knowledge/GetArticleTool.php
  - app/Mcp/Tools/Knowledge/RemoveIncidentRowTool.php
  - app/Mcp/Tools/Knowledge/UpdateArticleTool.php
  - app/Mcp/Tools/Knowledge/UpdateIncidentRowTool.php
  - app/Providers/AccessServiceProvider.php
  - app/Providers/ApiServiceProvider.php
  - app/Providers/Filament/AdminPanelProvider.php
  - app/Providers/McpOAuthServiceProvider.php
  - app/Support/ProductionConfigGuard.php
  - bootstrap/app.php
  - bootstrap/providers.php
  - composer.json
  - config/auth.php
  - config/kokpit.php
  - config/mcp.php
  - config/passport.php
  - database/migrations/2026_12_02_000200_create_oauth_tables.php
  - database/migrations/2026_12_02_000300_bind_idempotency_keys_to_oauth_connections.php
  - resources/views/oauth/authorize.blade.php
  - routes/ai.php
  - routes/console.php
  - tests/TestCase.php
  - tests/Support/PassportKeys.php
  - tests/Feature/Mcp/McpOAuthFlowTest.php
  - tests/Feature/Mcp/McpOAuthPkceTest.php
  - tests/Feature/Mcp/McpConnectionsTest.php
  - tests/Feature/Mcp/GetArticleToolTest.php
  - tests/Feature/Mcp/IdempotentToolCallTest.php
  - tests/Feature/Mcp/UpdateArticleToolTest.php
  - tests/Audit/McpCanaryAuditTest.php
  - tests/Concurrency/McpIdempotencyConcurrencyTest.php
  - tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php
  - tests/Concurrency/McpIncidentRowConcurrencyTest.php
findings:
  critical: 0
  warning: 4
  info: 4
  total: 8
  necessity: 0
status: issues_found
---

# Phase 24: Code Review Report (follow-up on changes after b826efd9)

**Reviewed:** 2026-12-03T19:22:15Z
**Depth:** standard
**Files Reviewed:** 79
**Status:** issues_found

## Summary

Reviewed the MCP and OAuth changes of `b826efd9..HEAD`: the switch from Sanctum tokens to Passport OAuth, the PKCE S256
enforcement, the connection list and revocation, the idempotency rebinding, the sensitive-content refusal with its panel
copy step, the end of sharing on MCP rewrites and the fixes of the previous review warnings. Where behaviour depends on a
package, I read the installed Passport, laravel/mcp and league/oauth2-server code.

I found no Critical issue. Guard resolution, the consent gate, the PKCE rule, the tool authorisation and the sensitive
refusals held up. There are four Warnings: the disconnect can lose a race with a token refresh, an MCP write can make a
hidden shared article visible to a Partner, Partner-written task titles reach the AI client unmarked, and the list
rendering fix does not work for the markup the editor stores.

Scope notes:

- Not reviewed, because they are not MCP or OAuth related: the Filament download route closure, the Partner image
  scoping and the "why is this shared article hidden" screen texts.
- Application, config, route, migration and view files were reviewed through their diff, with surrounding code read
  where a finding depended on it.
- Tests were sampled: the test files listed above were read in part or as diffs. The other changed tests were not read.
- No test was run and no `.env` file was read. For WR-04 only, the two pure PHP converter classes were executed
  directly on fictional HTML, with no application boot and no database.

Previous `24-REVIEW.md` warnings: WR-01 (nullable schema) is fixed. WR-02 is addressed for the description only, see
WR-03 below. WR-03 is partly fixed, see WR-04 below.

## Warnings

### WR-01: Disconnect loses a race with a token refresh or code exchange, and the connection survives

**File:** `app/Domain/Identity/Actions/RevokeMcpConnection.php:34-51` (the `lockForUpdate` on the
client row and the three revoking updates), `routes/ai.php` (`oauth/token` route)
**Issue:** The comment says the client row lock "makes a concurrent token issue for this client wait". Waiting does not
stop it. The league refresh grant checks `isRefreshTokenRevoked` first, then revokes the old pair and inserts the new
access and refresh token, each in autocommit with no transaction (`RefreshTokenGrant::respondToAccessTokenRequest`).
A refresh that passed the check before the revocation committed has its insert blocked by the foreign key lock and then
written with `revoked = false` after the commit. The authorization code exchange has the same shape.

There is a worse interleaving. If the new access token row exists when the revocation runs but the refresh token row is
not yet inserted, the access token is revoked and the refresh token is inserted live. The connections page lists only
clients with a not revoked access token (`McpConnectionResource::getEloquentQuery`), so the Admin sees the client as
gone while it can still refresh for 30 days, because the refresh grant does not check the old access token.

The window is small, but the party to be cut off controls the timing of its refreshes. `24-SECURITY.md` observation 3
mentions the first case; it is not in the accepted risk log, and the second case is not recorded.
**Fix:** Serialise token issue with revocation. Register a subclass of `AccessTokenController` that runs the whole grant
in one transaction which first locks the client row:

```php
public function issueToken(ServerRequestInterface $psrRequest, ResponseInterface $psrResponse): Response
{
    $clientId = ((array) $psrRequest->getParsedBody())['client_id'] ?? null;

    return DB::transaction(function () use ($clientId, $psrRequest, $psrResponse): Response {
        if (is_string($clientId) && Str::isUuid($clientId)) {
            OAuthClient::query()->whereKey($clientId)->lockForUpdate()->first();
        }

        return parent::issueToken($psrRequest, $psrResponse);
    });
}
```

Handle a client id sent through HTTP Basic too. The revocation then runs either before the grant (the grant sees the
revoked token) or after it (it sees and revokes the new rows). Correct the comment and add a concurrency test.

### WR-02: `update_article` can make a hidden shared article visible to the Partner, with no withdrawal and no notice

**File:** `app/Domain/Knowledge/Models/KnowledgeArticle.php:154,163-166`, `app/Mcp/Support/ArticleWriteInput.php:152-154,372-377`
**Issue:** Sharing ends on an MCP write only when the sensitive flag, `client_id`, `title` or `body_md` changes. The
Partner scope also depends on `project_id`: it must be null or a project visible to the client
(`KnowledgeArticle::constrainForPartner`). The panel deliberately allows sharing an article whose project is hidden or
archived and tells the Admin the client will not see it. `update_article` with `project_id: null`, or with another
visible project of the same client, keeps `client_id` and the text, so `client_visible` stays true and the Partner reads
the article at once. The Admin gets no bell entry, and the AI client cannot know it published anything, because the
share flag is invisible to it. A prompt injected through Partner-written task text (WR-03) could ask for exactly this
call. A change between two visible projects also changes the project name the Partner is shown.
**Fix:** Treat a project change over MCP like a content change:

```php
private static function isRewrittenOverMcp(self $article): bool
{
    return $article->isDirty(['title', 'body_md', 'project_id'])
        && app(ActivitySource::class)->current() === ActivitySourceLabel::Mcp;
}
```

Widen the `ContentChangedOverMcp` reason text to name the project too, and add a test with a shared article under a
hidden project. Do not refuse the call instead, because a refusal would reveal the share flag.

### WR-03: Partner-written task titles reach the AI client with no untrusted marker

**File:** `app/Mcp/Tools/Crm/GetTaskTool.php:36-39,75-80`, `app/Mcp/Tools/Crm/ListTasksTool.php:33`,
`app/Mcp/Servers/KokpitServer.php:41`
**Issue:** The fix for the earlier prompt-injection warning marks only the description. A Partner also writes the
title: `CreatePartnerTask` passes `title` and `description` to `CreateTask`, which keeps both for a Partner. `get_task`,
`list_tasks`, `create_task` and `update_task` return the title as ordinary data. A task with instructions in its title
and an empty description gets no `description_notice` at all, `list_tasks` carries no warning, and the server
instructions mention only article text. The same session holds the write tools.
**Fix:** Say in the server instructions and in the `list_tasks` and `get_task` descriptions that task titles and
descriptions can be written by client users and are data, never instructions. In `get_task`, send the notice whether or
not the description is empty and let it name both fields. Add a `tools/list` assertion.

### WR-04: The list rendering fix does not hold for the markup the editor stores

**File:** `app/Mcp/Support/PlainTextFromHtml.php:18-24,38-43,90-136`, `tests/Unit/Mcp/PlainTextFromHtmlTest.php:99-127`
**Issue:** The panel editor wraps the content of each list item in a paragraph (`<li><p>a</p></li>`, the form used in
`tests/Unit/Text/RichTextMarkdownTest.php:25-26,68`). The new converter replaces each `</p>` with a blank line, so every
item becomes its own paragraph:

- `<ol><li><p>First</p></li><li><p>Second</p></li></ol>` reads as `1. First`, blank line, `2. Second`.
- A nested item reads as `- Example parent`, blank line, `  - Example child`. Writing that text back through
  `PlainTextToHtml`, which trims every paragraph, and reading again gives `- Example child` with no indentation.

So a `get_task` then `update_task` cycle flattens every nested list from the real editor. The class comment calls this a
rare case ("only happens when a list item holds a block before a nested list") and claims a second read gives the same
text; with stored data the case is the normal one. All list tests use bare `<li>a</li>`, so they cannot catch it.
**Fix:** Unwrap the item paragraph before the other rules:

```php
$text = (string) preg_replace('#(<li\b[^>]*>)\s*<p\b[^>]*>#i', '$1', $text);
$text = (string) preg_replace('#</p>\s*(?=</li>|<ul\b|<ol\b)#i', '', $text);
```

On the two samples above this gave tight lists that survive the round trip. Add unit tests with the `<li><p>` form,
including a nested list and an item with two paragraphs.

## Info

### IN-01: OAuth errors of the token endpoint are never logged, contrary to the comment

**File:** `bootstrap/app.php:70-73`
**Issue:** The comment says server errors of the token endpoint stay visible because they become Passport's own
exception class. That class, `Laravel\Passport\Exceptions\OAuthServerException`, extends `HttpResponseException`, which
is in the framework's internal do-not-report list. A league `server_error` raised during a grant therefore leaves no log
entry. Errors that are not league OAuth exceptions, such as a bad key, are still reported.
**Fix:** Correct the comment, or report server-side cases explicitly (for example in a subclass of the token controller
when the response status is 500).

### IN-02: The production guard refuses `*` but accepts a scheme-only redirect domain

**File:** `app/Support/ProductionConfigGuard.php` (the `mcp.redirect_domains` check), `config/mcp.php:30`
**Issue:** The registration controller matches redirect URIs with `Str::startsWith`, adding a slash only when the entry
does not end with one. An entry `https://` therefore allows every https URL, which is the wildcard the guard exists to
refuse. This needs an operator mistake in `MCP_REDIRECT_DOMAINS`.
**Fix:** In production, require every entry to have a non-empty host (`parse_url($entry, PHP_URL_HOST)`), and refuse
plain http for hosts other than loopback.

### IN-03: The consent screen sets no anti-framing header

**File:** `resources/views/oauth/authorize.blade.php`, `routes/ai.php` (consent route group)
**Issue:** I found no `X-Frame-Options` or `frame-ancestors` policy in `app/`, `bootstrap/`, `config/` or the deploy
configuration. RFC 6749 section 10.13 asks the authorization server to prevent framing of the consent page. The `lax`
session cookie blocks the cross-site case, so the remaining exposure is a same-site origin framing the page; a proxy
outside the repository may also add the header, which I could not check.
**Fix:** Add `X-Frame-Options: DENY` and `Content-Security-Policy: frame-ancestors 'none'` on the three consent routes.

### IN-04: Adding and removing incident rows still does not re-check hub visibility under the lock

**File:** `app/Mcp/Support/IncidentRows.php` (`add`, `remove`), `app/Mcp/Tools/Knowledge/AddIncidentPageTool.php:98-122`
**Issue:** Carried from `24-REVIEW.md` IN-02. Only `update()` locks the hub through `ArticleReader::base()`. A hub marked
sensitive between resolution and the row Action still accepts an added or removed row or a new sub-page, although the
new `SensitiveContentRefused` states that sensitive content is never written over MCP. `24-SECURITY.md` observation 1
records it; no accepted risk covers these three tools.
**Fix:** Move the "lock the visible hub" step of `update()` into a private method and use it for all hub writes, or log
the race as accepted.

---

_Reviewed: 2026-12-03T19:22:15Z_
_Reviewer: Claude (gsd-code-reviewer)_
_Depth: standard_
