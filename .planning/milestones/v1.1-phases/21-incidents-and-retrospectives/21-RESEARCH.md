# Phase 21: Incidents and Retrospectives - Research

**Researched:** 2026-11-27
**Domain:** Laravel 13 / Filament 5 / Livewire 4 / PostgreSQL; two further `knowledge_articles` kinds (incident hub, incident sub-page, retrospective), structured child rows, gap-free numbering, idempotent create-once actions, Admin-only time snapshot
**Confidence:** HIGH for the in-repo seams (all read this session); MEDIUM for the Filament page-reuse refactor and the multi-editor retrospective screen (no spike run)

<user_constraints>
## User Constraints (from CONTEXT.md)

### Locked Decisions

**Incident structure (INC-01, INC-02, INC-04)**
- **D-01:** Causes, timeline entries, actions taken and follow-ups are structured rows in their own tables, not sections of the Markdown body. A follow-up carries status and due date as real columns, so it can be filtered and turned into a task with one action. The Markdown body of the hub holds only the free description.
- **D-02:** These rows have no versions of their own and are edited and deleted in place. Every change is written to the activity log without content. Only the Markdown body of the hub is versioned (Phase 19 machinery).
- **D-03:** Occurrence time is stored as a UTC instant plus an IANA time zone (for example `Europe/Prague`). The list and the hub show it in the incident's zone with the zone marked.
- **D-04:** Severity is `SEV1`-`SEV4`; status is open / resolved / closed. Both are fixed enums with a database check constraint, like `ArticleKind`.
- **D-05:** The affected system is a short free-text field.
- **D-06:** The hub screen shows a metadata block on top, then sections Causes, Timeline, Actions taken and Follow-ups (each with inline add), then the Markdown body. Sub-pages are linked from the hub.
- **D-07:** The incident number comes from `SequenceAllocator` (`INC-NNNN`, gap-free and duplicate-free under concurrent creation, allocated inside the creating transaction).

**Incident sub-pages (INC-03)**
- **D-08:** Sub-page types are overview, report, changes, runbook, monitoring and tasks. An incident may have many sub-pages of the same type (no unique index on incident and type).
- **D-09:** A new sub-page is created empty with a title prefilled from its type (renameable). No template skeleton. The hub does not create a Report automatically; Admin adds every sub-page by hand.
- **D-10:** On the hub sub-pages are grouped by type in the fixed order overview, report, changes, runbook, monitoring, tasks, then by creation time within a type.
- **D-11:** A sub-page has its own view, edit and versions screens (same article machinery, kind `incident_page`) with a breadcrumb back to the incident hub. It never appears in the article or incident lists.

**Follow-up to task (INC-05)**
- **D-12:** The "create task" action opens a dialog with title (follow-up text), description and due date prefilled. The project is prefilled from the incident when it links one, otherwise Admin must pick one.
- **D-13:** Title, description and due date are copied once. The follow-up stores the task id as a plain link, with no synchronisation: later changes to the task never change the follow-up. After creation the button becomes a link to the task, and a second press, even from two tabs, never creates a second task.
- **D-14:** If the linked task is deleted, the link is set to null (`ON DELETE SET NULL`); the follow-up stays and shows that the task no longer exists, and a task can be created again.

**Retrospective (RETRO-01, RETRO-02, RETRO-03, RETRO-04)**
- **D-15:** A retrospective is live while it is not archived. A partial unique index per project (not archived) enforces at most one; Create retrospective opens the live one if it exists, even when pressed from two tabs at once. After archiving a new one can be created.
- **D-16:** Create retrospective is an action in the header of the project detail, Admin only. When a live retrospective exists its label becomes "open retrospective".
- **D-17:** The four fixed sections (description and output, what went well, what we learned, what to do better) are four separate fields in the editor. They are composed into one Markdown body with fixed headings, so versions, diff, secret guard and images work unchanged.
- **D-18:** The time overview (worked, billed, unbilled, estimate vs actual) is a stored snapshot with its computation time. It is computed on first open and on the Refresh action, shows the age of the snapshot, has no rates, prices or amounts, and is never part of the Markdown body or of any version.

**Visibility (INC-06, RETRO-04)**
- **D-19:** Incidents, sub-pages, retrospectives and the time overview are Admin only, enforced by Policies and query scopes, with every new resource, page, route and Livewire component declared in the Partner permission matrix in the same pull request.

### Claude's Discretion
Table and column names, Czech wording and icons, the order of items in the Knowledge menu group, how the one-press task creation is made idempotent (lock or unique constraint on the task link), the exact definition of billed versus unbilled time from the existing billing state, the list columns and filters of the incident list, and ordering of causes, timeline and follow-ups inside the hub.

### Deferred Ideas (OUT OF SCOPE)
None - discussion stayed within phase scope. (Search over incidents is Phase 22, client sharing is Phase 23; INC-07 client-facing summaries and the overdue widget are v2.)
</user_constraints>

<phase_requirements>
## Phase Requirements

| ID | Description | Research Support |
|----|-------------|------------------|
| INC-01 | Admin creates an incident with occurrence time + timezone, severity, status, affected system | Metadata columns on `knowledge_articles` (Pattern 1), `CreateIncident` action, `DateTimePicker::timezone()` (verified), DST edge cases verified in PHP |
| INC-02 | Causes (hypothesis/confirmed/ruled out), timeline, actions taken, follow-ups with due date + status | Four child tables with composite kind-guard FK (Pattern 2), Filament relation managers embedded in a custom `content()` (Pattern 6) |
| INC-03 | Sub-pages (overview, report, changes, runbook, monitoring, tasks) hidden from lists | `page_type` + `parent_kind` columns, plain `IncidentPageResource` without index page (Pattern 5), list exclusion by `kind` filter in every list |
| INC-04 | `INC-NNNN` from the existing sequences | `SequenceAllocator::next('incident:all')` inside the creating transaction (Pattern 3), concurrency test pattern |
| INC-05 | Follow-up creates a Kokpit task one way | Row-lock idempotent `CreateTaskFromFollowUp` + partial unique index on `task_id` + `ON DELETE SET NULL` (Pattern 4); Partner-visibility pitfall of the created task |
| INC-06 | Only Admin sees incidents | `AdminOnlyPolicy` + `DeniesPartners` on every new model, `#[AccessRule(Audience::AdminOnly)]` on every resource and relation manager, declaration ripple checklist |
| RETRO-01 | Project button; at most one live retrospective | Advisory lock + partial unique index `WHERE kind='retrospective' AND deleted_at IS NULL` (Pattern 7), restore-conflict pitfall |
| RETRO-02 | Four fixed sections | `RetrospectiveSections` compose/parse through `SaveArticle` (Pattern 8) |
| RETRO-03 | Time overview from tracked time, Admin only, no rates, outside the body, Refresh | `retrospective_time_overviews` snapshot table, `TimeTotals` extension excluding running entries (Pattern 9) |
| RETRO-04 | Only Admin sees retrospectives | Same as INC-06; Partner of the project's own client covered by canary test |
| NAV-01 | Knowledge group lists General knowledge, Incidents, Retrospectives | `InKnowledgeGroup` trait + `navigationSort` 10/20/30 (verified existing group registration) |
</phase_requirements>

## Project Constraints (from CLAUDE.md)

Source: the project `.claude/CLAUDE.md` and the user's global CLAUDE.md. Treated as locked.

- **Fictional data only** in code, tests, fixtures, docs, `.planning/` and commit messages: `example.com` addresses, company ID `12345678`, paths like `/Users/example/`; secret-shaped fixtures assembled at runtime from fragments. Run `scripts/check-sensitive.sh` before every commit; never bypass the lefthook hook (`--no-verify`, `LEFTHOOK=0`).
- **Worktrees:** in a worktree write code and tests and run only cheap checks (Pint, DB-free static analysis). **No migrations from a worktree.** After the merge into the HEAD branch run migrations, then the full suite in DDEV: `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` (no `--parallel`; the `use Closure;` warning under paratest is a harness artifact, not a repo bug).
- **Tech stack fixed:** PHP 8.5, current Laravel/Filament (SPA), PostgreSQL, S3-compatible private bucket, Sanctum; AGPL-3.0, no paid or closed packages. UUID v7 keys everywhere; FK, unique, partial indexes and check constraints enforced in the database.
- **Partner isolation by Policies and global scopes, not UI hiding**; every new resource, page, route and Livewire component is declared in `tests/Support/PartnerMatrix.php` and the route walks (`tests/Support/ChannelProbe.php`, `tests/Isolation/RouteWalkTest.php`) in the same PR. `tests/Support/RouteRules.php` lists only routes without the auth middleware; every Phase 21 route is a Filament panel route with it, so RouteRules needs no entry (tests/Audit/RouteAuditTest.php).
- **Concurrency:** number sequences must be gap-free and duplicate-free under concurrent creation.
- **GSD enforcement:** file edits go through a GSD command; all `.planning/` text in English; all Czech UI text in `lang/cs`.
- User's commit-message standard (Conventional Commits, English, imperative, no body for mechanical changes) applies to the executor's commits.

## Summary

Everything this phase needs already exists as a seam; the work is extending those seams to three more `knowledge_articles` kinds without breaking their guards. `knowledge_articles` already holds all four kinds with a frozen `kind`, a self-FK `parent_id` constrained to `incident_page`, and a client/project composite FK [VERIFIED: database/migrations/2026_11_25_000100_create_knowledge_articles_table.php:81-93]. The single write path `SaveArticle::create()` is hard-wired to `ArticleKind::General` [VERIFIED: app/Domain/Knowledge/Actions/SaveArticle.php:112], and an arch test confines every write of `body_md`, `version_no` and `redaction_no` to `SaveArticle` and `RedactVersion` [VERIFIED: tests/Arch/KnowledgeSeamTest.php:30-34]. So incidents, sub-pages and retrospectives must be created by extending `SaveArticle` with a kind parameter, and the retrospective's composed body must pass through it too. The incident number is one `SequenceAllocator::next()` call inside that same transaction; the "open the existing retrospective" behaviour is a transaction-scoped advisory lock (an existing project idiom) backed by a partial unique index; the one-press task is a row lock on the follow-up plus a partial unique index on `task_id`.

