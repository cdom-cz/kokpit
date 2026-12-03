---
phase: 21-incidents-and-retrospectives
plan: 11
subsystem: ui
tags: [filament, livewire, relation-manager, incidents, secret-guard, partner-matrix]
status: complete

requires:
  - phase: 21-incidents-and-retrospectives
    provides: "21-06 IncidentResource, hub page and metadataFields(); 21-07 UpdateIncidentDetails and IncidentDetails; 21-08 ChangeIncident{Causes,Timeline,Actions,FollowUps} and IncidentEntryGuard; 21-03 Czech copy"
provides:
  - "The incident hub as the post-mortem screen: metadata block, then the sections Priciny, Casova osa, Provedene kroky and Nasledne ukoly, then the description, then the history and images tabs"
  - "Four final relation managers (causes, timeline, actions taken, follow-ups) embedded one per section, each with inline add, edit and delete through the 21-08 Actions"
  - "GuardsEntrySecrets concern: screen side of the entry secret guard (locked findings and refused hash, one-time acknowledgment bound to the refused texts) and the shared write path changeEntry()"
  - "KnowledgeArticle::causes(), timelineEntries(), actionsTaken(), followUps()"
  - "ViewIncident editDetails dialog for the metadata, no version written"
affects: [21-13, 21-14, 21-15, 21-16]

tech-stack:
  added: []
  patterns:
    - "A page embeds relation managers in its own Sections with Livewire::make(manager, getRelationManagerLivewireData() + getDefaultProperties()) inside content(), and getRelationManagers() drops them from the tab strip"
    - "Plain Filament Actions (not CreateAction/EditAction/DeleteAction) whose body calls a domain Action through one guarded helper, so no Eloquent write and no vendor relation authorisation is involved"
    - "Table heading suppressed through getTableHeading() returning an empty string when a surrounding Section already carries the title"

key-files:
  created:
    - app/Filament/Resources/IncidentResource/Concerns/GuardsEntrySecrets.php
    - app/Filament/Resources/IncidentResource/RelationManagers/IncidentCausesRelationManager.php
    - app/Filament/Resources/IncidentResource/RelationManagers/IncidentTimelineRelationManager.php
    - app/Filament/Resources/IncidentResource/RelationManagers/IncidentActionsRelationManager.php
    - app/Filament/Resources/IncidentResource/RelationManagers/IncidentFollowUpsRelationManager.php
    - tests/Feature/Knowledge/IncidentHubSectionsTest.php
  modified:
    - app/Domain/Knowledge/Models/KnowledgeArticle.php
    - app/Filament/Resources/IncidentResource.php
    - app/Filament/Resources/IncidentResource/Pages/ViewIncident.php
    - tests/Support/PartnerMatrix.php
    - lang/cs/knowledge.php
    - tests/Feature/Knowledge/KnowledgeLangTest.php

key-decisions:
  - "The A3 spike was answered in code, not by a run: the hub uses Livewire::make() inside Section::schema() exactly as the vendor tab builder does; the Blade-level fallback of R-21-11-5 was not needed in code and no view file was created. It is unverified until the first DDEV run (see Issues Encountered)"
  - "Managers use plain Filament Action instances named create, edit and delete instead of CreateAction, EditAction and DeleteAction: those vendor actions run their own relation save and policy checks that the plan forbids (the write is only ever the 21-08 Action)"
  - "The refused hash is computed on the screen from the typed field values (IncidentEntryGuard::hash of the guarded fields), not taken from the exception, because the Action scans only the changed fields on an update while the screen binds the acknowledgment to all guarded fields of the dialog"
  - "getRelations() lists history and images first and the four section managers after them, so the tab keys of history and images stay 0 and 1 after getRelationManagers() drops the section managers"
  - "An acknowledged write dispatches incident-hub-changed, and the hub page listens and refreshes its record, so the sensitive badge of the metadata block updates without a reload"

