---
phase: 23-client-sharing-and-ai-export
reviewed: 2026-12-03T13:13:49Z
depth: standard
files_reviewed: 38
files_reviewed_list:
  - app/Domain/Knowledge/Policies/KnowledgeArticlePolicy.php
  - app/Domain/Knowledge/Policies/KnowledgeArticleImagePolicy.php
  - app/Domain/Knowledge/Models/KnowledgeArticle.php
  - app/Domain/Knowledge/Models/KnowledgeArticleImage.php
  - app/Providers/AccessServiceProvider.php
  - app/Http/Controllers/KnowledgeAttachmentController.php
  - app/Domain/Knowledge/Actions/ShareArticle.php
  - app/Domain/Knowledge/Actions/StopSharingArticle.php
  - app/Domain/Knowledge/Actions/SharingWithdrawal.php
  - app/Domain/Knowledge/Actions/SaveArticle.php
  - app/Domain/Knowledge/Actions/SaveResult.php
  - app/Domain/Knowledge/Actions/RestoreVersion.php
  - app/Domain/Knowledge/Exceptions/SharingNotAllowed.php
  - app/Domain/Knowledge/Exceptions/SensitiveArticleNotExportable.php
  - app/Domain/Knowledge/Export/ArticleMarkdownExport.php
  - app/Filament/Support/SharingWithdrawalNotification.php
  - app/Filament/Support/CopyToClipboardAction.php
  - app/Filament/Resources/KnowledgeArticleResource.php
  - app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
  - app/Filament/Resources/KnowledgeArticleResource/Concerns/ManagesVersionActions.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/ViewKnowledgeArticle.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/EditKnowledgeArticle.php
  - app/Filament/Resources/RetrospectiveResource/Pages/ViewRetrospective.php
  - app/Filament/Resources/ClientResource/RelationManagers/ClientKnowledgeRelationManager.php
  - app/Filament/Resources/ProjectResource/RelationManagers/ProjectKnowledgeRelationManager.php
  - app/Filament/Partner/Resources/PartnerKnowledgeResource.php
  - app/Filament/Partner/Resources/PartnerKnowledgeResource/Pages/ListPartnerKnowledge.php
  - app/Filament/Partner/Resources/PartnerKnowledgeResource/Pages/ViewPartnerKnowledge.php
  - resources/views/filament/knowledge/article-meta.blade.php
  - resources/views/filament/knowledge/partner-meta.blade.php
  - resources/views/errors/500.blade.php
  - resources/views/errors/503.blade.php
  - resources/js/kokpit-clipboard.js
  - lang/cs/knowledge.php
  - composer.json
  - CONTRIBUTING.md
  - tests/Audit/KnowledgeCanaryAuditTest.php
  - tests/Feature/Knowledge/PartnerLoadFailureTest.php
findings:
  critical: 0
  warning: 4
  info: 4
  total: 8
  necessity: 0
status: issues_found
---

# Phase 23: Code Review Report

**Reviewed:** 2026-12-03T13:13:49Z
**Depth:** standard
**Files Reviewed:** 38
**Status:** issues_found

## Summary

I reviewed the sharing switch, the automatic withdrawal, the Partner scope, policies and screens, the image
route, the AI export and the copy button, in their current state (including the places where Phase 24 now
calls into them).

I found no way for a Partner to read an unshared, sensitive, archived, non-general or foreign article. The
findings are gaps around that core: what the Admin is told when sharing, what stays reachable after content is
removed from a shared article, what the MCP write path does to a shared article, and one export case where the
panel is more permissive than MCP.

Limits of this review:

- No tests or migrations were run (a suite was running in the background). The only code executed was a
  throwaway YAML round-trip probe of the Symfony dumper with hostile strings; every value round-tripped.
- Of the test files, only the two listed above were read (`PartnerLoadFailureTest.php` in part). The other
  phase test files were at most searched for skipped or focused tests and test names, so they are not listed
  as reviewed and their assertion quality is not vouched for.
- `ManagesVersionActions.php` was reviewed for the restore and withdrawal path only, `CONTRIBUTING.md`,
  `composer.json` and `lang/cs/knowledge.php` for the Phase 23 additions only.

## Warnings

### WR-01: Sharing reports success although the Partner cannot see the article