The expensive part is not the domain code but the **ripple**: five new models and three new resources each need entries in about ten declaration files (policy registration, morph map, `PartnerMatrix`, `ChannelMatrix`, `CanaryRegistry` x3, `CanaryRegistryTest`, `ModelDeclarationTest` x2, `ChannelProbe` route-walk map), and the seven existing article pages hard-code `KnowledgeArticleResource`, so the version, edit and view pages must be parametrised by `static::getResource()` before three more resources can reuse them. The route walk and the panel inventory also have two hard-coded assumptions (`version` route parameter, `getUrl('index')`) that need teaching [VERIFIED: tests/Support/ChannelProbe.php:975-979, tests/Support/PanelInventory.php:159-165].

Three issues the discussion did not decide and the planner must surface: (1) row texts (timeline entries especially) are not covered by the secret guard that only scans the body, although SEC-01 says "every save"; (2) a task created from a follow-up in a client-visible project is readable by that client's Partner, so the dialog must not pre-fill internal incident text and should warn; (3) STATE.md says running timers are excluded from the retrospective overview, but `TimeTotals` counts running entries at elapsed time, so a finished-entries variant is needed.

**Primary recommendation:** Put incident metadata and `page_type` as kind-guarded columns on `knowledge_articles` (as the Phase 18 migration comment anticipates), put the four row types and the time snapshot in five new Admin-only tables with composite `(id, kind)` FKs, extend `SaveArticle` with a kind parameter, parametrise the existing article pages by `static::getResource()`, and use plain (non-nested) resources for sub-pages and retrospectives. Do the declaration ripple in Wave 1 together with the schema, as Phases 18-20 did.

## Architectural Responsibility Map

| Capability | Primary Tier | Secondary Tier | Rationale |
|------------|-------------|----------------|-----------|
| Incident number allocation | Database / Storage (`number_sequences` row lock) | API / Backend (Action) | Gap-free guarantee is the row lock held until commit; the Action only calls it inside its transaction |
| Kind, parent, page type, one-live-retrospective invariants | Database / Storage (CHECK, composite FK, partial unique index) | API / Backend (Actions validate first) | Project rule: integrity in the database for every writer |
| Create-once behaviour (retrospective, follow-up task) | Database / Storage (unique index) | API / Backend (advisory lock / row lock) | Locks give the "open the existing one" answer; the index is the backstop |
| Body save, versions, secret guard, images | API / Backend (`SaveArticle`) | Database (triggers) | Single write seam, arch-tested |
| Retrospective section compose/parse | API / Backend (pure class) | Browser (four editors) | The four fields exist only in the UI; storage is one body |
| Time overview figures | API / Backend (`TimeTotals` query) | Database (snapshot table) | Reads tracked time as Admin, stores integer seconds only |
| Partner invisibility | API / Backend (policy + `DeniesPartners` scope + `#[AccessRule]`) | Frontend Server (no nav item, 403 on mount) | Enforced server-side; UI hiding is secondary |
| Hub screen, relation managers, dialogs | Frontend Server (Filament/Livewire) | — | Admin UI only |
| Project header action | Frontend Server (Filament action on `ViewProject`) | API / Backend (re-check Admin in the body) | `/livewire/update` is public, so the action body re-checks access |

## Standard Stack

No new package is needed. Every library below is already installed.

### Core
| Library | Version | Purpose | Why Standard |
|---------|---------|---------|--------------|
| laravel/framework | v13.43.0 [VERIFIED: composer.lock] | Transactions, Eloquent, migrations | Project base |
| filament/filament | v5.12.0 [VERIFIED: composer.lock] | Resources, relation managers, actions, schema `Livewire` component | Project admin panel |
| livewire/livewire | v4.4.9 [VERIFIED: composer.lock] | Page and relation manager components | Filament dependency |
| spatie/laravel-activitylog | 5.1.5 [VERIFIED: composer.lock] | Activity rows (allowlisted attributes via `LogsAllowlistedActivity`, explicit rows via `activity()`) | Project audit seam |
| pestphp/pest | ^5.3 [VERIFIED: composer.json] | Tests, including process-based concurrency tests | Project test runner |
| PostgreSQL 18 | per research STACK/SUMMARY [CITED: .planning/research/SUMMARY.md] | `uuidv7()`, partial unique indexes, CHECKs, advisory locks | Project database |

### Supporting (in-repo seams to reuse)
| Seam | Path | Use here |
|------|------|----------|
| `SequenceAllocator` | `app/Domain/Shared/Sequences/SequenceAllocator.php` | `INC-NNNN` |
| `SaveArticle`, `ArticleInput`, `ArticleClassification` | `app/Domain/Knowledge/Actions/` | Every body write of every kind |
| `ArchiveArticle`, `RestoreArticle`, `RestoreVersion`, `RedactVersion` | same | Reused unchanged for the new kinds (restore needs the retrospective conflict guard) |
| `CreateTask` | `app/Domain/Tasks/Actions/CreateTask.php` | Follow-up to task |
| `TimeTotals` | `app/Domain/TimeTracking/Queries/TimeTotals.php` | Retrospective figures (add a finished-entries variant) |
| `DurationFormat::hoursMinutes` | `app/Domain/TimeTracking/Support/DurationFormat.php` | Display of seconds as H:MM |
| `SecretScanner` | `app/Domain/Knowledge/Guard/SecretScanner.php` | Row texts (see Open Question 1) |
| `InKnowledgeGroup`, `EnforcesResourceAccessRule`, `EnforcesRelationManagerAccessRule` | `app/Filament/Concerns/` | Navigation group and access declaration |
| `GuardsSecrets`, `HandlesImageUploads`, `RefusesFailedSaves`, `RethrowsDomainValidation` | `app/Filament/Resources/KnowledgeArticleResource/Concerns/`, `app/Filament/Concerns/` | Edit/create pages of the new kinds |

### Alternatives Considered
| Instead of | Could Use | Tradeoff |
|------------|-----------|----------|
| Incident metadata columns on `knowledge_articles` | 1:1 sidecar table `incidents` | Sidecar gives NOT NULL columns but needs a join on every list/sort, an own activity wiring and one more model in all declaration files. The Phase 18 migration comment explicitly plans columns on the article ("Later phases add their own columns (the page type, the incident metadata, the search vector)"). Use columns. |
| Nested Filament resource for sub-pages | Plain `IncidentPageResource` with no index page | Nested works in the vendor code (`BelongsToParent`) but makes the route walk need a `{parent}` parameter, makes parent and child the same model, and the roadmap flags it as unproven. Use plain; the hub provides the breadcrumb (D-11). |
| One `incident_entries` table with a type column | Four tables | D-01 says "their own tables"; the four shapes differ (state, due date, task link, times). Use four. |
| Live time query on each view | Snapshot table | D-18 locks the snapshot. |

**Installation:** none. **Version verification:** versions read from `composer.lock` (laravel 13.43.0, filament 5.12.0, livewire 4.4.9, activitylog 5.1.5) this session.

## Package Legitimacy Audit

This phase installs no external package, so the legitimacy gate has nothing to run.

| Package | Registry | Age | Downloads | Source Repo | Verdict | Disposition |
|---------|----------|-----|-----------|-------------|---------|-------------|
| (none) | — | — | — | — | — | — |

**Packages removed due to [SLOP] verdict:** none
**Packages flagged as suspicious [SUS]:** none

## Architecture Patterns

### System Architecture Diagram

```
                      ADMIN (browser, Filament SPA)
                                 |
   +-----------------------------+------------------------------+
   |                             |                              |
 Incident create form     Hub view page (ViewIncident)    Project view page (ViewProject)
 (title, body, metadata,   metadata block                  header action
  client/project, tags)    4 row sections (relation mgrs)    "Create / open retrospective"
   |                       sub-pages manager                   |
   |                       body (prose view)                   |
   v                             |                             v
 CreateIncident <----------------+--- row Actions ---->  CreateRetrospective
   | BEGIN                          (Add/Change/Remove     | BEGIN
   |  SaveArticle::create(kind)      per entry type,       |  pg_advisory_xact_lock(retro:<project>)
   |    secret scan, normalise,      secret scan?)         |  live one exists? -> return it (opened)
   |    insert article + v1          activity row, no      |  SaveArticle::create(kind=retrospective,
   |  SequenceAllocator::next        content               |    body = composed empty template)
   |    ('incident:all')                                    |  TimeTotals::finished -> insert overview
   |  forceFill metadata + number       |                   | COMMIT (unique index = backstop)
   | COMMIT                              v                   v
   |                          CreateTaskFromFollowUp   Retrospective view page
   |                           BEGIN                    - prose (composed body)
   |                            lock follow-up row      - overview section (snapshot + age)
   |                            task_id set? -> return  - Refresh action -> RefreshOverview
   |                            CreateTask (own tx level)     (no version, no edited_at change)
   |                            set task_id, activity   Retrospective edit page
   |                           COMMIT                    - four editors -> RetrospectiveSections::compose
   v                                                     - SaveArticle::update (stale check, guard, images)
 PostgreSQL: knowledge_articles (kind-guarded columns, partial unique index),
 incident_causes / _timeline_entries / _actions / _follow_ups, retrospective_time_overviews,
 number_sequences, knowledge_article_versions (append-only)
```

### Recommended Project Structure

