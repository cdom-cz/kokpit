# Phase 23: Client Sharing and AI Export - Research

**Researched:** 2026-11-29
**Domain:** Fail-closed Partner read access to a model that was deny-all until now (Laravel policy plus global scope, Filament v5 Partner resource, authorised image route), a locked-row share switch with automatic withdrawal, and a deterministic YAML-front-matter Markdown export behind a Filament copy modal.
**Confidence:** HIGH for everything that rests on code read this session (scope, policy, route, test harness, action lifecycle); MEDIUM for the YAML dumper details and Livewire hydration details (not executed this session, each has a proof test listed).

<user_constraints>
## User Constraints (from CONTEXT.md)

### Locked Decisions

**Sharing switch (SHARE-01, SEC-04)**
- **D-01:** The switch is a header action on the article view screen ("Share with client" / "Stop sharing"), Admin only, with a confirmation dialog. It is not part of the edit form and does not go through `SaveArticle`, so it never creates a version and never touches the stale check or the secret guard. It writes `client_visible` and one activity-log row (metadata only).
- **D-02:** The action is offered only for a general article (`ArticleKind` general) that is linked to a client, not sensitive and not archived. It is never offered for incidents, sub-pages or retrospectives, or for an article without a client link.
- **D-03:** The confirmation dialog states that the Partner of that client will read the article as it is now and after every later edit, with no approval step, and that its images are shown too.
- **D-04:** Sharing is withdrawn automatically, in the same transaction, whenever the article stops qualifying: it is marked sensitive, its client link is removed or changed, or its kind changes. Sharing never carries over to another client. The Admin sees a notification that sharing was withdrawn and why. The DB CHECK stays as the backstop.
- **D-05:** An archived shared article is invisible to the Partner (soft delete). The flag stays set, so a restore makes it shared again. This is accepted and documented in the restore confirmation text.

**Partner reading (SHARE-02, SHARE-03, SHARE-04)**
- **D-06:** The Partner sees the current body at once after every Admin edit. No published-version concept, no new column.
- **D-07:** A separate "Znalosti" item in the Partner navigation, next to projects, tasks and invoices, always present, with an empty state when nothing is shared. The list is flat and read-only: title, project, date of last change, ordered by change date newest first, with a title filter only. No folders, tags, kind, versions, search or edit actions. The Phase 22 search page stays Admin only.
- **D-08:** The detail screen shows the title, the rendered body (same `KnowledgeMarkdown` renderer), the project and the change date. No version information, no breadcrumb into folders.
- **D-09:** An article linked to a project is visible to the Partner only while that project is visible to them. The filter reuses the Partner scope of `Project` (own client, `client_visible`, client not archived), so the two cannot diverge. When the project is not visible the article is hidden entirely: not in the list, and its URL returns 404.
- **D-10:** Partner access to knowledge is a single scope: `KnowledgeArticle` implements `constrainForPartner` for shared articles only (client match, `client_visible`, general kind, not sensitive, not archived, project rule). Every Partner screen, route and image read goes through it. Policies stay fail-closed for every other ability.
- **D-11:** Images of a shared article are served to the Partner through the existing authorised route `/knowledge/attachments/{uuid}` (Phase 20 D-10, D-14). The authorisation widens to "the viewer may open the owning article", which for a Partner means the article is visible by D-10. No new route. The security headers and no-bucket-URL rules of Phase 20 stay unchanged. An image of an unshared, sensitive or foreign article gives the Partner the same 404 as an unknown uuid.

**AI export format (AI-01)**
- **D-12:** One class composes the canonical export from the article and is the single source of truth. The Copy action, the tests and every future surface use that output. Key order is fixed and the output is deterministic for a given article state.
- **D-13:** The export is a YAML front matter block followed by the original Markdown body, byte for byte unchanged (including `kokpit-attachment:<uuid>` image references; no URLs and no binary data are ever exported).
- **D-14:** Front matter carries content metadata with names instead of UUIDs: title, kind, folder path, tags, client name, project name, last-change time, version number and article id. For an incident also its number, severity, status, occurrence time with its zone and the affected system; for a sub-page the page type and the incident number; for a retrospective the project. The `sensitive` flag, the share flag, internal relation ids and the search columns are never exported. All scalar values are quoted or escaped so a title can never break out of the YAML.
- **D-15:** The export applies to every non-sensitive article of every kind (general, incident hub, sub-page, retrospective), Admin only. Structured incident rows (causes, timeline, actions, follow-ups) and the retrospective time overview are not merged into the body; only the Markdown body is exported.

**Copy as Markdown for AI (AI-02, SEC-04)**
- **D-16:** The action follows the task detail pattern (`ViewTask::copyMarkdownAction`): a header action on the article view screen opens a modal with a read-only preview of the export and a copy button. The text is built on the server when the modal fills, and the fill re-checks access (`/livewire/update` is public). There is no new HTTP route and no file download in this phase. The same action appears on the view screens of incidents, sub-pages and retrospectives.
- **D-17:** For a sensitive article the action stays visible but disabled, with a tooltip explaining that sensitive articles are left out of AI exports. **This deliberately amends success criterion 5 of ROADMAP.md** ("offers no ... action"): the criterion is read as "cannot be run". The export class refuses a sensitive article (403 semantics, a dedicated exception), so a forged Livewire call is refused too. The sensitive article's body never appears in the page HTML or the modal state.
- **D-18:** A Partner or guest never reaches the export: the action and class are Admin only and declared in the Partner permission matrix. A request that targets a missing article returns 404; for a Partner everything is 404 (existence is not revealed).

**Partner audit (SHARE-04)**
- **D-19:** The Partner audit gains knowledge canaries for every visibility state: shared, unshared, sensitive, incident, sub-page, retrospective, archived, another client's article, an article linked to an invisible project, and an image of each. Each canary is checked on every screen, route, search, image and Livewire component, plus the matrix declarations for every new page, action and component in the same pull request.

### Claude's Discretion
- Table-free implementation details: names of the Action, scope and exporter classes, the Czech wording, icons and tooltip texts, the YAML escaping helper, how the Partner resource is registered with `#[AccessRule]`, the exact empty-state copy, and the notification wording for automatic withdrawal.
- How the withdrawal in D-04 is hooked (inside the existing Actions that change client link, kind or sensitive, versus a model event), as long as it is one transaction and covered by a test.

### Deferred Ideas (OUT OF SCOPE)
- Download of the export as a `.md` file and a dedicated export route (possible base for later integrations).
- A published-version model for sharing (Partner sees a frozen version until re-shared).
- Notifying the client when an article is shared.
- Partner search or filtering beyond the title filter.
</user_constraints>

<phase_requirements>
## Phase Requirements

| ID | Description | Research Support |
|----|-------------|------------------|
| SHARE-01 | Admin shares a general article with its client through a switch (only for an article linked to a client; confirmation dialog) | Locked-row `ShareArticle` / `StopSharingArticle` Actions outside `SaveArticle`; `client_visible` is already in `#[LoggedAttributes]` so the activity row is automatic; eligibility = DB CHECKs plus an explicit recheck on the locked row (Architecture Pattern 2, Pitfalls 4 and 7). |
| SHARE-02 | Partner sees only shared articles of the own client, read-only, flat list without folders, tags or versions | `KnowledgeArticle::constrainForPartner` (single scope) + `KnowledgeArticlePolicy` + `PartnerKnowledgeResource` modelled on `PartnerProjectResource` (Patterns 1 and 3). |
| SHARE-03 | An article linked to a project is visible only when the project is visible to the client too | Scope reuses `Project::query()` inside `whereIn`, the pattern `Task::constrainForPartner` already uses (Pattern 1). |
| SHARE-04 | Partner never sees sensitive articles, incidents, retrospectives, version history or another client's data (proven by the Partner audit) | Canary registry, `PartnerMatrix`, `RouteWalkTest`, `PartnerActionsTest` extensions listed in the Validation Architecture; the list of existing tests that currently encode "Partner is denied everything" and must change is in Pitfall 1. |
| SEC-04 | A sensitive article cannot be shared and is excluded from exports | DB CHECK `knowledge_articles_client_visible_sensitive_check` + Action recheck + scope `sensitive = false`; exporter throws a dedicated exception for a sensitive article (Patterns 2 and 4). |
| AI-01 | Every article has a canonical AI-readable export (YAML front matter plus the original Markdown) | One `ArticleMarkdownExport` class, `symfony/yaml` dumper for the front matter, body appended unchanged (Pattern 4, Pitfall 9). |
| AI-02 | A Copy as Markdown for AI action exists | Header action copied from `ViewTask::copyMarkdownAction`, defined once in the `ArticleScreens` trait and added to four view pages (Pattern 5). |
</phase_requirements>

## Project Constraints (from CLAUDE.md)

Directives from `.claude/CLAUDE.md` and the user's global instructions that bind this phase (same authority as locked decisions):