patterns-established:
  - "changeEntry(): Admin check, guarded write, field errors mapped to mountedActions.0.data.<field>, a missing row or archived hub or write failure as a danger notification with the dialog kept open, outcome notification added/saved/unchanged/deleted"

requirements-completed: [INC-02, INC-06]

duration: 70min
completed: 2026-11-28
commits: 3
plan_head_before: b3d8fc1b17782f3c65e579df188b222ea973511e
plan_head_after: c7a098f1894bf29789f2e15ecd05c8535393dc69
actuals:
  tokens: 33000
  tasks: 3
  commits: 3
---

# Phase 21 Plan 11: Incident hub post-mortem sections Summary

**The incident hub now shows the metadata block, four separate sections (causes, timeline, actions taken, follow-ups) each embedding its own relation manager with inline add, edit and delete through the guarded 21-08 Actions, then the description, plus a metadata dialog that writes no version.**

## Performance

- **Tasks:** 3 of 3 (1 tracer, 2 auto)
- **Files:** 6 created, 6 modified
- **Verification state:** worktree only. `php -l` on every touched PHP file, `pint --test` (passes on all new and changed files except `IncidentResource.php`, which reports the three style fixers that also fire on the untouched `KnowledgeArticleResource`, see 21-06), the plan greps, `scripts/check-sensitive.sh` on the test file, and the pre-commit hook (sensitive-content, gitleaks) on every commit. No Pest run, no migration, no browser check happened here (project rule: worktree). The tracer gate was therefore verified at the static level only; every Pest command of the plan runs after the wave 3 merge.

## Accomplishments