```
app/Domain/Knowledge/
├── Actions/
│   ├── SaveArticle.php                 # MODIFY: create(..., kind, extra columns); keep update() as is
│   ├── CreateIncident.php              # NEW: tx { SaveArticle::create(Incident) ; allocate number ; metadata }
│   ├── UpdateIncidentDetails.php       # NEW: metadata modal (no version, allowlisted activity)
│   ├── CreateIncidentPage.php          # NEW: sub-page of a hub (type, prefilled title)
│   ├── ChangeIncidentCauses.php        # NEW x4: add/update/remove per entry type (Causes, Timeline,
│   │   ChangeIncidentTimeline.php      #   Actions, FollowUps); lock hub row, refuse archived hub,
│   │   ChangeIncidentActions.php       #   write one content-free activity row
│   │   ChangeIncidentFollowUps.php
│   ├── CreateTaskFromFollowUp.php      # NEW: row lock, CreateTask, link, activity
│   ├── CreateRetrospective.php         # NEW: advisory lock, get-or-create, overview
│   ├── RefreshRetrospectiveOverview.php# NEW
│   └── RestoreArticle.php              # MODIFY: map the live-retrospective unique violation
├── Enums/ IncidentSeverity, IncidentStatus, IncidentPageType, CauseState, FollowUpStatus
├── Models/ IncidentCause, IncidentTimelineEntry, IncidentAction, IncidentFollowUp, RetrospectiveTimeOverview
├── Support/ RetrospectiveSections.php  # pure compose / parse / locate-line; IncidentTime.php (zone display)
app/Domain/TimeTracking/Queries/TimeTotals.php   # MODIFY: forProjectFinished()
app/Filament/Resources/
├── IncidentResource.php (+ IncidentResource/Pages, RelationManagers)
├── IncidentPageResource.php (+ Pages: view, edit, versions, compare, version; no index, no create)
├── RetrospectiveResource.php (+ Pages: index, view, edit, versions, compare, version; no create)
└── KnowledgeArticleResource/Pages/*   # MODIFY: replace KnowledgeArticleResource:: by static::getResource()::, un-final
database/migrations/2026_11_28_*  # one migration per concern (articles columns; child tables; overview table)
tests/Support/KnowledgeFixtures.php  # extend: incident(), incidentPage(), retrospective()
```

### Pattern 1: Kind-guarded columns on `knowledge_articles`

**What:** add `incident_number integer`, `occurred_at timestamptz`, `occurred_timezone text`, `severity text`, `incident_status text`, `affected_system text`, `page_type text`, `parent_kind text` (all nullable), plus CHECKs that bind each group to its kind, `UNIQUE (id, kind)` (target of the child FKs) and the one-live-retrospective partial unique index. The kind itself is frozen by trigger `knowledge_articles_kind_frozen` [VERIFIED: 2026_11_25_000100:105], so the kind-conditional CHECKs cannot be dodged by changing the kind.

```sql
-- Source: design for this phase; constraint style copied from the Phase 18 migration (named CHECKs via DB::statement)
ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_id_kind_unique UNIQUE (id, kind);
ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_incident_columns_check CHECK (
  (kind = 'incident') = (incident_number IS NOT NULL AND occurred_at IS NOT NULL AND occurred_timezone IS NOT NULL
                         AND severity IS NOT NULL AND incident_status IS NOT NULL AND affected_system IS NOT NULL));
ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_incident_null_check CHECK (
  kind = 'incident' OR (incident_number IS NULL AND occurred_at IS NULL AND occurred_timezone IS NULL
                        AND severity IS NULL AND incident_status IS NULL AND affected_system IS NULL));
ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_severity_check CHECK (severity IN ('sev1','sev2','sev3','sev4'));
ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_incident_status_check CHECK (incident_status IN ('open','resolved','closed'));
ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_page_type_check CHECK (
  (kind = 'incident_page') = (page_type IS NOT NULL)
  AND (page_type IS NULL OR page_type IN ('overview','report','changes','runbook','monitoring','tasks')));
ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_parent_kind_check CHECK (
  (parent_id IS NULL) = (parent_kind IS NULL) AND (parent_kind IS NULL OR parent_kind = 'incident'));
ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_parent_kind_fk
  FOREIGN KEY (parent_id, parent_kind) REFERENCES knowledge_articles (id, kind) ON DELETE RESTRICT;
ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_page_links_check CHECK (
  kind <> 'incident_page' OR (client_id IS NULL AND project_id IS NULL));
ALTER TABLE knowledge_articles ADD CONSTRAINT knowledge_articles_retrospective_project_check CHECK (
  kind <> 'retrospective' OR project_id IS NOT NULL);
CREATE UNIQUE INDEX knowledge_articles_incident_number_unique ON knowledge_articles (incident_number);
CREATE UNIQUE INDEX knowledge_articles_one_live_retrospective ON knowledge_articles (project_id)
  WHERE kind = 'retrospective' AND deleted_at IS NULL;
```

Notes the planner needs:
- A plain `parent_kind` column (written by the Action together with `parent_id`) is used instead of a generated column, because a stored generated column inside a foreign key is not something this session verified [ASSUMED]. The existing `knowledge_articles_parent_fk` and `knowledge_articles_parent_check` stay; the composite FK adds "the parent is an incident", which the Phase 18 migration left to the Actions [VERIFIED: migration header lines 24-26].
- The existing `knowledge_articles_client_visible_kind_check` already forbids sharing a sub-page or retrospective [VERIFIED: line 93: `CHECK (NOT client_visible OR kind IN ('general', 'incident'))`]; no change.
- Timezone shape CHECK: `occurred_timezone ~ '^[A-Za-z0-9_+/-]{1,64}$'`. PostgreSQL cannot check against the tz database in a CHECK, so the Action validates against `DateTimeZone::listIdentifiers()` (419 identifiers in the host PHP, includes `Europe/Prague`) [VERIFIED: php run this session].
- Store severity as lowercase `sev1`..`sev4` (like `ArticleKind` values) with the label `SEV1`..`SEV4` in the enum's `getLabel()`.
- `affected_system`: recommend required, 1-200 characters (the list always shows it) - discretion item, flag in the UI-SPEC.
- Add the new columns to `#[LoggedAttributes]` on `KnowledgeArticle` except `affected_system` (free text) and keep titles/bodies out: `incident_number`, `occurred_at`, `occurred_timezone`, `severity`, `incident_status`, `page_type`. `AuditDeclaration` only rejects password/secret/token-like names [VERIFIED: tests/Support/AuditDeclaration.php:30].
- `KnowledgeArticle` needs casts (`severity` to `IncidentSeverity`, `incident_status`, `page_type`, `occurred_at` immutable_datetime) and a `reference()` accessor returning `sprintf('INC-%04d', $n)` (a number above 9999 simply prints five digits).

### Pattern 2: Child tables with a database-enforced parent kind

**What:** four row tables plus the snapshot table, every one tied to an article of the right kind by a composite FK, so no writer can attach an incident row to a general article.

```sql
-- Source: design; the composite-FK idea copies Phase 20's (version_id, article_id) FKs
CREATE TABLE incident_causes (
  id uuid PRIMARY KEY DEFAULT uuidv7(),
  incident_id uuid NOT NULL,
  incident_kind text NOT NULL DEFAULT 'incident',
  state text NOT NULL,                       -- hypothesis | confirmed | ruled_out
  text text NOT NULL,
  created_at timestamptz, updated_at timestamptz,
  CONSTRAINT incident_causes_kind_check CHECK (incident_kind = 'incident'),
  CONSTRAINT incident_causes_incident_fk FOREIGN KEY (incident_id, incident_kind)
    REFERENCES knowledge_articles (id, kind) ON DELETE RESTRICT);
```

Columns per table (recommended; names are discretion):
- `incident_causes`: `state` (hypothesis/confirmed/ruled_out), `text` (1-2000).
- `incident_timeline_entries`: `occurred_at timestamptz NOT NULL`, `text` (1-2000); shown in the incident's zone.
- `incident_actions`: `text` (1-2000), `taken_at timestamptz NULL`.
- `incident_follow_ups`: `title` (1-255, equals the task title limit [VERIFIED: tasks migration `$table->string('title', 255)`]), `details text NULL` (<=5000), `due_date date NULL`, `status` (`open`/`done`/`cancelled`), `task_id uuid NULL` FK `tasks(id) ON DELETE SET NULL`, partial unique index on `task_id WHERE task_id IS NOT NULL` (one task is never linked from two follow-ups; analog FK in `signal_tasks` [VERIFIED: 2026_10_29_000200:25 `nullOnDelete()`]).
- `retrospective_time_overviews`: own `uuid` PK (schema rule R6 requires `uuidv7()` on any single-column uuid PK, as `project_billing` does [VERIFIED: create_project_billing_table.php header]), `retrospective_id` UNIQUE with the same composite kind guard (`retrospective_kind` constant `'retrospective'`), `worked_seconds`, `billed_seconds`, `unbilled_seconds`, `non_billable_seconds` as **bigint** (TimeTotals notes totals can pass the integer range [VERIFIED: TimeTotals.php docblock "a total can pass the integer range"]), `estimate_seconds integer NULL`, `computed_at timestamptz NOT NULL`, CHECKs `>= 0` and `worked = billed + unbilled + non_billable` (the invariant TimeTotals states). **No `_minor`/`_currency`/price column**; add an arch/schema test asserting none exists.

All new models extend `KokpitModel`, `implements PartnerIsolated`, `use DeniesPartners`, hold nothing fillable (writes by `forceFill` in the Actions), and get `Gate::policy(..., AdminOnlyPolicy::class)` [VERIFIED pattern: app/Providers/AccessServiceProvider.php:158-171]. Child models do **not** use `LogsAllowlistedActivity`: the Actions write one explicit content-free row on the hub instead (Pattern 10), which keeps the logging-model registry and `ChannelMatrix` `activity` column unchanged.

### Pattern 3: Incident number inside the creating transaction

`SequenceAllocator::next()` throws outside a transaction, locks `number_sequences` `FOR UPDATE` until the caller commits, and a rollback gives the number back [VERIFIED: app/Domain/Shared/Sequences/SequenceAllocator.php:41-68]. The key must match `/^[a-z][a-z0-9_]*:[A-Za-z0-9._-]+$/D` [VERIFIED: SequenceAllocator.php:29]; `incident:all` is valid and never resets (the allocator "never resets a series").