- **Public AGPL repository, fictional data only.** No client names, prices, real e-mail addresses, company IDs other than `12345678`, hostnames, tokens or personal absolute paths in code, tests, fixtures, docs, `.planning/` or commit messages. Use `example.com`, `/Users/example/`, runtime-assembled fakes. Run `scripts/check-sensitive.sh` before every commit; never bypass the lefthook hook (`--no-verify`, `LEFTHOOK=0`).
- **Worktrees, tests and migrations.** Write code and tests in worktrees; run only cheap checks there. Do not run migrations from a worktree. After the merge into the HEAD branch, run the full suite in DDEV the way CI does: `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency`. Do not use `pest --parallel`. **This phase needs no migration** (see Summary).
- **Tests run in DDEV** (`ddev exec`; the host has no DB). The Audit suite is separate (`composer partner-audit` = `vendor/bin/pest --testsuite=Audit`) and is excluded from `composer test` [VERIFIED: composer.json scripts].
- **Security.** Partner must never see another client's data, measured time, rates or finance; enforced by Policies and global query scopes, not UI hiding. Every new screen, route, action and Livewire component is declared in `PartnerMatrix` (and `RouteRules` where relevant) in the same pull request.
- **Data integrity.** UUID v7 keys; FKs, unique and partial indexes and CHECK constraints in the database. This phase adds no table.
- **License.** AGPL-3.0, all dependencies AGPL-compatible, no paid or closed packages (`composer check-licenses` is part of `composer ci`).
- **Language.** Everything under `.planning/` in English; all Czech UI text in `lang/cs/*.php` (new keys `sharing`, `export`, `partner` in `lang/cs/knowledge.php` per the UI-SPEC).
- **GSD workflow.** File edits go through a GSD command.
- **Commit messages** follow the user's Conventional Commits prompt (English, imperative, lowercase description, no `Refs:` footer unless the branch has an issue key).

## Summary

The database side is already done and stricter than CONTEXT.md says. `knowledge_articles` carries `client_visible` with four CHECKs: needs a client, never with `sensitive`, and (Phase 21) `knowledge_articles_client_visible_general_check` limits it to kind `general`; the kind itself is frozen by a trigger (`KP001`). No migration is needed. The work is therefore entirely application-side: replace the deny-all seam of `KnowledgeArticle` (and, for images, `KnowledgeArticleImage`) with one client-bound scope, give them real policies, add a Partner resource, widen the image route, add two locked-row Actions, hook the automatic withdrawal, and add the export class and its copy action.

Three things in CONTEXT.md/UI-SPEC need a decision before planning because the code contradicts them. (1) **D-04's "its kind changes" can never happen**: the kind is frozen by the database trigger `knowledge_articles_kind_frozen`, so the third withdrawal cause, its copy row ("Kind changed") and the "edit helper under kind select" have no code path and no kind select exists; drop them and say so in the plan. (2) **"No new Composer dependency" is slightly off**: `symfony/yaml` is locked (v8.1.11) but sits in `require-dev`; using it for the export means moving it to `require`. It is not a new package, MIT, already in `composer.lock`. (3) **The UI-SPEC asks for `Audience::AdminOnly` on the exporter class**, but `#[AccessRule]` is a declaration for Filament panel classes (resources, pages, widgets, relation managers) enforced by `AccessRules`; a domain class cannot carry one meaningfully. The mechanism that works is a policy ability `export` (plus `share`) on the article, declared in `PartnerMatrix::partnerAbilities()` as false for a Partner in every record state, and the exporter authorising through `Gate`.

The risk is not the feature, it is the blast radius of un-denying a model. Every existing test that pins "a Partner reads zero knowledge rows / is refused on the image route / has no Znalosti entry" encodes the old seam and must change in the same plans that change the seam (Pitfall 1 lists them). The second structural risk is that Eloquent's `withTrashed()` (used by the image controller) and Livewire's model rehydration both bypass the global scopes: the Partner scope must therefore carry `deleted_at IS NULL` itself, and the policy `view` must re-run the scope.

**Primary recommendation:** Build one shared-article scope on `KnowledgeArticle` (client, flag, kind, sensitive, `deleted_at`, project via scoped `Project::query()`), make `KnowledgeArticleImage` follow it through `whereIn(article_id, KnowledgeArticle::query()...)`, make both policies re-query through the scope, put sharing and export behind `share` and `export` abilities that are false for every Partner, and land each new surface together with its `PartnerMatrix`, canary and route-walk rows.

## Architectural Responsibility Map

| Capability | Primary Tier | Secondary Tier | Rationale |
|------------|-------------|----------------|-----------|
| Which articles a Partner may read | Database / Storage (global scope SQL) | API / Backend (policy `view` re-check) | Project rule: enforced by scopes and policies, not UI hiding. The scope is the single source; the policy re-asks the scope. |
| Sharing switch and withdrawal | API / Backend (Action in one transaction, row lock) | Database (CHECK constraints as backstop) | Must be atomic with sensitive/client changes; the DB refuses the forbidden combinations anyway. |
| Image serving to a Partner | API / Backend (existing authorised controller) | Database (image scope follows article scope) | Bytes never leave through a bucket URL; authorisation is the owning article. |
| Partner Znalosti list and detail | Frontend Server (Filament resource, Livewire, SSR) | API / Backend (resource query = scoped model) | Server-rendered; the screen adds no filter of its own in Blade. |
| AI export composition | API / Backend (one domain class) | — | Single source of truth, authorised with `Gate`, never in a view or JavaScript. |
| Copy to clipboard | Browser / Client (Alpine handler of the existing pattern) | Frontend Server (fills the modal state) | The browser only copies the string the server built. |
| Navigation entry, empty states | Frontend Server (Filament resource registration) | — | Presence follows `canAccess()`. |
| Partner 5xx error state | Frontend Server (Laravel error view) | — | App-wide mechanism, see Pitfall 11. |

## Standard Stack

### Core
| Library | Version | Purpose | Why Standard |
|---------|---------|---------|--------------|
| laravel/framework | v13.43.0 | Policies, global scopes, Gate, transactions | Already the application framework [VERIFIED: composer.lock] |
| filament/filament | v5.12.0 | Partner resource, header actions, confirmation modals, tables | Already the panel; UI-SPEC fixes it [VERIFIED: composer.lock] |
| livewire/livewire | v4.4.9 | Action state (`mountedActions`), `/livewire/update` | Transitive of Filament [VERIFIED: composer.lock] |
| league/commonmark (via `KnowledgeMarkdown`) | 2.10.7 | Body rendering on the Partner detail | Reuse the one renderer, never a second one [VERIFIED: composer.lock] |
| symfony/yaml | v8.1.11 | YAML front matter dump (and round-trip parse in tests) | Do not hand-roll YAML escaping; MIT [VERIFIED: composer.lock]. **Currently `require-dev`; must move to `require`** [VERIFIED: composer.json:59 inside `require-dev`] |
| spatie/laravel-activitylog | ^5.1 | Metadata-only activity row for `client_visible` | Already wired: `'client_visible'` is in `#[LoggedAttributes]` of `KnowledgeArticle` [VERIFIED: KnowledgeArticle.php:86-100] |

### Supporting
| Library | Version | Purpose | When to Use |
|---------|---------|---------|-------------|
| `App\Domain\Shared\Database\AccentInsensitiveSearch` | in-repo | Title filter of the Partner list | Project's one mechanism for typed search text; escapes `%`, `_` and the escape char [VERIFIED: AccentInsensitiveSearch.php] |
| `App\Domain\Shared\Database\CzechCollation` | in-repo | Title tiebreak in the Partner list order | Same ordering helper the Admin lists use (`CzechCollation::orderBy`) [VERIFIED: ArticleScreens.php use of CzechCollation::orderBy] |
| `App\Domain\Knowledge\Queries\FolderTree` | in-repo | Folder path for the export | `node($id)['path']` gives the segment names; `pathLabel()` joins them with `" / "` [VERIFIED: FolderTree.php:139-144] |
| `Tests\Support\KnowledgeFixtures`, `Canary`, `CanaryRegistry` | in-repo | Fictional rows and the Partner audit canaries | Extend, never replace |

### Alternatives Considered
| Instead of | Could Use | Tradeoff |
|------------|-----------|----------|
| `symfony/yaml` for front matter | `json_encode` per scalar (JSON strings are valid YAML double-quoted scalars) | Avoids the composer move, but `JSON_UNESCAPED_UNICODE` (needed for readable Czech) leaves U+0085/U+2028-like characters raw and `\u` escaping everything makes Czech unreadable for the AI; a hand-written post-pass is exactly the hand-rolling to avoid. |
| Image scope following the article scope | Keep `KnowledgeArticleImage` deny-all and read it inside `runAsSystem()` after authorising the article | Fewer matrix rows, but puts a system-run escape inside a general query class (`ArticleImages::forBody`) where any caller passing an unauthorised article id would leak. The scope approach is fail-closed by construction. |
| Withdrawal in a model `saving` hook | Withdrawal written explicitly in each `SaveArticle` branch | Hook covers every writer (including `ChangesIncidentEntries`, fixtures, future code) in one place; explicit code gives the reason for the notification more directly. Recommended: hook enforces, `SaveResult` reports (Pattern 2). |

**Installation:**
```bash
composer require symfony/yaml   # moves it from require-dev to require; run once, commit composer.json and composer.lock
```