- **Hub layout (R-21-11-4, D-06).** `ViewIncident::content()` builds the schema from `IncidentResource::metadataComponents()`, one `Section` per entry of a `SECTIONS` map (causes, timeline, actions, follow_ups), `IncidentResource::descriptionComponents()` and the relation-manager tabs. Each section holds `Livewire::make($manager, [...getRelationManagerLivewireData(), ...getDefaultProperties()])->key($manager)` built lazily as the vendor tab builder builds it. `getRelationManagers()` removes the four section managers from the tab strip, so history and images stay the only tabs. `IncidentResource::infolist()` now composes the same two builders, so nothing about the old hub changed.
- **Four managers (R-21-11-2).** All final, `#[AccessRule(Audience::AdminOnly)]`, `EnforcesRelationManagerAccessRule`, `isReadOnly(): false`, table heading suppressed (the section carries the title), no pagination. Causes: state badge and wrapped text, ordered by creation. Timeline: time through `IncidentTime::format` in the hub's zone, ordered by time; the dialog picker uses the hub's zone and shows it as a hint. Actions taken: text and optional time, rows with a time first (PostgreSQL sorts a missing value last in an ascending order). Follow-ups: title, one-line details, due date, status badge; open first, then by due date; `SelectFilter::make('status')` and an `overdue` toggle (open and due before today in the hub's zone). Every create, edit and delete is a call of the matching `ChangeIncident*` Action through `changeEntry()`; every action is hidden for an archived hub.
- **Guard concern (R-21-11-3, PD-1).** `GuardsEntrySecrets` holds `#[Locked] entryGuardFindings` (field, rule, line, severity; never text) and `#[Locked] refusedEntryHash`. `runEntryGuarded()` grants the acknowledgment only when the toggle was on and the hash of the submitted guarded fields equals the stored refused hash, clears the state on success and on refusal stores the findings (and the hash only when no finding is Blocking) and halts the action so the dialog stays open with the typed text. `entryGuardComponents()` returns the danger callout, the warning callout and the `acknowledge_secret` toggle (visible only while an acknowledgeable refusal is stored); each callout lists one line per finding with the field label, the rule label and the line, through the existing `filament.knowledge.guard-findings` view. Opening a dialog clears the stored state through `fillForm()`.
- **Details dialog (R-21-11-6).** `editDetails` header action after the edit button: `IncidentResource::metadataFields()`, filled from the record (time shown in the incident's zone), body re-checks `IncidentResource::canAccess()`, calls `UpdateIncidentDetails::handle()` with `IncidentDetails::from()`, field errors under the dialog fields, notifications `details_saved` or `details_unchanged`, hidden for an archived incident.
- **Declarations (R-21-11-7, D-19, INC-06).** Four rows in `PartnerMatrix::panelClasses()`; the four managers are in `IncidentResource::getRelations()` so the panel registry and `PanelInventory` see them.
- **Tests.** `tests/Feature/Knowledge/IncidentHubSectionsTest.php`, 28 cases written, none run here: hub order, add/edit/delete in all four managers, field errors, Blocking and Ambiguous guard flows (dialog stays mounted, findings stored without text, one-time acknowledgment marks the incident sensitive, changed text is not acknowledged), zone handling (Prague and Auckland, DST-free November), ordering, follow-up filters, archived read-only, Partner refusal of every manager and the hub page, details dialog (prefill, save without a version, unchanged, field errors, hidden when archived).

## Task Commits

1. **Task 1 (tracer): causes section with the guarded inline editor** - `e0ee23da` (feat)
2. **Task 2: timeline, actions taken and follow-up sections** - `88f9c6b6` (feat)
3. **Task 3: metadata dialog on the hub** - `c7a098f1` (feat)

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 3 - Blocking, ordering] Task 1 commit names three manager classes that arrive in Task 2**
- **Found during:** Task 1
- **Issue:** I wrote the final `IncidentResource::getRelations()` and its imports once, so the Task 1 commit references `IncidentTimelineRelationManager`, `IncidentActionsRelationManager` and `IncidentFollowUpsRelationManager`, which exist only from the Task 2 commit. The tree is complete after Task 2; nothing in between was released or run. Same pattern as 21-06.
- **Commits:** e0ee23da, 88f9c6b6

**2. [Rule 2 - Missing critical functionality] Two Czech copy keys added to the pinned Phase 21 table**
- **Found during:** Task 1 and Task 2
- **Issue:** The plan needed a user-visible text for a write failure (`ArticleWriteFailed`) and a label for the overdue filter; neither exists in the 21-03 copy, and `KnowledgeLangTest` pins every Phase 21 string and no more.
- **Fix:** Added `knowledge.incident_entries.notifications.failed` ("Záznam se nepodařilo uložit. Nic se nezměnilo, zkuste to znovu.") and `knowledge.incident_entries.filters.overdue` ("Po termínu") to `lang/cs/knowledge.php` and to the pinned table of `tests/Feature/Knowledge/KnowledgeLangTest.php`.
- **Files modified:** lang/cs/knowledge.php, tests/Feature/Knowledge/KnowledgeLangTest.php
- **Commits:** e0ee23da, 88f9c6b6

**3. [Rule 3 - Blocking, design] Plain Filament Actions instead of CreateAction, EditAction and DeleteAction**
- **Found during:** Task 1
- **Issue:** R-21-11-2 names a header CreateAction, a record EditAction and a DeleteAction. The vendor classes run their own relation save and a policy check against the related model (and `RelationManager::getCreateAuthorizationResponse` and friends), which would either write through Eloquent or hide the buttons for models without the expected policy abilities. The plan's hard rule is that no write is ever an Eloquent create, update or delete.
- **Fix:** `Filament\Actions\Action::make('create' | 'edit' | 'delete')` with the labels, dialogs and confirmation copy of the plan; the body calls the Action through `changeEntry()`. Action names are the vendor names, so test and audit code reads the same.
- **Commits:** e0ee23da, 88f9c6b6

**4. [Rule 2 - Missing critical functionality] Hub refresh after an acknowledged write**
- **Found during:** Task 1
- **Issue:** An acknowledged Ambiguous finding marks the incident sensitive, but the metadata block belongs to the page component and would keep showing the old state until a reload.
- **Fix:** `changeEntry()` dispatches `incident-hub-changed` after an acknowledged write and `ViewIncident::refreshIncident()` (`#[On]`) refreshes the record.
- **Commits:** e0ee23da

**Total deviations:** 4 auto-fixed (2 blocking, 2 missing functionality). **Impact:** none on scope; the A3 fallback of R-21-11-5 was not applied (see below), so no view file was added.

## Issues Encountered

- **A3 spike is unverified.** The worktree has no `vendor` directory and no database, so whether `Livewire::make()` inside `Section::schema()` keeps every manager's actions and dialogs working could only be checked by reading the vendor tab builder (`HasRelationManagers::getRelationManagerTabComponent`), which builds the same component the same way. If the first DDEV run of `IncidentHubSectionsTest` shows a hub where an embedded manager's dialog does not open, the fallback of R-21-11-5 applies (a View component per Section rendering the manager with `@livewire`, never tabs). The manager tests mount each manager directly and therefore do not depend on the embedding; only the hub-order test and the hub page tests do.
- **Points the first real run should look at:** the `getTableHeading(): string` override returning an empty string (the table header should still render the add button); `assertTableActionHalted` after a halted create; `assertHasTableActionErrors` for the remapped `mountedActions.0.data.<field>` keys; the DateTimePicker prefill of the edit dialogs (a `CarbonImmutable` state in `fillForm()`); the `callout` visibility closures reading the locked properties after a halt; `filterTable('overdue')` on a closure-based toggle filter.
- **Post-merge commands (one Pest process at a time, never `--parallel`):** `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/IncidentHubSectionsTest.php tests/Feature/Knowledge/IncidentScreensTest.php tests/Feature/Knowledge/KnowledgeLangTest.php tests/Arch/PanelRegistryTest.php tests/Audit/AccessMatrixTest.php`, then `--testsuite=Audit` and the Isolation route walk.

## Known Stubs

None.

## Threat Flags

None beyond the plan's register. T-21-35 (Partner reaching a manager): `#[AccessRule(AdminOnly)]` with the boot hook, `abort_unless(IncidentResource::canAccess(), 403)` in `changeEntry()` and the details body, the Actions authorise again, four matrix rows. T-21-36 (forged acknowledgment): findings and refused hash are `#[Locked]`, the acknowledgment needs the toggle and a matching hash of the submitted fields, Blocking never passes (Action side). T-21-37 (foreign row id): the managers scope by the relationship and the Actions re-read the row by `incident_id` under the hub lock. T-21-38 (stored XSS): only `TextColumn`, `Textarea` and escaped views, no HTML column or raw echo for a row text.

## Next Phase Readiness

- 21-13 adds the "create task" action to `IncidentFollowUpsRelationManager` (record actions list in `table()`); the status and overdue filters and the `changeEntry()` helper are in place.
- 21-14 extends `ViewIncident` (sub-pages): add the section or tab of pages to `content()`; `getRelationManagers()` keeps history and images as tabs.
- Plans 21-15 and 21-16 can rely on the four manager classes being declared in `PartnerMatrix` and listed in `IncidentResource::getRelations()`.

## Self-Check: PASSED

- Files exist: all six created files and the six modified ones (`php -l` clean, `pint --test` clean except the three pre-existing fixers on `IncidentResource.php`).
- Commits `e0ee23da`, `88f9c6b6`, `c7a098f1` are ancestors of HEAD; `git rev-list --count` from the base prints 3.
- Plan greps: `function causes` 1 and `function followUps` 1 in the model, `ChangeIncidentCauses` 5 and `AccessRule(Audience::AdminOnly` 1 in the causes manager, `#[Locked]` 2 in the concern, `IncidentTime::format` 1 in the timeline manager, `SelectFilter::make('status')` 1 in the follow-ups manager, `Incident(Causes|Timeline|Actions|FollowUps)RelationManager::class =>` 4 in the matrix, `Action::make('editDetails')` 1 and `abort_unless(IncidentResource::canAccess()` 1 in the hub page, `function content` present, `UpdateIncidentDetails` present.
- `scripts/check-sensitive.sh` clean on the test file.
- Not verified here (needs the merged tree and DDEV): every Pest run, PHPStan, the browser check of Task 3.
