---
phase: 23-client-sharing-and-ai-export
plan: 07
subsystem: knowledge-ai-export
tags: [laravel, filament, yaml, front-matter, clipboard, pest]

requires:
  - phase: 23-01
    provides: the export ability of KnowledgeArticlePolicy (false for every Partner, the Admin through before())
  - phase: 23-02
    provides: the Czech copy under knowledge.export.*
  - phase: 23-03
    provides: ArticleScreens header actions and the position of the share actions
provides:
  - "ArticleMarkdownExport::handle(User, string): the one composer of the canonical AI export (YAML front matter, then the stored body byte for byte)"
  - "SensitiveArticleNotExportable (extends AuthorizationException): the refusal of a sensitive article for the Admin"
  - "ArticleScreens::copyMarkdownForAiAction(): the read-only preview modal with a clipboard button, on the four knowledge view screens"
  - "symfony/yaml under require in composer.json (lock unchanged apart from the content hash)"
affects: [23-08, 23-10]

actuals:
  tokens: 36000
  tasks: 3
  commits: 4
plan_head_before: 818e6d942f818ec04f1e3881904aa93496288481
plan_head_after: ac73b0e5ad813fc344b367853f8f94c4f3e5b93a

tech-stack:
  added: []
  patterns:
    - "an export composer that authorises through a policy ability and answers every non-Admin with ModelNotFoundException before it reads the sensitivity, so a 403 exception is reachable by the Admin only"
    - "front matter by Symfony Yaml::dump($map, 2, 2) with no flags, so no free text can break out or become a block scalar"
    - "a fill closure that turns a refusal into a notification plus Halt, so the modal never opens with content"

key-files:
  created:
    - app/Domain/Knowledge/Export/ArticleMarkdownExport.php
    - app/Domain/Knowledge/Exceptions/SensitiveArticleNotExportable.php
    - tests/Feature/Knowledge/ArticleMarkdownExportTest.php
    - tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php
  modified:
    - composer.json
    - composer.lock
    - app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
    - app/Filament/Resources/KnowledgeArticleResource/Pages/ViewKnowledgeArticle.php
    - app/Filament/Resources/RetrospectiveResource/Pages/ViewRetrospective.php

key-decisions:
  - "No new decision: R-23-07-1 to R-23-07-6 and PD-23-3, PD-23-5, PD-23-6, PD-23-7, PD-23-11, PD-23-16, PD-23-17 were applied as written"

requirements-completed: [AI-01, AI-02, SEC-04]

status: complete
completed: 2026-11-29
commits: 4
---

# Phase 23 Plan 07: Canonical AI export and Copy as Markdown for AI Summary

**One domain class composes the canonical export of any non-sensitive article (YAML front matter in a fixed key order, then the stored body unchanged), and a gray header action Kopírovat jako Markdown pro AI on the four knowledge view screens shows exactly that text in a read-only preview with a clipboard button.**

## Accomplishments

- `ArticleMarkdownExport::handle()` (R-23-07-3): a non-UUID id and a missing row are `ModelNotFoundException`; the `export` ability is checked before the sensitivity, so a Partner, a Partner without a client and a user without a role are always answered not found and never meet the 403 of `SensitiveArticleNotExportable`, which only the Admin can reach. The article is read once with `withTrashed()` (an archived article exports), the client, project and parent are read with `withTrashed()`, tags are the knowledge-type names sorted with `SORT_STRING`, the folder is the segment list from `FolderTree`, times are ISO-8601 with offset (`edited_at` in UTC, `occurred_at` in the stored zone, with a UTC fallback for an unknown zone). The front matter is `Yaml::dump($metadata, 2, 2)` with no flags. No flag, id (other than `article_id`), search column or URL is read into the text.
- `copyMarkdownForAiAction()` (R-23-07-4): modal copied from the task copy modal; visible for the Admin on a knowledge article, disabled with the tooltip for a sensitive one (so it cannot be mounted and the export never reaches the page or the component), the fill aborts 404 for every non-Admin and turns `SensitiveArticleNotExportable` into the danger notification Export není možný plus `Halt`.
- Positions (R-23-07-5): general article edit, share, stop sharing, copy, archive, restore; incident hub edit, details, copy, archive, restore (inherited splice); sub-page inherits the general order; retrospective edit, copy, archive, restore.
- `symfony/yaml` moved from `require-dev` to `require` by hand; `composer update --lock --no-install --no-scripts --no-interaction` rewrote only the content hash (diff against the phase base: 0 changed lines other than `content-hash`); `composer validate --no-check-publish` is valid.

## Task Commits

1. Task 1 (tracer): `ea928233` feat(knowledge): copy a general article as Markdown with a YAML header for AI
2. Task 2: `5288ca7d` test(knowledge): prove the grammar and the refusals of the AI export
3. Task 3: `ac73b0e5` feat(knowledge): offer the AI copy action on every knowledge view screen

## Deviations from Plan

### Auto-fixed Issues