**Version verification:** `symfony/yaml` v8.1.11, `filament/filament` v5.12.0, `laravel/framework` v13.43.0, `livewire/livewire` v4.4.9, `league/commonmark` 2.10.7, all MIT or BSD-3-Clause, read from `composer.lock` this session [VERIFIED: composer.lock]. No registry call was made; nothing new is installed.

## Package Legitimacy Audit

| Package | Registry | Age | Downloads | Source Repo | Verdict | Disposition |
|---------|----------|-----|-----------|-------------|---------|-------------|
| symfony/yaml | Packagist | long-established core Symfony component, already locked at v8.1.11 | n/a (already installed) | github.com/symfony/yaml (per `composer.lock`) | not checked by seam (see note) | Approved: already in `composer.lock`; only moves `require-dev` to `require` |

`gsd-tools query package-legitimacy check` accepts only `npm`, `pypi` and `crates` as ecosystem (usage error printed this session), so Packagist cannot be run through the seam. No package is added: `symfony/yaml` is already resolved in `composer.lock` as a dependency of the project. **Packages removed due to [SLOP] verdict:** none. **Packages flagged as suspicious [SUS]:** none. No `checkpoint:human-verify` install task is needed beyond the normal review of the `composer.json` diff.

## Architecture Patterns

### System Architecture Diagram

```
                     ADMIN (admin panel, same panel as Partner)
  article view screen (general / incident / sub-page / retrospective)
   header actions: [Upravit] [Sdílet|Ukončit sdílení] [Kopírovat jako Markdown pro AI] [Archivovat|Obnovit]
        |                         |                                   |
        | confirm modal           | modal fill (server)               |
        v                         v                                   |
  ShareArticle / StopSharing   ArticleMarkdownExport::handle(actor,id) |
   tx: lockForUpdate (scoped)    1. Gate export  (Admin only)         |
   recheck: general, client,     2. load row once; missing -> 404     |
   !sensitive, !trashed          3. sensitive -> SensitiveNotExportable (403 semantics)
   forceFill client_visible      4. front matter (fixed key order, symfony/yaml) + body_md unchanged
   model logs activity row       v
        |                       Textarea state mountedActions[0].data.markdown ---> Alpine writeText (browser)
        v
  knowledge_articles.client_visible  <--- CHECKs: needs client, never with sensitive, general only
        ^
        | withdrawal: model saving hook (existing row, was shared, now sensitive / client changed)
        | SaveArticle (4 write branches) -> SaveResult carries the withdrawal reason -> warning notification

                     PARTNER (same panel, Partner role with client)
  GET /admin/my-knowledge  --> ListPartnerKnowledge (table over KnowledgeArticle::query(), select without body)
  GET /admin/my-knowledge/{id} --> ViewPartnerKnowledge (infolist: meta view + prose view)
        |        both go through the PartnerScope global scope
        v
  KnowledgeArticle::constrainForPartner(query, clientId)
     client_id = own  AND client_visible AND kind = general AND NOT sensitive AND deleted_at IS NULL
     AND (project_id IS NULL OR project_id IN (Project::query()->select(projects.id)))   <- Project Partner scope
     [AND client row not archived]
        ^                                   ^
        | policy view re-asks the scope     | image scope: article_id IN (KnowledgeArticle::query()->select(id))
  KnowledgeArticlePolicy                  KnowledgeArticleImagePolicy
        ^
  GET /admin/knowledge/attachments/{uuid} (KnowledgeAttachmentController, unchanged route)
     viewAny -> 403 only for no-role / no-client; image lookup scoped -> 404; article lookup scoped -> 404; stream bytes
```

### Recommended Project Structure
```
app/Domain/Knowledge/
├── Actions/
│   ├── ShareArticle.php               # tx, lock, recheck, forceFill client_visible=true
│   ├── StopSharingArticle.php         # tx, lock, forceFill client_visible=false
│   ├── SharingWithdrawal.php          # enum or small class: Sensitive | ClientChanged (reason for the notification)
│   └── SaveResult.php                 # + ?SharingWithdrawal $withdrawn
├── Exceptions/
│   ├── SharingNotAllowed.php          # article no longer qualifies (dedicated exception)
│   └── SensitiveArticleNotExportable.php   # 403 semantics
├── Export/
│   └── ArticleMarkdownExport.php      # the one composer of the canonical text
├── Policies/                           # or the existing per-domain Policies folder convention
│   ├── KnowledgeArticlePolicy.php
│   └── KnowledgeArticleImagePolicy.php
app/Filament/Partner/Resources/
├── PartnerKnowledgeResource.php       # slug my-knowledge, #[AccessRule(Audience::PartnerAllowed)]
└── PartnerKnowledgeResource/Pages/{ListPartnerKnowledge,ViewPartnerKnowledge}.php
resources/views/filament/knowledge/partner-meta.blade.php    # inline styles, {{ }} only
resources/views/errors/{500,503}.blade.php                    # see Pitfall 11 (app-wide)
lang/cs/knowledge.php                                         # + sharing, export, partner keys
```

### Pattern 1: One shared-article scope, the policy and the image scope re-ask it
**What:** `KnowledgeArticle` drops `DeniesPartners` and implements `constrainForPartner` itself. Every Partner read (list, detail, image lookup, policy `view`) goes through the scope, so nothing can diverge (D-10).
**When to use:** Always for Partner reads of articles and images.
**Example:**
```php
// Source: pattern of Task::constrainForPartner (Task.php:128-131) and Project::constrainForPartner (Project.php:103-115)
public function constrainForPartner(Builder $query, string $clientId): void
{
    $table = $this->getTable();

    $query
        ->where("{$table}.client_id", $clientId)
        ->where("{$table}.client_visible", true)
        ->where("{$table}.kind", ArticleKind::General->value)
        ->where("{$table}.sensitive", false)
        // explicit: the image controller reads with withTrashed(), which removes only the SoftDeletes scope
        ->whereNull("{$table}.deleted_at")
        ->where(static fn (Builder $project) => $project
            ->whereNull("{$table}.project_id")
            ->orWhereIn("{$table}.project_id", Project::query()->select('projects.id')))
        // recommended defence in depth, same EXISTS style as Project (not required by D-10, see Open Question 2)
        ->whereExists(static fn ($sub) => $sub->selectRaw('1')
            ->from('clients')
            ->whereColumn('clients.id', "{$table}.client_id")
            ->whereNull('clients.deleted_at'));
}
```
Key points: qualify every column with the table name (the scope runs inside subqueries); the `Project::query()` subquery picks up `PartnerScope` and the `SoftDeletes` scope of `Project`, so a hidden, archived or other-client project hides the article (D-09).

Policy (the established pattern is "go through the scoped query", TaskPolicy `ownsProjectOf`):
```php
// KnowledgeArticlePolicy extends KokpitPolicy; the Admin passes in before()
public function viewAny(User $user): bool { return true; }

public function view(User $user, Model $record): bool
{
    return $record instanceof KnowledgeArticle
        && $user->client_id !== null
        && $record->client_id === $user->client_id
        && KnowledgeArticle::query()->whereKey($record->getKey())->exists();   // the one scope decides
}

public function share(User $user, Model $record): bool { return false; }   // Admin via before(); explicit for the matrix
public function export(User $user, Model $record): bool { return false; }
// create / update / delete / restore / forceDelete / replicate: inherited false from KokpitPolicy
```
Images: `KnowledgeArticleImage` also drops `DeniesPartners`:
```php
public function constrainForPartner(Builder $query, string $clientId): void
{
    $query->whereIn($this->qualifyColumn('article_id'), KnowledgeArticle::query()->select('knowledge_articles.id'));
}
```
A NULL `article_id` (pending upload) is never `IN` a subquery, so a pending image stays invisible to a Partner without a separate predicate.

### Pattern 2: Share and stop-sharing Actions on the locked row, withdrawal enforced once
**What:** Two small Actions, not `SaveArticle` (D-01). Same shape as `ArchiveArticle` (authorise, `DB::transaction`, scoped `lockForUpdate()->firstOrFail()`).
```php
// Source: shape of ArchiveArticle::handle (ArchiveArticle.php)
Gate::forUser($actor)->authorize('share', $article);

DB::transaction(function () use ($article): void {
    $locked = KnowledgeArticle::query()->whereKey($article->getKey())->lockForUpdate()->firstOrFail(); // archived => ModelNotFoundException

    if ($locked->kind !== ArticleKind::General || $locked->client_id === null || $locked->sensitive) {
        throw new SharingNotAllowed;               // screen: danger notification, nothing written
    }

    $locked->forceFill(['client_visible' => true])->save();   // not dirty when already shared: no write, no activity row
});
```
- `client_visible` is in `#[LoggedAttributes]` so the model writes the metadata-only activity row itself (D-01 "one activity-log row") [VERIFIED: KnowledgeArticle.php:86-100]. Do not write a second manual row.
- `edited_at` and `version_no` are not touched, so the Partner's "Změněno" date and the Admin ordering are unchanged by sharing.
- **Withdrawal (D-04, discretion):** recommended hook is a `saving` listener on `KnowledgeArticle` that applies only to an existing row whose original `client_visible` is true: when the new state is sensitive, or `client_id` is dirty, set `client_visible = false` (for the model event the activity row of that same save logs the flip). Restrict it to `$article->exists && $article->getOriginal('client_visible')`, otherwise every fixture that creates a shared row with `forceFill(['client_visible' => true, 'client_id' => ...])->save()` would be silently reset. The kind cannot change (trigger), so there is no kind branch; keep a defensive `kind !== general` condition only if wanted. `SaveArticle::update()` captures `$wasShared = $locked->client_visible` on the locked row and returns `SaveResult::$withdrawn` (reason `Sensitive` before `ClientChanged`, the UI-SPEC order) when `$wasShared && ! $final->client_visible`, so `EditKnowledgeArticle::getSavedNotification()` can add the persistent warning. The four write branches that can trigger it: the classification-only branch, the sensitivity-only branch, the content-changing branch and, via the acknowledged secret path, `derivedSensitive()` [VERIFIED: SaveArticle.php:206-241].
- `ChangesIncidentEntries.php:207` also sets `sensitive` true with `forceFill`; incidents can never be shared (DB CHECK), so it needs no notification, and the hook keeps it safe anyway.