Order inside `CreateIncident`: open the transaction, run `SaveArticle::create()` first (authorise, classification check, normalise, secret scan, image lock, insert, version row - everything that can refuse), then allocate the number and write the metadata columns. A refused save then never touches the counter, and the counter lock is held only for the last statements, which keeps concurrent creation fast. Because `SaveArticle::create()` opens its own `DB::transaction`, inside the caller's transaction it becomes a nested level and its `PDOException` mapping to `ArticleWriteFailed` still fires correctly.

### Pattern 4: One-press task from a follow-up (idempotent)

```php
// Source: design. Lock order: follow-up row first, then CreateTask's own order (board advisory lock, project row, counter row).
// Nothing else takes a follow-up lock while holding the board lock, so no cycle.
DB::transaction(function () use ($actor, $followUp, $data): FollowUpTaskResult {
    $locked = IncidentFollowUp::query()->whereKey($followUp->getKey())->lockForUpdate()->firstOrFail();

    if ($locked->task_id !== null) {
        return FollowUpTaskResult::alreadyLinked($locked->task_id);   // second press / second tab
    }

    $task = app(CreateTask::class)->handle($actor, $project, [
        'title' => $data['title'], 'description' => $html, 'due_date' => $data['due_date'],
    ]);

    $locked->forceFill(['task_id' => $task->getKey()])->save();
    // one explicit activity row on the hub, properties: task_id only
    return FollowUpTaskResult::created($task);
});
```

- A second concurrent call blocks on the row lock; under READ COMMITTED PostgreSQL re-evaluates the locked row after the first commit, so it sees `task_id` set and returns the existing link. The partial unique index on `task_id` is the backstop, not the mechanism.
- `CreateTask::handle()` is safe to call inside a caller transaction ("Allocation and insert share one transaction, which is also the caller's transaction when there is one") [VERIFIED: CreateTask.php docblock]. It takes the board advisory lock first, then the project row, then the task counter [VERIFIED: same docblock].
- `due_date` must be `Y-m-d` or null (`TaskInput::day`), the task `description` is sanitised HTML via `RichText::clean`, so convert the plain follow-up text to escaped paragraphs before passing it; never pass raw text.
- After D-14 (task deleted, link nulled) the same action creates again. Archiving a task keeps the link (tasks are soft-deleted by the application, a hard delete clears it) [VERIFIED: 2026_10_29_000200 header comment]; the follow-up should show "archived" for a trashed task via `withTrashed()` on the relation.
- The follow-up never reads the task again: no sync (D-13).

### Pattern 5: Sub-pages as a plain resource without an index

`HasNavigation` returns no navigation items for a resource without an `index` page [VERIFIED: vendor/filament/filament/src/Resources/Resource/Concerns/HasNavigation.php:63], so `IncidentPageResource` registers `view`, `edit`, `versions`, `compare`, `version` only. Creation is a modal action on the hub's sub-page manager (type select, title prefilled from the type, D-09) that calls `CreateIncidentPage` and redirects to the new page's edit screen; there is no create route to declare. `getEloquentQuery()` and `getRecordRouteBindingEloquentQuery()` both filter `kind = incident_page` (and remove the soft-delete scope like `KnowledgeArticleResource` does [VERIFIED: KnowledgeArticleResource.php:120-135]), so an incident opened under the page URL answers 404. The breadcrumb back to the hub overrides `getResourceBreadcrumbs()` / `getBreadcrumbs()` on the page. The sub-page carries no client or project (CHECK in Pattern 1); its hub is the only context.

Hub order of sub-pages (D-10): `ORDER BY CASE page_type WHEN 'overview' THEN 1 ... END, created_at, id`, with the `CASE` generated **from the enum's sort order** (one source of truth) and bound only from enum values, never from request input. Use the Filament table `groups()` with the type label as the group title.

Archiving a hub does not cascade (RESTRICT FKs are for hard delete). Recommended rule, to confirm in the UI-SPEC: an archived hub is read-only in every child Action (add/change row, create sub-page, edit details), enforced by re-reading the hub under lock and refusing when `trashed()`.

### Pattern 6: Hub layout with embedded relation managers

> Resolved constraint (owner, 2026-11-28): the fallback is never the default tab layout; the four sections stay separate (see Open Questions (RESOLVED)).

D-06 wants metadata, then the four sections, then the Markdown body. By default Filament puts relation managers after the infolist as tabs. `ViewRecord::content()` can be overridden [VERIFIED: vendor/filament/filament/src/Resources/Pages/ViewRecord.php:219-235], and a relation manager is embedded as `Livewire::make($class, ['ownerRecord' => ..., 'pageClass' => ...])` exactly as the page's own tab builder does [VERIFIED: vendor/filament/filament/src/Resources/Pages/Concerns/HasRelationManagers.php:196-200, 229-231]. Plan:

```php
// Source: composed from the two vendor snippets above
public function content(Schema $schema): Schema
{
    return $schema->components([
        $this->metadataBlock(),                                   // View component, zone-marked time
        Section::make(__('knowledge.incidents.causes'))->schema([$this->embed(CausesRelationManager::class)]),
        // ... timeline, actions taken, follow-ups, sub-pages
        $this->getInfolistContentComponent(),                     // the body (prose view)
        $this->getRelationManagersContentComponent(),             // History + Images only
    ]);
}

private function embed(string $manager): Component
{
    return Livewire::make($manager, [...$this->getRelationManagerLivewireData(), ...$manager::getDefaultProperties()])->key($manager);
}
```
`getRelationManagers()` of the page returns only History and Images so the five section managers are not rendered twice. Each section manager: a table with header `CreateAction` (modal, `->using()` calls the Action, never Eloquent create), `EditAction`, `DeleteAction`, all wired to the Actions of Pattern 10. Every manager carries `#[AccessRule(Audience::AdminOnly, ...)]` and `EnforcesRelationManagerAccessRule`; the `PanelInventory` observes each on a canary article of the owning resource's model [VERIFIED: tests/Support/PanelInventory.php:125-145, 235-246], so the canary article must satisfy `canViewForRecord` for them (they only call the static access check, they do not mount).

### Pattern 7: Retrospective get-or-create under concurrency

`pg_advisory_xact_lock(hashtextextended(?, 0))` is the project's idiom for serialising a create [VERIFIED: app/Domain/Tasks/Board/TaskBoard.php:45]. Use a per-project key (`retrospective:<project uuid>`) so unrelated projects do not queue and the project row is not locked (a `FOR UPDATE` on the project would block time-entry inserts through their FK check).

```php
// Source: design
DB::transaction(function () use ($actor, $project): RetrospectiveResult {
    DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['retrospective:'.$project->getKey()]);

    $live = KnowledgeArticle::query()->where('kind', ArticleKind::Retrospective->value)
        ->where('project_id', $project->getKey())->first();            // default scope excludes archived
    if ($live !== null) { return RetrospectiveResult::opened($live); }

    // selectable project (not archived, client not archived); a Done project IS allowed (see pitfalls)
    $article = app(SaveArticle::class)->create(... kind Retrospective, composed empty body, client+project ...);
    app(RetrospectiveOverviewBuilder::class)->write($article, $project, $actor);
    return RetrospectiveResult::created($article);
});
```
The partial unique index `knowledge_articles_one_live_retrospective` is the backstop if some other writer skips the lock. `ProjectResource` header gets one action whose label is "open" when a live retrospective exists and "create" otherwise (D-16); its body re-checks `RetrospectiveResource::canAccess()` because `/livewire/update` is public (same pattern as `changeStatusAction`, which does `abort_unless(ProjectResource::canAccess() && ..., 403)` [VERIFIED: ViewProject.php]).

### Pattern 8: Four fields composed into one body

`RetrospectiveSections` (pure class, no framework): `compose(array $sections): string` joins four fixed `## ` headings with the section text; `parse(string $body): array` splits on those exact heading lines; `locate(string $body, int $line): array{section: int, line: int}` maps a composed line to a section and the line inside it. The result is passed as the `body` of `ArticleInput::from()` to `SaveArticle`, so version rows, diff, guard, images and stale check are unchanged. The class must never write the `body_md` key or property (arch rule: only `SaveArticle` and `RedactVersion` may [VERIFIED: KnowledgeSeamTest.php:30-34]); it returns a string only.

Rules that make the round trip safe:
1. The fixed headings are constants in the class (they are stored data), not translated strings: a later change of a Czech wording in `lang/cs` must not orphan stored bodies. A unit test asserts the constants equal the lang labels so copy drift is caught.
2. A section whose text contains a line equal to any fixed heading is a field error on that section (the parse would otherwise split it).
3. After composing and normalising, verify through the same CommonMark parser that the body holds exactly four level-2 headings with the fixed texts; an unclosed code fence in a section would swallow the following headings (the normaliser treats an unclosed fence as code to the end [VERIFIED: MarkdownNormaliser class docblock "an unclosed fence are all recognised"]) and is refused with a field error on that section.
4. `normalise()` trims trailing blank prose lines and trailing spaces, so the property to test is `parse(normalise(compose(x))) == trim-normalised(x)`.

### Pattern 9: Time overview snapshot

> Superseded in part (PD-2): no `forProjectFinished()` variant; `TimeTotals::forProject` is reused unchanged and the running-timer behaviour is a documented limitation (see Open Questions (RESOLVED) Q4).