**1. [Test design] The behavior "an incident hub without an affected system has no affected_system key" is not tested**
- **Found during:** Task 2
- **Issue:** the database CHECK `knowledge_articles_incident_columns_check` makes `affected_system` NOT NULL (and non-blank) for every incident, so no such hub can be stored.
- **Fix:** the exporter still leaves the key out for a null or blank value (defence in depth), but no test creates the impossible row.
- **Files modified:** tests/Feature/Knowledge/ArticleMarkdownExportTest.php
- **Commit:** 5288ca7d

**2. [Test design] The race case calls the action's mount directly instead of mounting through the page**
- **Found during:** Task 3
- **Issue:** Livewire re-reads the page record on each request, so an article marked sensitive after the render is already disabled on the next request and the mount is silently ignored (the same effect 23-03 documented for the share actions). The notification path covers only the window inside one request.
- **Fix:** the test keeps a stale instance read before the change, resolves `copyMarkdownForAiAction()->livewire($page->instance())->record($stale)` and calls `mount()` with a real `Schema`, expecting `Halt` and the notification. The page-level case (sensitive from the start) asserts the disabled state, no mounted action and no `article_id:` line in the page.
- **Files modified:** tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php
- **Commit:** ac73b0e5

**3. [Test design] The tooltip is asserted on the action, not in the page HTML**
- Filament renders the tooltip text inside an Alpine/JSON attribute where diacritics are escaped, so a plain `assertSee` would be brittle. The test reads `getTooltip()` of the resolved action with the record set (null for a non-sensitive article).

No change to the exporter was needed after the tests were written; the Task 2 hostile-value list (the plan's list: `---`, `key: value`, `- item`, `*anchor`, `&ref`, `!tag`, `#comment`, `yes`, `null`, `~`, quotes, `{a: b}`, `[1, 2]`, U+0085, U+2028, U+2029, no-break space, tab, U+0001, Czech pangram) was additionally round-tripped with Symfony Yaml (main checkout vendor, no DB) together with number-like, date-like, block-indicator and backslash values: `Yaml::parse(Yaml::dump(...))` returned the input for all of them (title, list item and client name positions).

## Verification Status

Per the project rule (worktree, shared database) no Pest run, migration or PHPStan run happened in the worktree (no `vendor/` there). Done in the worktree: `php -l` on every touched PHP file, Pint (the main checkout's binary on the worktree files, passed), `composer validate --no-check-publish`, the lock-diff guard (0 non-hash lines), the plan's grep acceptance checks (`final class ArticleMarkdownExport` 1, `Yaml::dump(` 1, `extends AuthorizationException` 1, `public static function copyMarkdownForAiAction` 1, `ArticleMarkdownExport::class` 1 in ArticleScreens, `copyMarkdownForAiAction()` 1 in ViewKnowledgeArticle and in ViewRetrospective, `DUMP_MULTI_LINE_LITERAL_BLOCK` 0, `Str::isUuid` 1, the `denies('export'` line before the `throw new SensitiveArticleNotExportable` line, `withTrashed()` 4, `^it(` 12 in the export test, `knowledge.export.disabled_tooltip` 1, `abort_unless(static::canAccess(), 404)` 1), `scripts/check-sensitive.sh` and the lefthook hook (sensitive-content, gitleaks) on every commit.

To run after the wave 3 merge on the HEAD branch in DDEV, one process at a time, never `--parallel`:

`ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/ArticleMarkdownExportTest.php tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php tests/Feature/Knowledge/IncidentScreensTest.php tests/Feature/Knowledge/IncidentPagesTest.php tests/Feature/Knowledge/RetrospectiveScreensTest.php tests/Feature/Knowledge/ShareActionScreenTest.php tests/Arch/KnowledgeSeamTest.php`, then `ddev composer check-licenses`, then `ddev composer install` is not needed (the lock lists symfony/yaml under `packages` already; vendor/ is unchanged).

If `composer.lock` conflicts with another wave 3 plan at merge: the only line this plan changes is `content-hash`; after resolving, run `ddev composer update --lock --no-install --no-scripts --no-interaction` once to regenerate it.

Points worth watching in that run (assumptions I could not execute): `Schema::make($page->instance())` plus `$action->mount(['schema' => ..., 'form' => ...])` in the race and 404 cases; `getModalSubmitAction()` returning null for `modalSubmitAction(false)`; the hub header order `edit, editDetails, copyMarkdownForAi, archive`; an incident hub with a client link in the hostile-value test; folder and tag creation for every hostile name; the browser clipboard itself (human check at the end of the phase: open the modal, press Kopírovat, paste, compare; on a sensitive article the button is grey with the tooltip on hover and keyboard focus).

## Known Stubs

None.

## Threat Flags

None. The change is inside the plan's threat model (T-23-21 to T-23-24, T-23-31): the sensitive refusal, the 404 for every non-Admin and the YAML round trip are covered by tests; the composer promotion changed no locked version.

## Self-Check: PASSED

- Files exist: ArticleMarkdownExport.php, SensitiveArticleNotExportable.php, both test files and the five modified files.
- Commits `ea928233`, `5288ca7d`, `ac73b0e5` are ancestors of HEAD.