### Pattern 3: Partner resource built like `PartnerProjectResource`
**What:** `PartnerKnowledgeResource` (slug `my-knowledge`, model `KnowledgeArticle`), `#[AccessRule(Audience::PartnerAllowed, ...)]`, `canAccess()` = `AccessRules::allows(self::class) && parent::canAccess() && app(PartnerContext::class)->partnerClientId() !== null` (so the Admin gets no second entry), `$isGloballySearchable = false`, `$navigationSort = 40`, `canCreate()` false, pages `index` and `view` only, no relations [VERIFIED: PartnerProjectResource.php:32-57,102-115; PartnerInvoiceResource.php sort 30].
- **List query:** `modifyQueryUsing` selects only `id, title, edited_at, project_id` (never `body_md`), eager loads `project:id,name`; order `edited_at desc`, then title (`CzechCollation::orderBy`), then `id` (titles are not unique, pagination needs a total order). Select must also let `recordUrl` resolve (`id`). Apply the select only when the table is not resolving a single record, as the Admin list does with `$isResolvingRecord` [VERIFIED: KnowledgeArticleResource.php table() modifyQueryUsing].
- **Title filter:** `Filter::make('title')` with a `TextInput` (max 200), query via `AccentInsensitiveSearch::where($query, 'knowledge_articles.title', $term)`; `FiltersLayout::AboveContent`. **`$tableFilters` is not URL-bound in Filament** (declared `public ?array $tableFilters = null;` without `#[Url]` [VERIFIED: vendor/filament/tables/src/Concerns/HasFilters.php:24]), so "bound to the query string" needs a `#[Url]` override of that property on `ListPartnerKnowledge`, or a page-level `#[Url]` string mapped into the filter state.
- **Detail:** `ViewRecord` with an infolist made of `View` components only (`filament.knowledge.partner-meta`, `Section` + `filament.knowledge.prose`). Because the infolist has components, `mount()` skips `fillForm()` [VERIFIED: ViewRecord.php:61-75], so `$data` stays empty and the record's columns are not copied into the Livewire snapshot. Keep at least one infolist component, and also override `mutateFormDataBeforeFill()` to `[]` as belt and braces. `hydrate()` re-runs `authorizeAccess()` on every Livewire request [VERIFIED: ViewRecord.php:78-81], which calls the policy `view`: that is why the policy must re-ask the scope (Livewire restores models without global scopes, see Pitfall 3).
- No header actions, no relation managers, no edit/create pages. Images through `ArticleImages::forBody($body, $articleId)` unchanged: it filters `article_id = this article`, so a reference to another article's image becomes the missing-image placeholder.

### Pattern 4: One export class, fixed key order, symfony/yaml, body untouched
```php
// Source: design for D-12..D-15; Yaml::dump signature [VERIFIED: vendor/symfony/yaml/Dumper.php dump($input, $inline, $indent, $flags)]
final class ArticleMarkdownExport
{
    public function handle(User $actor, string $articleId): string
    {
        Gate::forUser($actor)->authorize('export', KnowledgeArticle::class)   // class-level first: Partner -> 403
        // load ONE row incl. trashed (archived articles export), 404 when missing
        $article = KnowledgeArticle::query()->withTrashed()->findOrFail($articleId);
        Gate::forUser($actor)->authorize('export', $article);

        if ($article->sensitive) {
            throw new SensitiveArticleNotExportable;     // checked on the same row that supplies body_md
        }

        $front = Yaml::dump($this->metadata($article), 2, 2);   // no DUMP_MULTI_LINE_LITERAL_BLOCK flag
        return "---\n".$front."---\n\n".$article->body_md;       // body appended byte for byte
    }
}
```
- Metadata order (fixed): `title, kind, folder (list of path segments, general only), tags (knowledge tags, sorted), client, project, edited_at, version, article_id`, then per kind: incident `incident (INC-nnnn via incidentReference()), severity, status, occurred_at, occurred_timezone, affected_system`; sub-page `page_type, incident (parent hub number)`; retrospective `project`. Absent values: omit the key (except the core keys). Use machine values (`$enum->value`) for kind, severity, status and page type so the text does not change with the UI language; timestamps as ISO-8601 with offset, `edited_at` in UTC, `occurred_at` in its own zone. These formats are recommendations (A5, A6 in the Assumptions Log), not locked decisions.
- Never read or emit: `sensitive`, `client_visible`, `client_id`, `project_id`, `folder_id`, `parent_id`, `search_*`, image row data. `article_id` is the one id (D-14).
- Archived articles are exportable (read-only, like the task action); resolve the row with `withTrashed()`, which is safe because the exporter is Admin-only and authorises first.
- The body is `body_md` exactly as stored (already normalised by `SaveArticle`); do not trim, re-wrap or re-normalise.

### Pattern 5: Header actions defined once in `ArticleScreens`, added to four view pages
`ArticleScreens` already hosts `archiveAction()` / `restoreAction()` as `public static` methods using `static::actor()`, and the view pages call `static::getResource()::archiveAction()` [VERIFIED: ArticleScreens.php, ViewKnowledgeArticle.php:38-46]. Add `shareAction()`, `stopSharingAction()` and `copyMarkdownForAiAction()` there. Insert them after the Edit button and before archive/restore on every page: `ViewKnowledgeArticle::getHeaderActions()` (serves general, incident, sub-page through inheritance), `ViewIncident` already `array_splice`s its details action at index 1 (insert after it), and `ViewRetrospective::getHeaderActions()` overrides the list completely and needs the call added [VERIFIED: ViewIncident.php:115-121, ViewRetrospective.php:63-71]. Reusable pages and concerns must not name `KnowledgeArticleResource` (an Arch test pins this): use `static::getResource()`.

The copy action copies the task pattern [VERIFIED: ViewTask.php:371-414]: `modalSubmitAction(false)`, `modalWidth(Width::ThreeExtraLarge)`, `fillForm`, read-only `Textarea::make('markdown')->readOnly()->dehydrated(false)->rows(16)`, `Actions::make([Action::make(...)->alpineClickHandler('navigator.clipboard?.writeText($wire.mountedActions[0].data.markdown)...')])`. Differences:
- `->disabled(fn (Model $record) => $record->sensitive)` plus a tooltip, visible always. Filament refuses to mount a disabled action: `mountAction` unmounts and returns when `$action->isDisabled()` [VERIFIED: InteractsWithActions.php:325-328] and `callMountedAction` returns null when disabled [VERIFIED: InteractsWithActions.php:460-462]; `disabled` is evaluated on the server at mount time from the freshly rehydrated record, so a forged mount of a sensitive article does nothing.
- `fillForm` re-checks access (`abort_unless(static::getResource()::canAccess(), 403)` equivalent), calls the exporter with the current user and the record id, catches `SensitiveArticleNotExportable` (race: flag set after render), sends the danger notification and throws `Filament\Support\Exceptions\Halt`: a `Halt` raised during mount unmounts the action so no modal opens with content [VERIFIED: InteractsWithActions.php:361-364]. `ModelNotFoundException` stays a 404.

### Anti-Patterns to Avoid
- **Writing sharing through `SaveArticle`** (D-01): would create a version, hit the stale check and the secret guard.
- **A second renderer or a Blade `{!! !!}`** on the Partner screen: an Arch test forbids raw echo in `resources/views/filament/knowledge/*.blade.php` [VERIFIED: KnowledgeSeamTest.php:555-567]; use `{{ $html }}` with the `HtmlString` the renderer returns.
- **Filtering in Blade or in the page for Partner visibility:** the query is the scoped model only (UI-SPEC section C).
- **`DB::table()` or bare `withoutGlobalScopes()` in new code:** `tests/Arch/QueryEscapeHatchTest.php` has an empty allowlist [VERIFIED: QueryEscapeHatchTest.php:11-14].
- **Using the `view` ability for the export:** `view` becomes true for a Partner on a shared article; the export must use its own Admin-only ability.
- **Exposing counts** (navigation badge, "N shared" text): a count is a side channel (UI-SPEC).