`TimeTotals::forProject()` counts a running entry at its elapsed time [VERIFIED: TimeTotals.php class docblock "a running one with the seconds from its start to $now"]; STATE.md lists "running timers excluded from the retrospective time overview" as a Phase 21 concern [VERIFIED: .planning/STATE.md Blockers/Concerns]. Add `forProjectFinished(Project, CarbonInterface)` next to `forProject()` that passes `TimeEntry::query()->where('time_entries.project_id', ...)->whereNotNull('time_entries.ended_at')` to the existing private `aggregate()` (so the four sums and their "they add up" invariant stay in one place) and returns the same shape with the estimate from `project_billing`. Definitions to document in the snapshot UI: worked = every finished entry; billed = finished, billable, `billing_state = 'billed'`; unbilled = finished, billable, `billing_state = 'unbilled'` (time held by a draft counts, as in TimeTotals); non-billable shown as the fourth figure so the numbers add up; estimate = the project estimate (null = "no estimate"); estimate-vs-actual delta computed at display. `RetrospectiveOverviewBuilder` calls it as the signed-in Admin (entries are Admin-only; a Partner reads zero rows) after asserting admin, writes the row, and stores `computed_at`. `RefreshRetrospectiveOverview` upserts the row under the hub lock, writes one `retrospective_overview_refreshed` activity row, and touches neither `version_no`, nor `edited_at`, nor the body. Archived retrospective: refuse. D-18's "computed on first open": compute inside `CreateRetrospective` (creation is the first open) and self-heal with the same builder if the row is missing when the view page loads.

### Pattern 10: Content-free activity for child rows

Explicit rows like `ArchiveArticle` writes [VERIFIED: ArchiveArticle.php:41-47]: `activity()->useLog($hub->getMorphClass())->performedOn($hub)->causedBy($actor)->event('incident_entry_added')->withProperties(['entry' => 'follow_up', 'entry_id' => $id])->log(...)`. Three events (added, changed, removed) plus `follow_up_task_created` and `retrospective_overview_refreshed`, each with an Czech label in `lang/cs/kokpit.php` next to `'article_archived' => 'Článek archivován'` [VERIFIED: lang/cs/kokpit.php:449]. `ActivityPresenter` renders only the event label and `attribute_changes`, never the properties payload [VERIFIED: ActivityPresenter.php docblock lines 17-19], so no content can surface there. Do **not** use a property key named `'reason'` in a knowledge file: an arch rule flags `withProperties` statements holding a `'reason' =>` key [VERIFIED: KnowledgeSeamTest.php:330-370].

### Pattern 11: Reusing the article pages for three more resources

Seven pages hard-code `KnowledgeArticleResource` and are `final` (View, Edit, Create, ListArticleVersions, ViewArticleVersion, CompareArticleVersions, plus `ManagesVersionActions` line 348) [VERIFIED: grep of `abort_unless(KnowledgeArticleResource::canAccess()` in all pages, and `protected static string $resource` in all]. Wave-1 refactor, with no behaviour change and the existing 35+ knowledge feature tests as the guard: replace `KnowledgeArticleResource::` by `static::getResource()::`, make the pages non-final, add small hooks (`formDataFor()`, `inputFor()`, `classificationFor()`), and make the sibling-page references in `ListArticleVersions::getNavigationItemActiveRoutePattern()` (`CompareArticleVersions::getRouteName()` and `ViewArticleVersion::getRouteName()`) resolve through the current resource's registered page classes, because a subclass registered under another resource has another route name [ASSUMED - confirm in the spike]. The static action helpers (`editAction`, `archiveAction`, `restoreAction`, `previewHtml`, the classification section, the editor attributes) move into a shared concern that every kind-resource uses; `KnowledgeArticleResource` keeps its public static API (tests call it).

The create screen is not worth generalising: `CreateKnowledgeArticle` is a 214-line final class tied to the folder/client/project query prefill; write a smaller `CreateIncident` page reusing the same concerns (`GuardsSecrets`, `HandlesImageUploads`, `RefusesFailedSaves`, `RethrowsDomainValidation`).

### Anti-Patterns to Avoid
- **Writing `body_md` for a retrospective anywhere but `SaveArticle`** (arch test fails; also skips guard and version).
- **Metadata on the edit screen's SaveArticle call:** a metadata-only change would be reported as `Unchanged` (no version) and silently dropped. Keep metadata in a separate modal action; the edit screen saves title, body and classification only.
- **Time figures or any money in the body, versions, activity or search text** (Pitfall 11 of the milestone research [CITED: .planning/research/PITFALLS.md:309-327]).
- **A global scope for hiding sub-pages:** hide by explicit `kind` filters in the lists; a global scope would also hide them from the hub, search (Phase 22) and the policy lookup [CITED: PITFALLS.md:316].
- **Locking the project row `FOR UPDATE` for the retrospective create** (blocks time-entry inserts via FK checks).
- **Copying the follow-up text into the task description automatically together with incident context** (Partner leak, see Pitfall 3).

## Don't Hand-Roll

| Problem | Don't Build | Use Instead | Why |
|---------|-------------|-------------|-----|
| Gap-free numbers | `MAX()+1`, PG sequence | `SequenceAllocator::next('incident:all')` | Row lock until commit; rollback returns the number [VERIFIED] |
| Create-once serialisation | try/catch around a unique violation as the only mechanism | advisory xact lock + partial unique index backstop | A failed insert aborts the PG transaction; the lock avoids the error entirely |
| One-press task | JS button disabling | row lock on the follow-up + unique `task_id` | Two tabs defeat any UI guard |
| Task creation | `Task::create()` | `CreateTask::handle()` | Numbering, board position, people, notifications, project checks |
| Time sums | New SQL over `time_entries` | `TimeTotals` (+ one finished-only method) | Single definition of the four sums and their invariant |
| Secret scan of row text | New regex set | `SecretScanner::scan()` | Folding, evasion handling, fail-closed on invalid UTF-8 |
| Markdown rendering | Another converter | `KnowledgeMarkdown` via `filament.knowledge.prose` | Arch test allows renderers only in `Support/` [VERIFIED: KnowledgeSeamTest.php:16-19] |
| Navigation group | New group | `InKnowledgeGroup` trait | Group already registered in the panel (`NavigationGroup::make(... 'knowledge.navigation_group')`) [VERIFIED: AdminPanelProvider.php:173-176] |
| Time zone list | Hand-typed list | `DateTimeZone::listIdentifiers()` | 419 identifiers incl. `Europe/Prague` [VERIFIED] |
| Duration display | `gmdate` | `DurationFormat::hoursMinutes()` | Used by `ProjectTimeStats` |
| HTML for the task description | String concatenation | escape + `<p>` then `RichText::clean` (via `TaskInput::description`) | `CreateTask` expects sanitised HTML |

**Key insight:** every hard part has an existing, tested seam. The risk is in how a new kind passes through seams built for `general`, so the plan should extend a seam once and prove it with that seam's own test style.

## Runtime State Inventory

Not a rename/refactor/migration phase (greenfield additions on an existing table). The only migration-like concern: existing `knowledge_articles` rows are all `general`; the new kind-conditional CHECKs hold for them (all new columns are NULL). `down()` of the migrations must refuse while incident, sub-page, retrospective or child rows exist, in the style of the Phase 19/20 migrations ("down() refuses with an exception while ... exists") [VERIFIED: 2026_11_26_000100 header].

## Common Pitfalls

### Pitfall 1: Secret guard does not cover row texts
**What goes wrong:** timeline entries, causes and actions are exactly where an Admin pastes log lines, IPs and tokens. The guard scans only the saved body [VERIFIED: SaveArticle.php docblock "scans the normalised body, never the title"], and D-02 gives rows no version path, so a secret typed into a row lands unscanned in plain columns.
**Why it happens:** SEC-01 says "every save", but D-01/D-02 moved the incident content out of the body.
**How to avoid:** see Open Question 1. Recommended: each row Action calls `SecretScanner::scan()` on the text; a Blocking finding refuses with rule and line (never the value); an Ambiguous finding follows the same acknowledge-then-mark-hub-sensitive path as the body, or is refused until the Admin acknowledges. Needs the owner's confirmation before it becomes a locked decision.
**Warning signs:** a row-text column with no scan call in its Action; tests that only prove the body path.

### Pitfall 2: Guard line numbers are meaningless in a four-field editor
**What goes wrong:** the guard reports a line of the *composed* body; the Admin sees four separate editors. `GuardsSecrets::saveAnyway()` also reads `$this->data['body']` to bind the acknowledgment hash [VERIFIED: GuardsSecrets.php:140-150], which does not exist on the retrospective form.
**How to avoid:** the retrospective page overrides the body source used by the trait (compose from the four fields before hashing) and maps each finding line through `RetrospectiveSections::locate()` to "section N, line M" in `guardFindingLines()`. Validation errors keyed `body` by `ArticleInput` (NUL, too long) must be re-keyed to the section fields.

### Pitfall 3: A task created from a follow-up can reach a Partner
**What goes wrong:** tasks of a client-visible project are visible to that client's Partner (`Task::constrainForPartner` limits to visible projects only [VERIFIED: Task.php:128-131]; `projects.client_visible` exists [VERIFIED: Project.php]). A prefilled description that carries incident internals would be readable by the client.
**How to avoid:** prefill title with the follow-up title, the description with the follow-up's own details only (never the incident title, number, body or a link to the hub), show a warning callout in the dialog when the chosen project is client-visible, and let the Admin edit before submit. Verify with a Partner-of-own-client test on the created task.

### Pitfall 4: Restoring an archived retrospective collides with a live one
**What goes wrong:** `RestoreArticle` sets `deleted_at = NULL`; if a new retrospective was created after the archive, the restore violates `knowledge_articles_one_live_retrospective` (SQLSTATE 23505) and the user sees a raw error [VERIFIED: RestoreArticle.php:37-41 has no conflict handling].
**How to avoid:** `RestoreArticle` catches the unique violation for kind retrospective (or checks first under the same advisory lock) and refuses with a Czech message naming the existing live retrospective's link.

### Pitfall 5: Prefilled project is a finished or archived project
**What goes wrong:** the incident links a Done project; the existing quick-create picker excludes Done projects (`Project::scopeOpen`, used by `TaskResource::projectOptions(openOnly: true)` which is `private` [VERIFIED: TaskResource.php:813]). A prefilled value missing from the options renders as blank/invalid.
**How to avoid:** build the dialog's options from `Project::selectable()->open()` yourself; if the incident's project is not among them, leave the field empty with a helper text instead of prefilling. For the **retrospective** do not apply `open()`: a retrospective is normally written for a finished project; require only `selectable()` (not archived, client not archived) to create, but allow opening an existing live one from any project page.