**File:** `app/Domain/Knowledge/Actions/ShareArticle.php:38-44`, `app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php:434-477`

**Issue:** `canBeShared()` checks the kind, the client link, the sensitive flag and archiving. The Partner scope
(`KnowledgeArticle::constrainForPartner()`) additionally requires the linked project to be visible to the
Partner and the client not to be archived. `projects.client_visible` defaults to `false`, so an article linked
to an ordinary project is a likely case. The Admin then sees a confirmation saying the Partner of that client
will read the article as it is now, a success notification, the badge "shared with client" and the list icon,
while the Partner sees nothing. Nothing in the panel explains why. The reverse is also silent: turning the
project visible later publishes the article with no further hint. Hiding the article is correct (D-09); the
wrong statement to the Admin is the defect. The restore confirmation ("the Partner will see it again at once")
is wrong in the same case.

**Fix:** Keep the eligibility rule, but compute why a shared article is currently invisible (project hidden or
archived, client archived) and say so in the share dialog, the restore dialog and the badge.

```php
public static function hiddenReason(KnowledgeArticle $article): ?string
{
    if (Client::query()->whereKey($article->client_id)->doesntExist()) {
        return 'client_archived';
    }

    if ($article->project_id !== null
        && Project::query()->whereKey($article->project_id)->where('client_visible', true)->doesntExist()) {
        return 'project_hidden';
    }

    return null;
}
```

### WR-02: A Partner can still fetch images that were removed or redacted from a shared article

**File:** `app/Domain/Knowledge/Models/KnowledgeArticleImage.php:61-64`, `app/Http/Controllers/KnowledgeAttachmentController.php:75-81`

**Issue:** The image scope admits every image bound to a visible article, whether or not the current body still
names it. A Partner who has seen the article keeps working access to an image after the Admin removes it from
the body: an image named by an earlier version is never pruned, so access lasts as long as the sharing does.
After `RedactVersion` the image reference is dropped, but the image stays bound and is served until the cleanup
deletes it (about 7 to 8 days, see `PruneImages`). The Admin's natural expectation after editing or redacting a
shared article is that the client no longer has the old screenshot. The Partner needs the image address from
an earlier read, which limits the severity. This follows the wording of D-11 ("may open the owning article"),
so confirm the intent with the owner; D-06 promises the Partner the current body only.

**Fix:** For Partners, also require a reference from the current version. Use plain subqueries, because the
version and reference models are closed to Partners.

```php
$image = $this->getTable();

$query
    ->whereIn($this->qualifyColumn('article_id'), KnowledgeArticle::query()->select('knowledge_articles.id'))
    ->whereExists(static fn ($sub) => $sub->selectRaw('1')
        ->from('knowledge_article_version_images as r')
        ->join('knowledge_article_versions as v', 'v.id', '=', 'r.version_id')
        ->join('knowledge_articles as a', static fn ($join) => $join
            ->on('a.id', '=', 'v.article_id')
            ->on('a.version_no', '=', 'v.version_no'))
        ->whereColumn('r.image_id', "{$image}.id"));
```

Add a test for "removed from the body, still 404 for the Partner, still 200 for the Admin".

### WR-03: MCP writes to a shared article reach the client at once, and a withdrawal over MCP is silent

**File:** `app/Mcp/Tools/Knowledge/UpdateArticleTool.php:68-108`

**Issue:** `update_article` treats a shared article like any other. Two consequences:

1. A title or body written by an AI client is visible to the Partner immediately, with no Admin review. The
   tool never says the article is shared, so neither the AI client nor the person driving it can tell that the
   text is going to a client. Article text is declared untrusted for this server, so an injected instruction
   could plausibly lead the AI to put internal text into a shared article.
2. `mark_sensitive` or a changed `client_id` ends the sharing through the model hook, but the tool drops
   `$result->withdrawn`. No notification is created and the answer carries no hint. D-04 says the Admin sees
   that sharing was withdrawn and why; only the two panel paths do this.

Phase 24 D-11 keeps the share flag invisible to MCP. I found no decision in the Phase 24 context that accepts
publication of AI-written text to a client.

**Fix:** Owner decision. Options: refuse title and body changes of a shared article over MCP (pointing to the
panel), or end the sharing on any MCP content write so the Admin re-shares after reading. In either case record
a persistent (database) notification for the Admin when `$result->withdrawn !== null`.