## Don't Hand-Roll

| Problem | Don't Build | Use Instead | Why |
|---------|-------------|-------------|-----|
| YAML scalar escaping | a custom quote/escape function | `Symfony\Component\Yaml\Yaml::dump` (and `Yaml::parse` in the round-trip test) | Control characters, NEL/LS/PS line breaks, leading `-`, `?`, `:`, `#`, `&`, `*`, `!`, reserved words (`yes`, `null`) all need escaping; the dumper handles them (details A2). |
| LIKE escaping of the title filter | `str_replace('%', ...)` | `AccentInsensitiveSearch::where()` | Project's one mechanism, covers accents and the `%`/`_` escape [VERIFIED: AccentInsensitiveSearch.php]. |
| Partner visibility of an article's project | a copy of the Project rule in SQL | `Project::query()->select('projects.id')` inside `whereIn` | D-09 demands the two cannot diverge; the pattern already exists in `Task` and `Document`. |
| Authorisation of the image | a new route or signed URL | the existing `KnowledgeAttachmentController` | Headers, no-bucket-URL and the throttle are already tested (D-11). |
| Confirmation dialogs | custom modals | `Action::requiresConfirmation()` + `modalHeading/Description/SubmitActionLabel` | Matches the archive action. |
| Clipboard | a JS file | the `alpineClickHandler` string of `ViewTask::copyMarkdownAction` | Already tested pattern, no new script. |
| Activity row for the flag | `activity()->log(...)` | the model's `LogsAllowlistedActivity` | `client_visible` is already allowlisted; a manual row would duplicate it. |
| Date display | custom formatters | `LocalisationServiceProvider::DATE_FORMAT` (`j. n. Y`) and `FilamentTimezone::set('Europe/Prague')` already configured [VERIFIED: LocalisationServiceProvider.php:24,36-40] | Table columns pick the format up by default. |

**Key insight:** every hard part of this phase already has a project-specific mechanism (scope pattern, matrix harness, action pattern, escaping helper). The risk is in not reusing one and creating a second source of truth for visibility.

## Runtime State Inventory

Not a rename/refactor/migration phase. The only state-adjacent fact: no schema change, so no stored data migration. Existing rows have `client_visible = false` by column default [VERIFIED: 2026_11_25_000100_create_knowledge_articles_table.php `$table->boolean('client_visible')->default(false)`], so no article becomes visible to a Partner until an Admin shares it. Nothing else to inventory.

## Common Pitfalls

### Pitfall 1: Existing tests encode the old deny-all seam and break in the same plan
**What goes wrong:** Changing the model/policy turns tests red that are correct for the old behaviour.
**Why it happens:** The seam was tested as "Partner reads zero rows of everything knowledge".
**How to avoid:** Change these in the plan that changes the seam, with the replacement assertions:
- `tests/Isolation/KnowledgeVisibilityTest.php`: "registers the admin-only policy for the three knowledge models" (line 133) now holds only for versions and folders; the "denies a Partner every ability on the three knowledge models" test (line 109) must exempt `viewAny` (true) and `view` of a shared record. Its count tests stay valid because those fixtures are not shared.
- `tests/Isolation/CanaryRegistryTest.php` line ~211: "exactly the own row of a client-bound model" keys on `DeniesPartners`. `KnowledgeArticle` and `KnowledgeArticleImage` stop using it, so the fixture must make **exactly one** article and one image visible to Partner A (the general canary shared) and the other canaries (incident, sub-page, retrospective, unshared, sensitive, archived, hidden-project) stay invisible. Anything visible beyond one row per client makes `count` 2.
- `tests/Isolation/RouteWalkTest.php`: the map `walkedResourceMap()` needs a `my-knowledge` row (`partner => true`, the shared general canary id for both sides); the test "refuses the knowledge image route to Partner A ... with a 403" (line 756) becomes: own shared image 404 only because no object is stored (use a stored fake for a 200 control), foreign image 404, no trace of B.
- `tests/Isolation/KnowledgeScreensTest.php` lines 79-81 assert a Partner's navigation labels do not contain `'Znalosti'`; the Partner now has an ungrouped item with that label. Change to: no group labelled Znalosti with Admin items, no `Obecné znalosti`, and the item present.
- `tests/Feature/Knowledge/KnowledgeAttachmentRouteTest.php` line 105 "answers a Partner 403 for any image" becomes 404 for a Partner with a client (still 403 for no role and no client).
- `tests/Support/PartnerMatrix.php`: move `KnowledgeArticle` and `KnowledgeArticleImage` from `adminOnlyModels()` to `partnerAbilities()`; the three reason strings that say "client sharing arrives in Phase 23" (lines 225, 544) and `KnowledgeArticleResource`'s `#[AccessRule]` reason text need rewording.
- `tests/Audit/PartnerActionsTest.php`: its scene builder must produce `own_visible`, `own_hidden` and `foreign` states for both models.
**Warning signs:** `CanaryRegistryTest` counts of 2, or a Partner policy test still expecting `AdminOnlyPolicy`.

### Pitfall 2: `withTrashed()` skips the SoftDeletes scope, so the Partner scope must hold `deleted_at IS NULL`
**What goes wrong:** An archived shared article (D-05) stays readable through the image route, because the controller reads `KnowledgeArticle::query()->withTrashed()` to serve archived articles to the Admin (Phase 20 D-14) [VERIFIED: KnowledgeAttachmentController.php:73].
**How to avoid:** Put `whereNull("{$table}.deleted_at")` in `constrainForPartner` itself (Pattern 1). Proof test: a Partner requesting the image of an archived shared article gets 404; the Admin still gets 200.