### Pitfall 6: Time zone entry
**What goes wrong:** the Admin types a wall-clock time and a zone; stored value is UTC. `DateTimePicker::timezone()` accepts a closure [VERIFIED: vendor/filament/forms/src/Components/DateTimePicker.php:547], and the app's Filament zone is `Europe/Prague` with UTC storage [VERIFIED: LocalisationServiceProvider.php `FilamentTimezone::set('Europe/Prague')`, config `'timezone' => 'UTC'`]. Edge cases verified in PHP this session: `2026-03-29 02:30` in `Europe/Prague` does not exist and becomes `03:30+02:00`; `2026-10-25 02:30` is ambiguous and resolves to `+01:00` (the later instant).
**How to avoid:** zone select above the time (default `Europe/Prague`), `->timezone(fn (Get $get) => $get('occurred_timezone'))`, validate the identifier against `DateTimeZone::listIdentifiers()` in the Action (the CHECK only bounds the shape), display through one `IncidentTime` presenter ("27. 11. 2026 14:05 Europe/Prague"). Test both DST cases and a zone far from Prague.

### Pitfall 7: Several editors on one screen
**What goes wrong:** `resources/js/knowledge-editor.js` enhances every matching field (it iterates `document.querySelectorAll(FIELD_SELECTOR)` and keeps image state per CodeMirror instance), but uses one module-level `doneTimer` and has only been exercised with one editor [VERIFIED: resources/js/knowledge-editor.js:589-590 (`querySelectorAll` over every field) and the `window.clearTimeout(doneTimer)` call in `showStatus`; the one-editor claim is an observation of the existing tests, not a proof]. Four editors share one `$imageUpload` property.
**How to avoid:** move the editor `extraAttributes` array out of `KnowledgeArticleResource::form()` into a shared static method used by all four fields; add a wiring test in the style of `ImageEditorWiringTest` for four fields; keep the single preview tab showing the composed body.