### WR-04: The panel exports a sub-page of a sensitive incident, which MCP refuses

**File:** `app/Domain/Knowledge/Export/ArticleMarkdownExport.php:68-76`, `app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php:546-550`

**Issue:** Both the exporter and the disabled state of the action look only at the article's own `sensitive`
flag. A sub-page does not inherit the flag of its hub (nothing in `SaveArticle` propagates it). So when an
incident hub is marked sensitive, "Copy as Markdown for AI" on its sub-pages stays enabled and the export
carries the sensitive incident's analysis plus its `incident: INC-nnnn` reference. `App\Mcp\Support\ArticleReader`
(lines 31-42) hides exactly these sub-pages, with the stated reason that neither a sensitive hub's id nor its
reference may leave through a sub-page. The two AI export surfaces disagree about what sensitive covers
(SEC-04). D-15 says "every non-sensitive article", so the owner should confirm which rule is meant.

**Fix:** Put the rule in the exporter, the single source of truth, and use the same predicate for the disabled
state.

```php
$hubSensitive = $article->kind === ArticleKind::IncidentPage && $article->parent?->sensitive === true;

if ($article->sensitive || $hubSensitive) {
    throw new SensitiveArticleNotExportable;
}
```

## Info

### IN-01: The database backstop is weaker than the sharing rules

**File:** `app/Domain/Knowledge/Models/KnowledgeArticle.php:140-151`, `database/migrations/2026_11_25_000100_create_knowledge_articles_table.php:93`

**Issue:** "A client change ends the sharing" exists only in the `saving` hook. A query-builder update skips it,
and an instance loaded before the article was shared has a false original `client_visible`, so saving a new
`client_id` through it would carry the sharing over to the new client. I found no current writer that does
either (`SaveArticle` re-reads under a lock), so this is latent. Separately, the CHECK
`client_visible_kind_check` still allows a shared `incident`, while D-02 allows general articles only. The
project guidance asks for constraints enforced in the database.

**Fix:** In a new migration, add a `BEFORE UPDATE` trigger that clears `client_visible` when `client_id`
changes, and tighten the CHECK to `NOT client_visible OR kind = 'general'`.

### IN-02: The view policies answer for the signed-in user, not for the user passed to the Gate

**File:** `app/Domain/Knowledge/Policies/KnowledgeArticlePolicy.php:30-36`, `app/Domain/Knowledge/Policies/KnowledgeArticleImagePolicy.php:26-31`

**Issue:** Both `view` methods re-ask a scoped query, and `PartnerScope` reads `Auth::user()`. With an Admin
signed in or in a system run, `Gate::forUser($partner)->allows('view', $article)` returns true for an unshared
or sensitive article of the Partner's client (and for any image of any article, in the image policy). The
current caller passes the signed-in user, so nothing is exposed today. A future recipient filter or job would
over-grant.

**Fix:** Deny when `$user` is not the signed-in user, or apply `constrainForPartner()` explicitly for
`$user->client_id`.

### IN-03: Sharing is not bound to the content the Admin was looking at

**File:** `app/Domain/Knowledge/Actions/ShareArticle.php:51-70`

**Issue:** The locked row is checked for eligibility only. If the title or body changed between the render of
the screen and the confirmation (another tab, or now an MCP write), the Admin shares text they have not seen.

**Fix:** Pass the rendered `version_no` and `redaction_no` and refuse a mismatch, as `SaveArticle` does.

### IN-04: The app-wide error pages carry one generic wording and are duplicated

**File:** `resources/views/errors/500.blade.php:1-36`, `resources/views/errors/503.blade.php:1-35`

**Issue:** The views override 500 and 503 for the whole application, but are specified and keyed as the Partner
load-failure state (`knowledge.partner.load_failed.*`). A planned maintenance 503 tells every visitor that a
fault occurred and to inform the administrator, and the Admin gets the same advice. The two files are identical
apart from the leading comment.

**Fix:** Move the markup into one shared view included by both, move the strings to a neutral translation key,
and give 503 its own "temporarily unavailable" text.

---

_Reviewed: 2026-12-03T13:13:49Z_
_Reviewer: Claude (gsd-code-reviewer)_
_Depth: standard_