### Pitfall 3: Livewire rehydrates models without global scopes
**What goes wrong:** A Partner holding an open detail page keeps a valid component after sharing is withdrawn; the next Livewire request hydrates `$record` straight from its key (Laravel's `newQueryForRestoration` builds the query without scopes, [ASSUMED] from framework knowledge, A3) and renders it.
**How to avoid:** `ViewRecord::hydrate()` calls `authorizeAccess()` -> policy `view` on every request [VERIFIED: ViewRecord.php:78-81]; the policy must re-run the scope (Pattern 1), which is why `view` is "ask the scoped query", not a copy of the rules. Proof test: open the detail as Partner, withdraw sharing, send a Livewire update, expect a 403/404 and no body in the response.

### Pitfall 4: Race between "mark sensitive" and "share"
**What goes wrong:** Admin A marks the article sensitive while Admin B (a second tab) confirms the share modal rendered earlier.
**How to avoid:** Both write under `lockForUpdate()` on the same row (`SaveArticle::update()` locks it, the share Action locks it); the share Action rechecks `sensitive` on the locked row and throws `SharingNotAllowed`; the CHECK `knowledge_articles_client_visible_sensitive_check` refuses the combination for any other writer [VERIFIED: 2026_11_25_000100 migration, statement `CHECK (NOT (client_visible AND sensitive))`]. A deterministic test (sequence the two calls) plus, optionally, a worker-based Concurrency test in the style of `KnowledgeSaveConcurrencyTest`.

### Pitfall 5: D-04's "kind changes" cause cannot occur
**What goes wrong:** Planning a third withdrawal branch, a notification row and an "edit helper under kind select" that can never be reached or tested; the trigger raises `KP001` on any `UPDATE OF kind` [VERIFIED: migration 2026_11_25_000100 `knowledge_articles_kind_frozen`, `ArticleKind` docblock "never changes"].
**How to avoid:** Plan only `Sensitive` and `ClientChanged` (remove covers "removed or changed"); drop the "Kind changed" copy row and the kind-select helper from the lang file; say so in the plan so the verifier does not look for them.

### Pitfall 6: List query selects columns the actions need
**What goes wrong:** The Admin list uses an explicit `select([...])` [VERIFIED: KnowledgeArticleResource.php table() `select(['id', 'kind', 'title', 'version_no', 'edited_at', 'sensitive', 'deleted_at'])`]. The new confirmation on `restoreAction()` and the archive description read `client_visible`; without it in the select the attribute is missing (null, falsy) and the shared-article wording never shows (or throws if missing attributes are made fatal in `ModelConventionsServiceProvider`).
**How to avoid:** Add `client_visible` to that select (UI-SPEC already says so) and add a test that opens the restore modal of a shared archived article from the list.

### Pitfall 7: Sharing eligibility is checked in three places that must agree
UI visibility (D-02), the Action's locked recheck, and the DB CHECKs. Make the Action the source: expose a small static `canBeShared(KnowledgeArticle): bool` used by the action's `visible()` closure and by the Action itself; do not repeat the conditions in the Filament closure.

### Pitfall 8: `ChangesIncidentEntries` and fixtures write `sensitive`/`client_id` with `forceFill`
If the withdrawal were implemented only inside `SaveArticle`, other writers could still hit the CHECK (a raw `23514` instead of a clean withdrawal). The model hook (Pattern 2) closes this; the existing writer-seam Arch test `KNOWLEDGE_SEAM_WRITERS` covers `body_md`, `version_no`, `redaction_no` only [VERIFIED: KnowledgeSeamTest.php:30-34]; add an equivalent reviewed-writers rule for `client_visible` (ShareArticle, StopSharingArticle, the model hook).

### Pitfall 9: YAML front matter must not be able to break out or alter the body
**What goes wrong:** A title like `---` or one with a newline, a client name starting with `*`, or `affected_system` free text ends the block early or injects keys.
**How to avoid:** Dump with `Yaml::dump` only (no `DUMP_MULTI_LINE_LITERAL_BLOCK`, which would emit block scalars), and assert in a test, over the hostile corpus plus Czech diacritics, that `Yaml::parse` of the extracted front matter equals the input metadata array exactly and that the text after the first `"\n---\n\n"` equals `body_md` byte for byte. The title is single-line text in practice, but `affected_system` and client/project names are free text.

### Pitfall 10: Filament table filters are not in the URL by default
UI-SPEC requires "bound to the query string"; the property has no `#[Url]` (see Pattern 3). Add it and test a reload keeps the filter.

### Pitfall 11: The Partner 5xx view is an app-wide change
`resources/views/errors/` does not exist today [VERIFIED: `ls resources/views` shows `components filament livewire mail pay pdf scribe vendor`]. Adding `errors/500.blade.php` and `503.blade.php` changes every 5xx page for Admin and Partner alike, and the Livewire error modal shows the same HTML. This satisfies the UI-SPEC ("one view covers both") but the planner should treat it as its own small task with a test that sets `app.debug` false, forces a 500 on the Partner list, and asserts the heading, the "Zkusit znovu" link and the absence of the exception message. It must show no stack trace, id or request detail (D-18).

### Pitfall 12: Image route status codes
Step 1 of the controller refuses with 403 when `viewAny` on `KnowledgeArticleImage` is denied [VERIFIED: KnowledgeAttachmentController.php:63]. After the change `viewAny` is true for a Partner with a client, the scoped image lookup returns 404 for unshared/sensitive/foreign/unknown, and the final `Gate::authorize('view', $article)` (line 77) would turn a failed policy check into 403. Change it to `abort_unless(Gate::forUser($user)->allows('view', $article), 404)` so a Partner never sees a 403 that distinguishes existence (D-11). Keep the order of checks documented in the controller docblock and the 304-only-after-authorisation rule.

## Code Examples

### Partner list table (shape)
```php
// Source: PartnerProjectResource.php table() + KnowledgeArticleResource.php modifyQueryUsing pattern
public static function table(Table $table): Table
{
    return $table
        ->modifyQueryUsing(static fn (Builder $query, bool $isResolvingRecord): Builder => $isResolvingRecord
            ? $query
            : CzechCollation::orderBy($query->select(['knowledge_articles.id', 'knowledge_articles.title', 'knowledge_articles.edited_at', 'knowledge_articles.project_id'])
                ->with('project:id,name')
                ->orderByDesc('knowledge_articles.edited_at'), 'knowledge_articles.title')->orderBy('knowledge_articles.id'))
        ->columns([
            TextColumn::make('title')->weight(FontWeight::SemiBold)->lineClamp(2)->tooltip(static fn (string $state): string => $state),
            TextColumn::make('project.name')->placeholder(__('kokpit.projects.empty_value')),
            TextColumn::make('edited_at')->date(),
        ])
        ->recordUrl(static fn (KnowledgeArticle $record): string => self::getUrl('view', ['record' => $record]));
}
```
(Column names `title`, `project.name`, `edited_at`; none matches `PartnerMatrix::FORBIDDEN_FIELD_PATTERN`.)

### Matrix declarations the plans must add (data, in `tests/Support/PartnerMatrix.php`)
```php
PartnerKnowledgeResource::class => ['admin' => false, 'partner' => true, 'reason' => 'Flat read-only list of the own client\'s shared general articles; opens only for a Partner with a client.'],

// partnerFields():
'PartnerKnowledgeResource.table' => ['title', 'project.name', 'edited_at'],
'PartnerKnowledgeResource.infolist' => [],      // View/Section components only, no Entry
'PartnerKnowledgeResource.form' => [],
'PartnerKnowledgeResource.filters' => ['title'],

// partnerAbilities(): KnowledgeArticle and KnowledgeArticleImage (class viewAny true, create false;
// records: view own_visible true, own_hidden false, foreign false; update/delete false; plus new
// RECORD_ABILITIES 'share' and 'export': false in every state)
```
`RECORD_ABILITIES` is `['view', 'update', 'delete', 'comment', 'escalate', 'clearEscalation', 'editDescription', 'attach']`; add `'share'` and `'export'` [VERIFIED: PartnerMatrix.php RECORD_ABILITIES constant].

### Controller change (image route)
```php
// Source: KnowledgeAttachmentController.php:63-78, minimal edit
abort_unless($user !== null && Gate::forUser($user)->allows('viewAny', KnowledgeArticleImage::class), 403);
abort_unless(Str::isUuid($attachment), 404);

$image = KnowledgeArticleImage::query()->whereKey(Str::lower($attachment))->first();   // scoped: Partner sees only images of visible articles
abort_if($image === null, 404);

if ($image->article_id === null) {
    abort_unless($image->uploaded_by === $user->getKey(), 404);
} else {
    $article = KnowledgeArticle::query()->withTrashed()->whereKey($image->article_id)->first();   // scoped: Partner scope carries deleted_at IS NULL
    abort_if($article === null, 404);
    abort_unless(Gate::forUser($user)->allows('view', $article), 404);   // was authorize() -> 403
}
```

## State of the Art

| Old Approach | Current Approach | When Changed | Impact |
|--------------|------------------|--------------|--------|
| Knowledge models deny-all to Partners (`DeniesPartners`, `AdminOnlyPolicy`) | Client-bound scope + policies for `KnowledgeArticle` and `KnowledgeArticleImage` only; versions, folders, redactions, version images stay deny-all | Phase 23 | Matrix and canary rows move; five existing tests change (Pitfall 1). |
| Image route: any Partner 403 | Partner 404 for everything not visible | Phase 23 (D-11) | One controller edit, one status code test change. |

**Deprecated/outdated:** The UI-SPEC "Kind changed" withdrawal row and kind-select helper (the kind is immutable); the note "no new Composer dependency" (a dev dependency is promoted).

## Assumptions Log

| # | Claim | Section | Risk if Wrong |
|---|-------|---------|---------------|
| A1 | Passing an Eloquent builder to `whereIn()` applies the other model's global scopes (PartnerScope, SoftDeletes) | Pattern 1 | Low: the same construct is already used in production code and tested (`Task::constrainForPartner` -> `Project::query()->select('projects.id')`), so this is verified in-repo, not assumed. Kept here only so the plan adds the explicit "hidden project hides article" test. |
| A2 | `Symfony\Component\Yaml\Yaml::dump` quotes or escapes NEL, LS, PS, control characters, NBSP and YAML-significant leading characters, and does not emit a bare full-line `---` for a scalar value | Pattern 4, Pitfall 9 | If wrong, a hostile value could break the front matter. Mitigation is the round-trip test over the hostile corpus (parse equals input); if it fails, quote strings explicitly before dumping. |
| A3 | Livewire/Laravel restore a model from its key without global scopes (`newQueryForRestoration`) | Pitfall 3 | If scopes were applied, the policy re-check would be redundant but harmless. The design does not depend on it being true. |
| A4 | Laravel resolves `resources/views/errors/500.blade.php` and `503.blade.php` for every HTML 5xx response | Pitfall 11 | If the file is ignored (for example Filament renders its own), the Partner load-failure copy never shows; the planner's forced-500 test reveals it. |
| A5 | Front matter uses machine values (`$enum->value`) for kind, severity, status and page type, a list of folder-path segments, and omits absent keys | Pattern 4 | Taste, not correctness. If the owner wants Czech labels, the export stops being locale-independent (D-12 "deterministic" is still satisfiable if the locale is fixed). Needs a one-line owner confirmation. |
| A6 | Timestamps in the export are ISO-8601 with offset (`edited_at` in UTC, `occurred_at` in its own zone plus `occurred_timezone`) | Pattern 4 | Taste; same as A5. |
| A7 | Adding `clients.deleted_at IS NULL` to the article scope is wanted although D-10 does not list it | Pattern 1, Open Question 2 | If the owner wants an archived client's shared articles to stay visible, remove the EXISTS; the Project rule still hides every project-linked article of an archived client. |
| A8 | A Partner without a client (and a user without a role) keep getting 403 on the image route (policy `before()` returns false), while a Partner with a client gets 404 | Pitfall 12 | Low; D-11 speaks of "the Partner" meaning one with a client. |
| A9 | No partial index is needed for the Partner list (`client_id`, `client_visible`) | Summary | A single freelancer's article table is small; an index would also force a migration run after the merge. Revisit only if a measured problem appears. |

## Open Questions (RESOLVED)

> RESOLVED 2026-11-29 by the owner: all five recommendations below are accepted as written (drop the kind-change cause, hide shared articles of an archived client, machine values with ISO-8601 in the front matter, amend ROADMAP criterion 5 to the D-17 wording, promote symfony/yaml to require).

1. **Drop the "kind changes" cause of D-04?**
   - What we know: the kind is frozen by a trigger and no UI changes it.
   - What's unclear: whether the owner wants the copy kept for a hypothetical future change.
   - Recommendation: drop it from the plans and the lang file; note the deviation in the plan's decisions section so verification does not look for it.

2. **Should an archived client hide its shared articles?**
   - What we know: `Project::constrainForPartner` checks the client EXISTS; D-10 does not list the client for articles; an archived client's Partner cannot sign in at all.
   - What's unclear: intent for an already-open session.
   - Recommendation: include the same EXISTS (A7); it costs one subquery and makes articles without a project behave like projects.

3. **Machine values versus Czech labels, and the folder as list versus joined string (A5, A6).**
   - Recommendation: machine values and a list, as in Pattern 4; ask the owner once in the discuss/plan review.

4. **ROADMAP text for success criterion 5.** D-17 amends it ("cannot be run" instead of "offers no action"). Recommendation: add a plan task that updates the ROADMAP criterion wording so verification (`gsd-verify-work`) checks the amended text.

5. **`composer.json` change.** Promote `symfony/yaml` to `require`. Recommendation: do it in the exporter plan and run `composer check-licenses` (part of `composer ci`).

## Environment Availability

| Dependency | Required By | Available | Version | Fallback |
|------------|------------|-----------|---------|----------|
| DDEV | Running Pest, PHPStan, migrations after merge | ✓ | v1.25.6, project `kokpit` | — |
| PHP (host) | Syntax checks only | ✓ | 8.6.0 (project requires ^8.5) | use `ddev exec php` |
| PostgreSQL | Feature, Isolation, Audit, Concurrency suites | ✓ via DDEV (host has none, per project note) | n/a (not probed from host) | none; tests only run in DDEV |
| `symfony/yaml` | Export front matter, round-trip tests | ✓ installed (dev) | v8.1.11 | promote to `require` |
| Node / npm | Not needed (no JS or CSS change; clipboard uses the existing Alpine handler, prose stylesheet already registered) | n/a | — | — |
| gsd package-legitimacy seam for Packagist | Package audit | ✗ (supports npm, pypi, crates only) | — | package already locked; reviewed by diff |

**Missing dependencies with no fallback:** none.
**Missing dependencies with fallback:** the Packagist legitimacy seam (not needed, nothing new is installed).

Probed this session: `php --version` and `ddev describe` on the host. Test and migration runs were deliberately not executed (worktree rule).

## Validation Architecture

### Test Framework
| Property | Value |
|----------|-------|
| Framework | Pest 5 on PHPUnit 13 with the Laravel plugin [VERIFIED: .planning/codebase/TESTING.md] |
| Config file | `phpunit.xml`, `tests/Pest.php` (suites Unit, Feature, Arch, Isolation, Audit, Concurrency) |
| Quick run command | `ddev exec vendor/bin/pest tests/Feature/Knowledge/<File>Test.php` (single file, after merge) |
| Full suite command | `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency`, plus `ddev exec vendor/bin/pest --testsuite=Audit` (Partner audit), `ddev exec vendor/bin/pint --test`, `ddev exec vendor/bin/phpstan analyse --no-progress --memory-limit=1G` |
| Constraint | Never run suites or migrations inside a worktree; `kokpit_test` is shared; do not use `--parallel` |

### Phase Requirements -> Test Map
| Req ID | Behavior | Test Type | Automated Command | File Exists? |
|--------|----------|-----------|-------------------|-------------|
| SHARE-01 | Share/stop Action: qualifies only general + client + not sensitive + not archived; no version, no `edited_at` change; one activity row without title/body; idempotent; refuses a Partner | Feature | `pest tests/Feature/Knowledge/ShareArticleTest.php` | ❌ Wave 0 |
| SHARE-01 | Header action visibility per kind/state, confirmation text names the client and states "as it is now", failure notification when no longer qualifying | Feature (Livewire) | `pest tests/Feature/Knowledge/ShareActionScreenTest.php` | ❌ Wave 0 |
| SHARE-01 / SEC-04 | Withdrawal on each of: sensitive toggle, secret acknowledgment, client changed, client removed; same transaction; notification reason order; flag restored by restore after archive (D-05) | Feature | `pest tests/Feature/Knowledge/SharingWithdrawalTest.php` | ❌ Wave 0 |
| SEC-04 | Share vs mark-sensitive ordering on the locked row; CHECK refuses the combination for a raw write | Feature (+ optional Concurrency) | `pest tests/Feature/Knowledge/ShareArticleTest.php` and `tests/Feature/Schema/KnowledgeTablesTest.php` (exists) | ❌ / ✅ |
| SHARE-02 | Partner scope: only own client + shared + general + not sensitive + not archived; list flat, newest change first, title filter, empty state, no body loaded in the list | Isolation + Feature | `pest tests/Isolation/SharedKnowledgeVisibilityTest.php`, `tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php` | ❌ Wave 0 |
| SHARE-02 | Policy `view` re-asks the scope; `create/update/delete/restore/forceDelete/share/export` false for a Partner | Isolation | `pest tests/Isolation/SharedKnowledgeVisibilityTest.php` | ❌ Wave 0 |
| SHARE-03 | Project hidden / archived / other client / client archived hides the article in list, detail (404) and image; becomes visible when the project becomes visible | Isolation | `pest tests/Isolation/SharedKnowledgeVisibilityTest.php` | ❌ Wave 0 |
| SHARE-02 | Image route: Partner 200 for a shared image (stored fake), 404 for unshared, sensitive, foreign, archived, incident, pending, unknown, malformed; ETag 304 only after authorisation; headers unchanged | Feature | `pest tests/Feature/Knowledge/KnowledgeAttachmentRouteTest.php` (exists, extend) | ✅ extend |
| SHARE-04 | Canaries for every state on every screen, route, image and Livewire component, no trace of B | Isolation/Audit | `pest tests/Isolation/CanaryRegistryTest.php tests/Isolation/RouteWalkTest.php`, `--testsuite=Audit` | ✅ extend |
| SHARE-04 | `PartnerMatrix` rows (resource, fields, abilities incl. `share`/`export`) complete and equal to the code | Audit | `pest --testsuite=Audit` (`AccessMatrixTest`, `PartnerActionsTest`) | ✅ extend |
| SHARE-04 | Knowledge search page, Admin knowledge screens and history stay refused for a Partner even with shared articles present | Isolation | `pest tests/Isolation/KnowledgeScreensTest.php tests/Isolation/KnowledgeSearchVisibilityTest.php` | ✅ extend |
| AI-01 | Export grammar: `---\n` + YAML + `---\n\n` + `body_md` byte-equal; key order fixed; deterministic; per-kind fields; `sensitive`, share flag, ids, search columns absent; `kokpit-attachment:<uuid>` unchanged | Feature/Unit | `pest tests/Feature/Knowledge/ArticleMarkdownExportTest.php` | ❌ Wave 0 |
| AI-01 | Front matter cannot break out: `Yaml::parse` round-trip over hostile corpus and Czech text; archived article exports | Feature | same file | ❌ Wave 0 |
| AI-02 | Copy action on all four view pages: modal fills, `mountedActions.0.data.markdown` equals the exporter output, `Zavřít` only, position in header | Feature (Livewire) | `pest tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php` | ❌ Wave 0 |
| SEC-04 | Sensitive: action visible but disabled with tooltip; forged mount does nothing; exporter throws the dedicated exception; page HTML and Livewire state contain no export text (assert the front-matter marker `article_id:` line is absent); race notification path | Feature (Livewire) | same file | ❌ Wave 0 |
| AI-02 | Partner/guest cannot reach the export (exporter 403, action absent, no route) | Isolation | `pest tests/Isolation/SharedKnowledgeVisibilityTest.php` | ❌ Wave 0 |
| UI-SPEC | Czech strings pinned; no Partner string names version/folder/tag/kind/author/sensitivity; 5xx state | Feature | `pest tests/Feature/Knowledge/KnowledgeLangTest.php` (exists, extend), `PartnerKnowledgeScreensTest` | ✅ extend |
| Arch | `client_visible` written only by the reviewed writers; `symfony/yaml` in `require`; no raw echo in the new Blade view | Arch | `pest tests/Arch/KnowledgeSeamTest.php` (extend) | ✅ extend |
| Hygiene | Partner-readable column list of `knowledge_articles` and the image table pinned (new column = reviewed decision) | Isolation | `pest tests/Isolation/PartnerSafeColumnsTest.php` (extend) | ✅ extend |

### Sampling Rate
- **Per task commit (worktree):** cheap checks only: `ddev exec vendor/bin/pint --test <files>` is allowed only where it needs no DB; PHPStan where it runs without DB. No Pest in a worktree.
- **Per wave merge (HEAD branch):** the touched test files with `ddev exec vendor/bin/pest <files>`, one run at a time against `kokpit_test`.
- **Phase gate:** full suite as CI runs it, then `--testsuite=Audit`, Pint and PHPStan green before `/gsd-verify-work`.

### Wave 0 Gaps
- [ ] `tests/Feature/Knowledge/ShareArticleTest.php`, `ShareActionScreenTest.php`, `SharingWithdrawalTest.php` — SHARE-01, SEC-04, D-04, D-05
- [ ] `tests/Isolation/SharedKnowledgeVisibilityTest.php` — scope, policy, project rule, abilities, Livewire hydrate re-check (Pitfall 3), forged `share`/`export` calls
- [ ] `tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php` — list, filter, detail, empty states, hostile body rendering, 5xx state
- [ ] `tests/Feature/Knowledge/ArticleMarkdownExportTest.php`, `CopyMarkdownForAiActionTest.php` — AI-01, AI-02, SEC-04
- [ ] Fixtures: `KnowledgeFixtures::shared(...)` (an article with `client_visible` true and a client, optional project), reuse `KnowledgeFixtures::image($article, $admin)` which stores a fake object [VERIFIED: used in KnowledgeAttachmentRouteTest.php]
- [ ] `CanaryRegistry` knowledge fixture extended to write the extra visibility states with distinct titles (shared general = the existing bare canary; unshared, sensitive, archived, hidden-project, plus an image per state), keeping exactly one Partner-visible article and one Partner-visible image per client
- [ ] `PartnerMatrix`: new resource row, four field surfaces, ability rows for the two models, `RECORD_ABILITIES` + `share`/`export`; `PartnerActionsTest::auditActionsScene()` states for both models; `RouteWalkTest::walkedResourceMap()` `my-knowledge` row; `PanelInventory::canaryRecord()` already handles `KnowledgeArticle`
- [ ] Framework install: none (Pest present); `composer require symfony/yaml` to promote the package

## Security Domain

ASVS level 1, `security_block_on: high` [VERIFIED: .planning/config.json].

### Applicable ASVS Categories

| ASVS Category | Applies | Standard Control |
|---------------|---------|-----------------|
| V2 Authentication | no (existing panel login and 2FA unchanged) | — |
| V3 Session Management | yes (image route is session-only, private 5-minute cache, no signature by Phase 20 D-11) | existing `Cache-Control: private, max-age=300`, `Vary: Cookie`; accepted residual in Phase 20 D-12 |
| V4 Access Control | yes (core of the phase) | global scope + policy re-check + `#[AccessRule]` + `PartnerMatrix`; explicit `share`/`export` abilities; uniform 404 for non-visible |
| V5 Input Validation | yes (title filter, YAML values, Markdown body) | `AccentInsensitiveSearch` escaping, `symfony/yaml` dumper, existing `KnowledgeMarkdown` sanitiser |
| V6 Cryptography | no | — |
| V7 Error Handling and Logging | yes | generic Czech 5xx view, no exception text to a Partner; activity log metadata only (no title/body) |
| V8 Data Protection | yes (sensitive articles never exported or shared) | CHECK constraints, scope `sensitive = false`, exporter refusal |
| V12 Files and Resources | yes (image serving) | existing authorised route, stored re-encoded type, sandbox CSP, `nosniff` |

### Known Threat Patterns for this stack

| Pattern | STRIDE | Standard Mitigation |
|---------|--------|---------------------|
| Partner reads another client's shared article (IDOR by URL or uuid) | Information Disclosure | Scope `client_id = own`; scoped route binding gives 404; image lookup scoped; route-walk and canary tests for client B |
| Existence oracle (403 vs 404 differences on image or article routes) | Information Disclosure | One 404 for every non-visible case; the only 403s are role/no-client (Pitfall 12) |
| Archived or withdrawn article still readable via cache path or `withTrashed()` | Information Disclosure | `deleted_at IS NULL` in the scope; policy re-ask on every Livewire request (Pitfalls 2, 3) |
| Forged Livewire call to `share` or `export` action | Elevation of Privilege | Admin-only resources refuse the mount; `fillForm`/`action` re-check `canAccess()`; policy abilities false for Partner; disabled action cannot mount |
| Sensitive content leaves through export or sharing | Information Disclosure | Share recheck on locked row + DB CHECK; exporter refuses; modal never fills; Livewire state asserted clean |
| YAML injection through title/client/project/affected system | Tampering | `Yaml::dump`, no literal-block flag, round-trip test |
| Stored XSS in a shared body or in a title shown to the Partner | Tampering / Elevation | Same renderer and sanitiser as the Admin view; titles echoed with `{{ }}`; hostile corpus rendered on the Partner detail |
| Cross-article image reference to expose another article's image | Information Disclosure | `ArticleImages::forBody` limits to `article_id = this article`; image scope follows the article scope |
| Race producing shared + sensitive | Tampering | Row lock, locked recheck, CHECK backstop |
| Mass assignment of `client_visible` | Tampering | Nothing fillable; only `forceFill` inside the two Actions and the model hook |
| Count or timing side channel (navigation badge) | Information Disclosure | No badge, no count (UI-SPEC) |

## Sources

### Primary (HIGH confidence, files read this session)
- `.planning/phases/23-client-sharing-and-ai-export/23-CONTEXT.md`, `23-UI-SPEC.md`
- `app/Domain/Knowledge/Models/KnowledgeArticle.php`, `KnowledgeArticleImage.php`; `app/Domain/Shared/Auth/{PartnerScope,PartnerIsolated,DeniesPartners,IsolatesPartners,KokpitPolicy,PartnerContext,AccessRule,AccessRules}.php`
- `app/Domain/Projects/Models/Project.php` (lines 86-115), `app/Domain/Tasks/Models/Task.php` (120-133), `app/Domain/Documents/Models/Document.php` scope, `app/Domain/Tasks/Policies/TaskPolicy.php`, `ProjectPolicy.php`
- `app/Domain/Knowledge/Actions/{SaveArticle,ArchiveArticle,RestoreArticle,SaveResult,SaveOutcome}.php`, `Enums/ArticleKind.php`, `Queries/{ArticleImages,FolderTree}.php`
- `app/Http/Controllers/KnowledgeAttachmentController.php`, `app/Providers/Filament/AdminPanelProvider.php` (route registration), `app/Providers/AccessServiceProvider.php` (policy registrations lines 163-176)
- `app/Filament/Resources/KnowledgeArticleResource.php`, `.../Concerns/ArticleScreens.php`, `.../Pages/{ViewKnowledgeArticle,EditKnowledgeArticle}.php`, `IncidentResource/Pages/ViewIncident.php`, `RetrospectiveResource/Pages/ViewRetrospective.php`, `IncidentPageResource/Pages/ViewIncidentPage.php`, `app/Filament/Resources/TaskResource/Pages/ViewTask.php` (copy action), `app/Filament/Partner/Resources/*`
- `database/migrations/2026_11_25_000100_create_knowledge_articles_table.php`, `2026_11_28_000100_add_incident_and_retrospective_columns_to_knowledge_articles.php`
- `tests/Support/{PartnerMatrix,CanaryRegistry,PanelInventory,KnowledgeFixtures,KnowledgeHostileCorpus,RouteRules}.php`; `tests/Audit/PartnerActionsTest.php`; `tests/Isolation/{CanaryRegistryTest,RouteWalkTest,KnowledgeVisibilityTest,KnowledgeScreensTest,KnowledgeSearchVisibilityTest,PartnerSafeColumnsTest}.php`; `tests/Arch/{KnowledgeSeamTest,QueryEscapeHatchTest}.php`; `tests/Feature/Knowledge/KnowledgeAttachmentRouteTest.php`
- `vendor/filament/filament/src/Resources/Pages/ViewRecord.php`, `vendor/filament/actions/src/Concerns/InteractsWithActions.php` (mount/disabled/Halt), `vendor/filament/tables/src/Concerns/HasFilters.php`
- `composer.json`, `composer.lock` (versions, licenses), `.planning/config.json`, `.planning/REQUIREMENTS.md`, `.planning/ROADMAP.md`, `.planning/STATE.md`, `.planning/codebase/TESTING.md`, `.planning/phases/22-knowledge-search/22-RESEARCH.md`

### Secondary (MEDIUM confidence)
- None used.

### Tertiary (LOW confidence, training knowledge, flagged in the Assumptions Log)
- Symfony YAML escaper behaviour (A2), Laravel `newQueryForRestoration` scope behaviour (A3), Laravel error view resolution (A4).

No web or Context7 lookups were needed: the phase is dominated by in-repo patterns, and the only library behaviour in question (Symfony YAML) is gated by a proof test rather than relied on.

## Metadata

**Confidence breakdown:**
- Standard stack: HIGH, nothing new beyond promoting a locked package.
- Architecture: HIGH, every pattern copies a verified in-repo precedent (`Task`/`Project` scopes, `ArchiveArticle`, `ViewTask` copy action, `PartnerProjectResource`).
- Pitfalls: HIGH for 1-8 and 10-12 (read in code); MEDIUM for 9 (YAML dumper specifics, guarded by a round-trip test).
- Existing-test impact list (Pitfall 1): HIGH for the files named, MEDIUM for completeness; the executor should grep for `DeniesPartners`, `AdminOnlyPolicy` and `403` expectations on knowledge routes after the seam change.

**Research date:** 2026-11-29
**Valid until:** 2026-12-29 (stable stack; invalidated by a Filament or Livewire major bump or by a change to the Partner test harness)