### Pitfall 8: Route walk, panel inventory and canaries are hard-coded
**What goes wrong:** `ChannelProbe::walkUrl` fails the walk for any route parameter it does not know, and special-cases the `version` parameter only for `filament.admin.resources.knowledge-articles.version` [VERIFIED: ChannelProbe.php:975-979]; `walkResourceMap` has one `knowledge-articles` row with a general canary article [VERIFIED: ChannelProbe.php:1159]; `PanelInventory::requestUrl` calls `getUrl('index')` for every resource [VERIFIED: PanelInventory.php:164-166], which a resource without an index page cannot answer.
**How to avoid:** a dedicated declaration task (see checklist below): canary articles of each new kind per side, three `walkResourceMap` rows, the `version` parameter rule extended to the three new version routes, and a `requestUrl` special case for `IncidentPageResource` (opens on the canary sub-page's view page).

### Pitfall 9: Lists that forget the kind filter
**What goes wrong:** a sub-page or retrospective shows up in the article list, the client/project Knowledge tabs or folder counts. Today every list filters `kind = general` by hand (`KnowledgeArticleResource`, `ProjectKnowledgeRelationManager`, `FolderTree`) [VERIFIED: KnowledgeArticleResource.php:124, ProjectKnowledgeRelationManager.php `where('knowledge_articles.kind', ArticleKind::General->value)`, FolderTree.php:77].
**How to avoid:** the new lists filter their own kind; add one test that creates one row of every kind and asserts each list, both Knowledge tabs and the folder tree show only their own (INC-03, success criterion 3).

### Pitfall 10: Cross-incident row tampering
**What goes wrong:** a Livewire request names a row id that belongs to another incident (or a general article) while mounted on incident A.
**How to avoid:** every row Action takes the hub and the row id and re-reads the row with `where incident_id = hub id` under the hub lock; the composite FK makes a wrong-kind parent impossible in the database; relation manager queries are scoped by the relationship.

### Pitfall 11: Free-text columns and the `'body_md' =>` arch scan
**What goes wrong:** the arch test flags any array key `'body_md' =>`, `'version_no' =>` or `'redaction_no' =>` outside the reviewed writers [VERIFIED: KnowledgeSeamTest.php:244-263]. A child table column or fixture key with one of those names fails the build.
**How to avoid:** name child columns `text`, `title`, `details`; fixtures that need a body for an incident go through `SaveArticle`/`KnowledgeFixtures`, which already live where the scan allows.

## Code Examples

Verified patterns from this repository:

### Allocator contract (do not call outside a transaction)
```php
// Source: app/Domain/Shared/Sequences/SequenceAllocator.php:41-47 (read this session)
public function next(string $scopeKey): int
{
    if (DB::transactionLevel() === 0) {
        throw new LogicException('SequenceAllocator::next() must run inside the caller\'s transaction.');
    }
```

### Advisory transaction lock idiom
```php
// Source: app/Domain/Tasks/Board/TaskBoard.php:45
DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [self::LOCK_KEY]);
```

### Extending the single create seam (the exact lines to generalise)
```php
// Source: app/Domain/Knowledge/Actions/SaveArticle.php:95-97 and 110-117
public function create(User $actor, ArticleInput $input, bool $acknowledge = false): SaveResult
{
    Gate::forUser($actor)->authorize('create', KnowledgeArticle::class);
    // ...
    $article->forceFill([
        'kind' => ArticleKind::General,
        'title' => $input->title,
```
Recommended change: keep `create()` as a one-line delegate to a new `createOfKind(User, ArticleKind, ArticleInput, array $extraColumns, bool $acknowledge)`; `$extraColumns` is built only by `CreateIncident`/`CreateIncidentPage`/`CreateRetrospective` from typed value objects (`IncidentDetails`, page type, parent id + `parent_kind`), never from request arrays.

### Hub-row Action skeleton (cause example)
```php
// Source: design; shape copied from ArchiveArticle (authorise, lock via scoped query, explicit activity row)
public function add(User $actor, KnowledgeArticle $hub, CauseState $state, string $text): IncidentCause
{
    Gate::forUser($actor)->authorize('update', $hub);
    $text = IncidentText::clean($text, max: 2000);              // trim, NUL refusal, length -> ValidationException

    return DB::transaction(function () use ($actor, $hub, $state, $text): IncidentCause {
        $locked = KnowledgeArticle::query()->where('kind', ArticleKind::Incident->value)
            ->whereKey($hub->getKey())->lockForUpdate()->firstOrFail();   // archived hub = not found
        $this->guard->assertClean($text);                                   // Open Question 1
        $cause = (new IncidentCause)->forceFill(['incident_id' => $locked->getKey(), 'state' => $state->value, 'text' => $text]);
        $cause->save();
        $this->activity($actor, $locked, 'incident_entry_added', ['entry' => 'cause', 'entry_id' => $cause->getKey()]);
        return $cause;
    });
}
```

### Finished-only totals (one new public method beside `forProject`)
```php
// Source: design on TimeTotals.php:57-65 (forProject) and :160 (private aggregate)
public function forProjectFinished(Project $project, CarbonInterface $now): array
{
    $estimate = ProjectBilling::query()->where('project_id', $project->getKey())->value('estimate_seconds');

    return [
        ...$this->aggregate(
            TimeEntry::query()->where('time_entries.project_id', $project->getKey())->whereNotNull('time_entries.ended_at'),
            $now,
        ),
        'estimate' => $estimate === null ? null : (int) $estimate,
    ];
}
```

## State of the Art

| Old Approach | Current Approach | When Changed | Impact |
|--------------|------------------|--------------|--------|
| Research suggested a nested `IncidentPageResource` and a `retrospective_time_overviews` row written at creation | Plain resource without index; snapshot written at creation and on Refresh | This phase | Fewer route-walk parameters, same hidden-from-lists behaviour |
| Research said incident sections inside the Markdown body | Structured rows in own tables (D-01) | Phase 21 discussion | Follow-ups filterable and convertible; rows need their own secret-scan decision |
| Research proposed `client_access` column | Phase 18 shipped `client_visible` plus CHECKs | Phase 18 | No change needed; sub-pages and retrospectives are already unshareable by CHECK |

**Deprecated/outdated:**
- `.planning/research/ARCHITECTURE.md` column names (`client_access`, `incident_hub`) differ from the shipped schema; the migrations are authoritative.

## Assumptions Log

| # | Claim | Section | Risk if Wrong |
|---|-------|---------|---------------|
| A1 | A stored generated column inside a composite FK is avoidable; the plain `parent_kind` column design is sufficient | Pattern 1 | Low - the plain column is standard SQL; only the rejected alternative is unverified |
| A2 | Subclassing the ported article pages under another resource needs the sibling-page route names resolved dynamically (`getNavigationItemActiveRoutePattern`, redirect helpers) | Pattern 11 | Medium - if Filament resolves them per resource automatically the refactor is smaller; if not, one more hook is needed. Confirm in a Wave-1 spike |
| A3 | `Livewire::make()` embedding of relation managers inside `content()` keeps each manager's actions, modals and notifications working when five of them sit on one page | Pattern 6 | Medium - the vendor tab builder uses the same construct, but five stacked managers are unproven; fallback is the default tabs (changes only layout, not data) |
| A4 | The editor script copes with four `MarkdownEditor` fields on one page (one shared `doneTimer`, per-CodeMirror image state) | Pitfall 7 | Medium - image insertion status may flicker or target the wrong field; needs a wiring test and possibly a small JS fix |
| A5 | Row texts should be secret-scanned (Blocking refused, Ambiguous acknowledged) | Pitfall 1 / Open Question 1 | High - owner decision; either extra friction (IPs are Ambiguous in timelines) or an unscanned storage path |
| A6 | Running timers are excluded from the overview (STATE.md concern) and "billed/unbilled" follow TimeTotals' definitions with non-billable as a fourth figure | Pattern 9 | Medium - owner may prefer including the running entry; the finished-only method makes either one line |
| A7 | `affected_system` required (1-200 chars) and follow-up status set `open/done/cancelled` | Pattern 1/2 | Low - discretion items; CHECKs are cheap to change before release |
| A8 | An archived hub is read-only for all child actions and archiving does not cascade to sub-pages | Pattern 5 | Low-medium - UX decision for the UI-SPEC |
| A9 | Child models do not log through the allowlist; explicit hub rows are enough for D-02 | Pattern 10 | Low - if the owner wants per-row history, switch the models to `LogsAllowlistedActivity` and extend the registries |

## Open Questions (RESOLVED)

All five questions are resolved by the owner: Q1, Q3 and Q4 at planning time (decisions PD-1, PD-3 and PD-2 of the plans), Q2 and Q5 confirmed on 2026-11-28. Planning decision PD-4 of the plans traces to Q2 and Q5 and to the confirmations listed after them.

1. **Secret guard on row texts (highest priority)** - RESOLVED (PD-1)
   - What we know: the guard runs only on the body; D-02 forbids versions for rows; SEC-01 reads "every save"; timeline text is the likeliest place for pasted logs and IPs (IP addresses are Ambiguous in the scanner, so acknowledgments would be frequent).
   - Resolution: row texts of an incident (causes, timeline, actions, follow-ups) are scanned like the article body; Blocking findings refuse the save, Ambiguous ones go through the acknowledge-and-mark-hub-sensitive path (plans 21-08 and 21-11).

2. **Archived hub behaviour and sub-page archiving** - RESOLVED (owner, 2026-11-28; PD-4)
   - What we know: nothing cascades; sub-pages have their own archive/restore through `ArchiveArticle`.
   - Resolution: an archived incident hub is read-only (no row change, no metadata change, no new sub-page); archiving does NOT cascade to its sub-pages, which keep their own archive and restore and stay reachable from the hub (plans 21-07, 21-08, 21-09, 21-11, 21-14).

3. **Task from a follow-up and Partner visibility** - RESOLVED (PD-3)
   - Resolution: the created task never gets incident context added automatically; the dialog warns, and does not block, when the chosen project is client-visible (plans 21-09 and 21-13).

4. **Running timers in the overview** (STATE.md concern) - RESOLVED (PD-2)
   - Resolution: the overview reuses `TimeTotals::forProject` unchanged; there is no finished-only variant (Pattern 9's `forProjectFinished` is superseded). A running timer counts with its elapsed time up to the snapshot's computation time, a documented limitation shown as a note on the overview. The overview stays free of rates, prices and amounts (plans 21-10 and 21-12).

5. **Tags on incidents** - RESOLVED (owner, 2026-11-28; PD-4)
   - Resolution: incident classification is client, project and tags, with NO folder (the database already forbids a folder for non-general kinds); sub-pages and retrospectives take no classification (plans 21-01, 21-02, 21-06).

Further owner confirmations of 2026-11-28 (part of PD-4 or binding on the plans):
- `affected_system` is required (1 to 200 characters); follow-up status is open, done or cancelled.
- Assumption A3 fallback: the hub keeps four separate Filament sections (Causes, Timeline, Actions taken, Follow-ups) per D-06, each embedding its manager as its own Livewire component; a tab layout is NOT approved (plan 21-11, R-21-11-5).
- Sharing an incident with a client is out of scope (INC-07 is v2): `client_visible` is allowed only on general articles (plan 21-01).

## Environment Availability

| Dependency | Required By | Available | Version | Fallback |
|------------|------------|-----------|---------|----------|
| DDEV | All tests, migrations (run after merge) | yes | v1.25.6 | — |
| Host PHP CLI | php -l, scratch checks | yes | 8.6.0 (project requires ^8.5 [VERIFIED: composer.json]; DDEV runs the project's PHP) | — |
| Node | Frontend assets (editor script change, if any) | yes | v24.22.1 | — |
| PostgreSQL 18 | Schema, advisory locks, partial indexes | via DDEV (not probed from the host: no DB on the host per the project memory note) | per research | — |
| New external packages | — | none needed | — | — |

**Missing dependencies with no fallback:** none. **Missing with fallback:** none. Migrations and the full suite run only after the merge into the HEAD branch, in DDEV (CLAUDE.md); in a worktree only Pint and DB-free static checks run.

## Validation Architecture

### Test Framework
| Property | Value |
|----------|-------|
| Framework | Pest ^5.3 on PHPUnit 13 (Larastan level 8, Pint) [VERIFIED: composer.json, 20-VALIDATION.md] |
| Config file | `phpunit.xml`, `tests/Pest.php` (suites Unit, Arch, Feature, Isolation, Concurrency, Audit) |
| Quick run command | `ddev exec vendor/bin/pest tests/Feature/Knowledge/<File>Test.php` |
| Full suite command | `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` plus `ddev exec vendor/bin/pest --testsuite=Audit` (no `--parallel`) |

### Phase Requirements to Test Map
| Req ID | Behavior | Test Type | Automated Command | File Exists? |
|--------|----------|-----------|-------------------|-------------|
| INC-01 | Create incident with time + zone, severity, status, system; list shows them in the incident zone; DST gap/overlap and a far zone | feature | `pest tests/Feature/Knowledge/CreateIncidentTest.php` | Wave 0 |
| INC-01 | Schema: kind-conditional CHECKs, enum CHECKs, composite kind FKs, `UNIQUE (id, kind)` | schema | `pest tests/Feature/Schema/KnowledgeTablesTest.php` | extend |
| INC-02 | Add/change/remove cause, timeline, action, follow-up; content-free activity; cross-incident id refused; archived hub refused | feature | `pest tests/Feature/Knowledge/IncidentEntriesTest.php` | Wave 0 |
| INC-03 | Sub-page creation, type order on the hub, absent from article list, incident list, client/project tabs, folder tree | feature | `pest tests/Feature/Knowledge/IncidentPagesTest.php` | Wave 0 |
| INC-04 | Numbers `INC-0001..` gap-free and unique under parallel creation; refused save consumes none; rollback returns the number | concurrency | `pest tests/Concurrency/IncidentNumberConcurrencyTest.php` (+ `incident-worker.php`) | Wave 0 |
| INC-05 | Task created once with copied title/description/due date; later task edits leave the follow-up unchanged; second press (same and parallel) returns the same task; task delete nulls the link and allows a new task | feature + concurrency | `pest tests/Feature/Knowledge/IncidentFollowUpTaskTest.php tests/Concurrency/FollowUpTaskConcurrencyTest.php` | Wave 0 |
| INC-06, RETRO-04 | Partner of the own client sees no incident, sub-page, retrospective, overview, relation manager or route | isolation | `pest tests/Isolation/IncidentVisibilityTest.php` and `pest tests/Isolation/RouteWalkTest.php tests/Isolation/CanaryRegistryTest.php` | Wave 0 + extend |
| RETRO-01 | Button creates, second press opens same; two parallel creators leave one live row, one version, one overview; archive then create works; restore conflict refused | feature + concurrency | `pest tests/Feature/Knowledge/CreateRetrospectiveTest.php tests/Concurrency/RetrospectiveCreateConcurrencyTest.php` | Wave 0 |
| RETRO-02 | Compose/parse round trip, heading injection, unclosed fence, normaliser stability, four fields save through `SaveArticle` | unit + feature | `pest tests/Unit/Knowledge/RetrospectiveSectionsTest.php tests/Feature/Knowledge/EditRetrospectiveTest.php` | Wave 0 |
| RETRO-03 | Figures add up, running entry excluded, no money column or text, nothing of it in body/versions/activity, Refresh updates `computed_at` and no version, age shown | unit + feature | `pest tests/Unit/TimeTracking/TimeTotalsFinishedTest.php tests/Feature/Knowledge/RetrospectiveTimeOverviewTest.php` | Wave 0 |
| NAV-01 | Knowledge group holds three entries in order, Partner sees none | feature | `pest tests/Feature/Knowledge/KnowledgeNavigationTest.php` | Wave 0 |
| All | Czech copy pinned; arch seams hold (no new `body_md` writer, models declared, no raw Blade echo) | feature + arch | `pest tests/Feature/Knowledge/KnowledgeLangTest.php tests/Arch/KnowledgeSeamTest.php tests/Arch/ModelDeclarationTest.php` | extend |
| All | Partner matrix and access audit | audit | `pest --testsuite=Audit` | extend |

### Sampling Rate
- **Per task commit:** the single relevant test file in DDEV after the merge; in a worktree only Pint and `php -l`/grep gates (CLAUDE.md).
- **Per wave merge:** `pest --testsuite=Arch,Unit` plus the wave's Feature files and `tests/Feature/Schema/KnowledgeTablesTest.php tests/Feature/Schema/SchemaConventionsTest.php`.
- **Phase gate:** full suite and Audit suite green, then `ddev exec vendor/bin/phpstan analyse` and `scripts/check-sensitive.sh`, before `/gsd-verify-work`.

### Wave 0 Gaps
- [ ] `tests/Support/KnowledgeFixtures.php` - add `incident()`, `incidentPage()`, `retrospective()` (rows must satisfy the new CHECKs; written inside a system run).
- [ ] `tests/Concurrency/incident-worker.php`, `followup-task-worker.php`, `retrospective-worker.php` - process workers behind the shared start barrier, refusing to run unless the database name ends in `_test` (copy the `knowledge-save-worker.php` header contract).
- [ ] Canary rows and declarations (checklist below) so the Isolation and Audit suites do not fail on unknown models/slugs.
- [ ] Concurrency tests have no `RefreshDatabase` wrapper (workers are other processes); follow the cleanup discipline of `KnowledgeSaveConcurrencyTest` (the version table is guarded by triggers: disable inside one transaction, delete own rows, re-enable, assert none disabled).

### Declaration ripple checklist (each new item needs these in the same PR)
| Item | Where |
|------|-------|
| 5 new models (`IncidentCause`, `IncidentTimelineEntry`, `IncidentAction`, `IncidentFollowUp`, `RetrospectiveTimeOverview`) | `AccessServiceProvider` (`Gate::policy(..., AdminOnlyPolicy::class)`), `MorphMap` aliases (snake_case, HasUuids), `tests/Support/PartnerMatrix.php` `adminOnlyModels()`, `tests/Support/ChannelMatrix.php`, `tests/Support/CanaryRegistry.php` (fixture, needles, id list), `tests/Isolation/CanaryRegistryTest.php`, `tests/Arch/ModelDeclarationTest.php` (both lists) [VERIFIED by the `KnowledgeArticleVersionImage` grep: AccessServiceProvider:171, MorphMap:109, PartnerMatrix:528, ChannelMatrix:188, CanaryRegistry:170/658, CanaryRegistryTest:141, ModelDeclarationTest:92] |
| 3 new resources (`IncidentResource`, `IncidentPageResource`, `RetrospectiveResource`) | `PartnerMatrix::panelClasses()` (Admin true, Partner false, reason), `#[AccessRule(Audience::AdminOnly)]` on each, `ChannelProbe::walkResourceMap` slugs, `walkUrl` `version` rule, `PanelInventory::requestUrl` for the no-index resource |
| Relation managers (causes, timeline, actions, follow-ups, sub-pages) | `#[AccessRule]`, `PartnerMatrix::panelClasses()` rows, listed in the resource's `getRelations()` so `PanelInventory::relationManagers()` finds them |
| New activity events | `lang/cs/kokpit.php` event labels |
| New logged attributes on `KnowledgeArticle` | `ActivityAllowlistColumnsTest` (real columns) |
| Czech copy | `lang/cs/knowledge.php`, `lang/cs/enums.php` (`article_kind` already has the three labels [VERIFIED: enums.php:321-326]), pinned in `KnowledgeLangTest` |

## Security Domain

`security_enforcement` is enabled in `.planning/config.json` (ASVS level 1, block on high).

### Applicable ASVS Categories
| ASVS Category | Applies | Standard Control |
|---------------|---------|-----------------|
| V2 Authentication | no (no new auth surface) | existing panel login |
| V3 Session Management | no | existing |
| V4 Access Control | yes | `AdminOnlyPolicy` per model, `DeniesPartners` scope (`WHERE 1 = 0` for Partners), `#[AccessRule(AdminOnly)]` per resource/manager, 403 on mount, action bodies re-check access (public `/livewire/update`) |
| V5 Input Validation | yes | Enum CHECKs, tz identifier allow-list, length limits, NUL-byte refusal (as `ArticleInput`), UUID format checks, due date `Y-m-d`, `CASE` ordering built from enum values only |
| V6 Cryptography | no | none introduced |
| V7 Error Handling and Logging | yes | content-free activity rows; database failures surface as `ArticleWriteFailed` (SQLSTATE only); no row text in exceptions |
| V8 Data Protection | yes | secret guard on bodies and (recommended) row texts; time overview Admin-only and outside the body/versions/search; no money columns |
| V12/V13 Files and API | no new files or endpoints (images reuse Phase 20) | — |

### Known Threat Patterns for this stack
| Pattern | STRIDE | Standard Mitigation |
|---------|--------|---------------------|
| Partner reads incident/retrospective/time via URL, relation manager, search, version route | Information disclosure | Deny-all model scope + policy + access rule; canary tests per channel; route walk |
| IDOR on child rows (row id of another incident via Livewire) | Tampering / Disclosure | Re-read row by `incident_id` under hub lock; composite kind FK |
| Time or rates leaking through the body, versions, activity or search text | Information disclosure | Separate Admin-only table; arch/schema test: no money columns; test that body, versions and activity hold none of the figures |
| Task from a follow-up exposing internal text to a client's Partner | Information disclosure | No auto-added incident context, warning callout, Partner test |
| Double-submit creating two tasks / two retrospectives / duplicate numbers | Tampering (integrity) | Row lock / advisory lock + unique indexes + sequence row lock; concurrency tests |
| Stored XSS via row text, titles, sub-page titles | Tampering | Row text rendered by Filament columns (escaped); Markdown only through `KnowledgeMarkdown`; task description through `RichText::clean` after escaping |
| Secret pasted into a row or title | Information disclosure | `SecretScanner` on row text (Open Question 1); titles remain unscanned by existing decision D-02 of Phase 18 |
| Mass assignment of kind, number, task link | Tampering | No fillable; `forceFill` only in Actions with typed inputs; `kind` frozen by trigger |
| Activity log content leakage | Information disclosure | Allowlisted attributes only (no `affected_system`, no titles); explicit rows carry ids and enum values; no `'reason'` key |

## Suggested Decomposition (for the planner; waves are a recommendation)

1. **Wave 1 (schema + seam + declarations, nothing user-visible):** migrations (article columns and constraints, child tables, overview table), enums, models, `AccessServiceProvider`/`MorphMap`, `KnowledgeArticle` casts and logged attributes, declaration files and canaries, `KnowledgeFixtures`, schema tests; `SaveArticle::createOfKind`; page refactor to `static::getResource()` with existing tests as the guard; `TimeTotals::forProjectFinished`.
2. **Wave 2 (incidents):** `CreateIncident`, `UpdateIncidentDetails`, `IncidentResource` list/create/view/edit/version pages, row Actions and relation managers, hub `content()` layout, sub-page Action and `IncidentPageResource`, follow-up task Action, concurrency tests.
3. **Wave 3 (retrospectives):** `RetrospectiveSections`, `CreateRetrospective`, overview builder and refresh, `RetrospectiveResource` with the four-field edit screen, project header action, `RestoreArticle` conflict guard, concurrency test.
4. **Wave 4 (closing):** NAV-01 ordering, Czech copy and `KnowledgeLangTest`, Isolation/Audit suites, route walk teaching, UI polish per the UI-SPEC (this phase has a UI hint).
Run a **spike task first in Wave 1** for A2/A3: one sub-page resource reusing the refactored version pages, and one hub with two embedded relation managers.

## Sources

### Primary (HIGH confidence)
- Repository files read this session: `database/migrations/2026_11_25_000100_create_knowledge_articles_table.php`, `2026_11_26_000100_*`, `2026_11_27_000100_*` (header), `2026_10_07_000100_create_number_sequences_table.php`, `2026_10_29_000200_link_signal_tasks_to_tasks.php`, `create_project_billing_table.php`; `app/Domain/Knowledge/**` (SaveArticle, ArchiveArticle, RestoreArticle, ArticleInput, ArticleClassification, ArticleKind, KnowledgeArticle, MarkdownNormaliser header, SecretScanner header); `app/Domain/Shared/Sequences/SequenceAllocator.php`; `app/Domain/Tasks/Actions/CreateTask.php`, `TaskInput.php`, `Task.php`; `app/Domain/TimeTracking/Queries/TimeTotals.php`, `Models/TimeEntry.php`; `app/Domain/Tasks/Board/TaskBoard.php`; `app/Filament/Resources/KnowledgeArticleResource.php` and its Pages and Concerns; `ProjectResource/Pages/ViewProject.php`, `Widgets/ProjectTimeStats.php`; `TaskResource.php` (quickCreateAction, projectOptions); `app/Providers/AccessServiceProvider.php`, `LocalisationServiceProvider.php`, `Filament/AdminPanelProvider.php` (navigation groups, discovery); `tests/Arch/KnowledgeSeamTest.php`, `ModelDeclarationTest.php`, `ActivityAllowlistTest.php`; `tests/Support/PartnerMatrix.php`, `ChannelProbe.php`, `PanelInventory.php`, `CanaryRegistry.php`, `KnowledgeFixtures.php`, `AuditDeclaration.php`; `tests/Concurrency/KnowledgeSaveConcurrencyTest.php`, `knowledge-save-worker.php`, `TaskNumberConcurrencyTest.php`; `resources/js/knowledge-editor.js`.
- Vendor source read this session: `vendor/filament/filament/src/Resources/Pages/ViewRecord.php` (content()), `Pages/Concerns/HasRelationManagers.php`, `Resource/Concerns/HasNavigation.php`, `Resource/Concerns/BelongsToParent.php`, `ParentResourceRegistration.php`, `vendor/filament/forms/src/Components/DateTimePicker.php` (timezone()).
- `composer.lock`, `composer.json`, `.planning/config.json`, `.planning/STATE.md`, `.planning/ROADMAP.md`, `.planning/REQUIREMENTS.md`, `21-CONTEXT.md`, `20-PATTERNS.md`, `20-VALIDATION.md`.
- PHP runs this session: DST behaviour of `Europe/Prague` on 2026-03-29 and 2026-10-25, `DateTimeZone::listIdentifiers()` count.

### Secondary (MEDIUM confidence)
- Filament 5.x docs, relationship managers page: `hasCombinedRelationManagerTabsWithContent()`, `getContentTabPosition()`, `getTabComponents()`, custom `content()` composition [CITED: filamentphp.com/docs/5.x/resources/managing-relationships].
- Filament 5.x docs, nesting page: `$parentResource`, `getParentResourceRegistration()`, relationship naming [CITED: filamentphp.com/docs/5.x/resources/nesting]; the docs did not say whether a nested resource may omit the index page (the vendor source did, for non-nested resources).
- `.planning/research/ARCHITECTURE.md`, `PITFALLS.md`, `SUMMARY.md` (milestone research, partly superseded by shipped schema).

### Tertiary (LOW confidence)
- None used as a basis for a recommendation; unverified items are in the Assumptions Log.

## Metadata

**Confidence breakdown:**
- Standard stack: HIGH - no new packages; versions read from the lock file.
- Architecture: HIGH for schema, numbering, locking and security seams (all read); MEDIUM for the page-reuse refactor and embedded relation managers (A2, A3).
- Pitfalls: HIGH for items tied to a verified file and line; MEDIUM for the multi-editor behaviour (A4).

**Research date:** 2026-11-27
**Valid until:** 2026-12-27 (stable internal codebase; re-check if Phase 22 or a Filament upgrade lands first)
