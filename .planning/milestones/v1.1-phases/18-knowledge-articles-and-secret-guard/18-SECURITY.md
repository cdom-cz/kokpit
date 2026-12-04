---
phase: "18"
slug: knowledge-articles-and-secret-guard
status: verified
threats_open: 0
asvs_level: 1
created: "2026-11-30"
---

# Phase 18 — Security

> Per-phase security contract: threat register, accepted risks, and audit trail.

---

## Trust Boundaries

| Boundary | Description | Data Crossing |
|----------|-------------|---------------|
| any database writer -> knowledge_article_versions | Version history stays immutable for the app, the console and raw SQL | Article body history |
| any database writer -> knowledge_articles | Kind, lengths and the sharing combinations hold whoever writes | Article rows |
| concurrent folder writers -> knowledge_folders | Two moves checked separately could together form a cycle | Folder tree |
| Partner session -> knowledge models, routes, relation managers | Partner queries, policy checks, guessable URLs and public Livewire calls must find nothing and be granted nothing | Internal knowledge |
| test declarations -> audit suites | An undeclared model or channel would let a leak pass the audit | Audit metadata |
| article body (Admin input, later shared) -> rendered HTML / preview | Markdown is untrusted text that must never become live markup | Markdown |
| Composer registry -> vendor | A new package enters the dependency tree | Third-party code |
| article body -> secret scanner -> exceptions, UI, logs | The scanner reads possible credentials; its result must carry rule and line only | Possible secrets |
| test fixtures -> public repository | Secret samples and test data must never look real in git | Fixtures |
| Livewire request (public endpoint) -> SaveArticle / ArchiveArticle / RestoreArticle | Form state, expected version, acknowledgment and action calls arrive from the browser | Form state |
| SaveArticle -> knowledge tables, activity log | The only writer; it stores no unnoticed secret and logs no content | Article content |
| concurrent editors -> one article row | Two tabs or processes save from the same version | Versions |
| rendered article -> browser copy script | Copy handler acts only on renderer-emitted chrome | Code text |
| build output -> git | Published asset copies are not committed | Assets |
| list query -> database | The large, private body is not loaded by the list | Article bodies |
| editor script -> EasyMDE / CodeMirror | Kokpit code acting inside a Filament component | Editor DOM |
| later code -> knowledge seams | A future change could add a second renderer or writer | Code structure |
| page exception handling -> log and browser | Failure messages never carry article content | Error text |
| review findings -> planning record | Closed or deferred findings stay visible | Review ledger |
| Admin panel navigation -> Partner | The menu group stays invisible to a Partner whatever its position | Navigation |
| modal state -> browser clipboard | Article export or plain API token leaves the page for the clipboard | Markdown export, token |
| language strings -> HTML attribute -> Alpine expression | Developer strings become JavaScript inside an attribute | Strings |
| published asset -> browser | The script exists only after `filament:assets` ran | JS asset |

---

## Threat Register

Evidence paths are relative to the repository root. Status values: closed, closed (accepted).

| Threat ID | Category | Component | Severity | Disposition | Mitigation | Status |
|-----------|----------|-----------|----------|-------------|------------|--------|
| T-18-01 | Tampering | knowledge_article_versions rows | high | mitigate | Frozen-row trigger KP001, truncate guard, RESTRICT FK (versions migration); later setting-gated body-only redaction variant (see Notes) | closed |
| T-18-02 | Tampering | knowledge_articles.kind | medium | mitigate | `knowledge_articles_kind_frozen` trigger and check constraint | closed |
| T-18-03 | DoS | oversized title or body | medium | mitigate | CHECK length constraints on articles and versions | closed |
| T-18-04 | Tampering | concurrent folder moves | medium | mitigate | `pg_advisory_xact_lock` before the cycle CTEs; KP003 | closed |
| T-18-05 | Info disclosure | share switch exposure | medium | mitigate | Share-combination CHECK constraints | closed |
| T-18-SC | Tampering | Composer installs | high | mitigate | Single new package (MIT, no transitive deps); `check-licenses` CI gate | closed |
| T-18-06 | Info disclosure | Partner reads of articles, versions, folders | high | mitigate | `DeniesPartners` on versions and folders; articles use the client-bound scope and policy of a later phase; isolation tests | closed |
| T-18-07 | EoP | Partner calling a knowledge ability | high | mitigate | `KokpitPolicy` denies; Gate checks inside Save/Archive/Restore actions | closed |
| T-18-08 | Info disclosure | knowledge tags to Partner | medium | mitigate | Tag scope for Partner covers project tags only; isolation test | closed |
| T-18-09 | Info disclosure | activity log title/body | high | mitigate | `LoggedAttributes` holds metadata only; arch allowlist test | closed |
| T-18-10 | Tampering / EoP | stored XSS | high | mitigate | `html_input=escape`, no unsafe links, sanitiser over all output; hostile corpus tests | closed |
| T-18-11 | Tampering | javascript:/data:/relative links | high | mitigate | `LinkAndImagePolicy` allows http/https/mailto only, unsafe link becomes text | closed |
| T-18-12 | Info disclosure | tracking/data images | medium | mitigate | Non-internal images become alt text | closed |
| T-18-13 | Tampering | fence info string | medium | mitigate | Language allowlist, label escaped | closed |
| T-18-14 | Tampering | highlight vs copied text | medium | mitigate | Round-trip check with plain fallback | closed |
| T-18-15 | DoS | delimiter floods, oversized input | medium | mitigate | Nesting and delimiter limits, plain branch above max length | closed |
| T-18-16 | Tampering | silent truncation | low | mitigate | `withMaxInputLength(-1)`; long paragraph test | closed |
| T-18-17 | Info disclosure | findings leaking value | high | mitigate | `SecretFinding` carries rule and line only; reflection test | closed |
| T-18-18 | DoS | ReDoS | medium | mitigate | Bounded patterns, windowed run; 200 KB under 1 s test | closed |
| T-18-19 | Tampering | fullwidth / zero-width evasion | medium | mitigate | `fold()` (invisible strip, NFKC) per line | closed |
| T-18-20 | Tampering | scanner failing open | high | mitigate | Scan failure yields Blocking `ScanFailed`; every preg call wrapped in `checked()` | closed |
| T-18-21 | Info disclosure | secret-shaped fixtures in repo | high | mitigate | Fixtures assembled at runtime; check-sensitive and gitleaks hooks | closed |
| T-18-50 | Tampering | normaliser altering code | medium | mitigate | Fenced/indented code lines copied from AST spans | closed |
| T-18-22 | Tampering | lost update | high | mitigate | `lockForUpdate`, `StaleArticle` before write, required expected version, UNIQUE constraint; concurrency tests | closed |
| T-18-23 | Info disclosure | secret stored unnoticed | high | mitigate | Normalise then scan before any write; Blocking never overridable | closed |
| T-18-24 | Info disclosure | content in exceptions/logs/activity | high | mitigate | Fixed exception messages, PDOException not chained, acknowledgment row holds rule keys only | closed |
| T-18-25 | EoP | Partner / forged Livewire call | high | mitigate | Authorization before create transaction; before and inside update transaction | closed |
| T-18-26 | Tampering | acknowledgment replay | high | mitigate | Per-call bool; acknowledgment bound to normalised-body hash | closed |
| T-18-27 | Tampering | mass assignment | medium | mitigate | No `$fillable`, writes via `forceFill`; seam test | closed |
| T-18-28 | Repudiation | override without trace | medium | mitigate | `secret_acknowledged` activity row with causer, rules, version | closed |
| T-18-51 | Tampering | silent sensitive clear | medium | mitigate | `derivedSensitive()`; explicit `clearSensitive` | closed |
| T-18-29 | Tampering | copy handler on author attributes | medium | mitigate | Handler binds only `[data-kokpit-copy]`, allowed only on renderer-emitted button | closed |
| T-18-30 | EoP / Tampering | DOM XSS in copy script | medium | mitigate | Script uses `textContent`/`dataset` only; sink grep test | closed |
| T-18-31 | Info disclosure | callout markup from author text | low | mitigate | Label from translator, five-marker allowlist | closed |
| T-18-32 | EoP | Partner on list/view URLs | high | mitigate | AdminOnly access rule, mount guards and `hydrate()`; view answers 404 (owner decision D-18); isolation tests | closed |
| T-18-33 | Tampering / XSS | body on view screen | high | mitigate | Only `KnowledgeMarkdown::render()` feeds the prose view; no raw `{!!` in views | closed |
| T-18-34 | Info disclosure | body in list / global search | medium | mitigate | List selects without `body_md`; global search opt-in not declared | closed |
| T-18-36 | Tampering | hard delete | medium | mitigate | No delete/force-delete/bulk actions; RESTRICT FK | closed |
| T-18-35 | Repudiation | archive/restore trace | low | mitigate | `article_archived` / `article_restored` activity with causer | closed |
| T-18-47 | EoP | forged archive/restore | high | mitigate | `authorize('delete'/'restore')` before transaction | closed |
| T-18-48 | Tampering | archive rewriting versions | medium | mitigate | Archive/restore touch only soft-delete state | closed |
| T-18-49 | Info disclosure | history relation manager | high | mitigate | AdminOnly relation manager with enforcing trait | closed |
| T-18-37 | Tampering | forged guard state | high | mitigate | `#[Locked]` guard properties, unexposed clear method | closed |
| T-18-38 | Tampering | acknowledgment for another body | high | mitigate | `hash_equals` against normalised-body hash | closed |
| T-18-39 | Info disclosure | secret in callouts | high | mitigate | Callouts built from rule/line labels, escaped | closed |
| T-18-40 | Tampering / XSS | preview of hostile text | high | mitigate | Preview uses same normaliser, renderer and prose view | closed |
| T-18-52 | DoS | oversized preview / saveAnyway | medium | mitigate | Length checks before normalise | closed |
| T-18-41 | EoP | Partner on create | high | mitigate | `abort_unless(canAccess(), 403)` before parent mount; Gate in action | closed |
| T-18-42 | Tampering | editor script markup | low | mitigate | `createElement`/`replaceRange` only; sink list test | closed |
| T-18-43 | Tampering | forged starting version/flag | high | mitigate | Locked properties set only in `mount()` | closed |
| T-18-44 | EoP | Partner on edit | high | mitigate | 403 before parent mount; Gate in action | closed |
| T-18-45 | Info disclosure | edit callouts/notices | high | mitigate | Fixed language keys for stale/archived notices | closed |
| T-18-46 | Tampering / XSS | second renderer/writer | medium | mitigate | Arch seam test (25 cases) and CONTRIBUTING note | closed |
| T-18-53 | Info disclosure | decorated PEM key downgraded | high | mitigate | Header/body/edge handling in scanner; tests | closed |
| T-18-54 | Info disclosure | escapes/entities/invisible | high | mitigate | Fold plus rendered view, union of both views | closed |
| T-18-55 | DoS | new rules on crafted input | medium | mitigate | Possessive, bounded patterns | closed |
| T-18-56 | Tampering | line shift / finding removed | medium | mitigate | Newline becomes literal in rendered view; union not replacement | closed |
| T-18-57 | DoS | false Blocking on documentation | medium | mitigate | Minimum length and line-count thresholds | closed |
| T-18-58 | Info disclosure | scanner state / fixtures | high | mitigate | Views are local variables; runtime fixtures; hooks | closed |
| T-18-67 | Info disclosure | Ambiguous-tier gaps | medium | mitigate | Windowed loop, quoted-value branches | closed |
| T-18-68 | DoS | more Ambiguous false positives | low | accept | See Accepted Risks Log | closed (accepted) |
| T-18-59 | Info disclosure | failure message content | high | mitigate | Fixed message keys, only ArticleWriteFailed reported | closed |
| T-18-60 | Tampering | NUL truncation | medium | mitigate | NUL rejected on raw title and body | closed |
| T-18-61 | DoS | failure overlay / lost text | medium | mitigate | Persistent notices and Halt for stale/missing/failed | closed |
| T-18-62 | EoP | refusal helper reachable | low | mitigate | Helper is `protected` | closed |
| T-18-63 | Info disclosure | save-anyway path for a key/token | high | mitigate | No button for blocking shapes; direct `saveAnyway()` writes nothing; tests | closed |
| T-18-64 | Tampering | editor script sink | low | mitigate | Sink list test; `node --check` | closed |
| T-18-65 | DoS | document-element observer | low | accept | See Accepted Risks Log | closed (accepted) |
| T-18-66 | Repudiation | review ledger | low | mitigate | REVIEW-DISPOSITION ledger with zero open rows | closed |
| T-18-69 | Info disclosure | one-line key body | high | mitigate | Base64-only line threshold after header | closed |
| T-18-70 | Info disclosure | decorated / blank-split key | high | mitigate | `KEY_EDGE`, `keyCore`, blank-line tolerance | closed |
| T-18-71 | DoS | false Blocking | medium | mitigate | Header tail must be empty, body base64 only | closed |
| T-18-72 | DoS | truncated sample blocks | low | accept | See Accepted Risks Log | closed (accepted) |
| T-18-73 | DoS | look-ahead/trim work | medium | mitigate | Anchored header, eight-line look-ahead, linear trim | closed |
| T-18-74 | Info disclosure | C0/DEL/C1 controls | medium | mitigate | `INVISIBLE` covers controls except tab/LF/CR | closed |
| T-18-75 | Tampering | control fold shifting lines | low | mitigate | Split before fold | closed |
| T-18-76 | Info disclosure | new fixtures look real | high | mitigate | Runtime fixtures; check-sensitive and gitleaks git-mode clean | closed |
| T-18-77 | Info disclosure | covered lines after a key | low | accept | See Accepted Risks Log | closed (accepted) |
| T-18-78 | Info disclosure | nav reorder | low | accept | See Accepted Risks Log | closed (accepted) |
| T-18-79 | Info disclosure | list test data | low | mitigate | check-sensitive clean | closed |
| T-18-80 | Info disclosure | clipboard script | high | mitigate | Reads only the marked source; fixed messages; sink list test | closed |
| T-18-81 | Tampering | click expression in attribute | medium | mitigate | `Js::from` in one factory; hostile round-trip test | closed |
| T-18-82 | DoS | script not published | low | mitigate | Asset registered; publish step in composer and deploy config | closed |
| T-18-83 | Info disclosure | sensitive export via modal | high | accept | See Accepted Risks Log | closed (accepted) |
| T-18-84 | Info disclosure | test data | low | mitigate | check-sensitive clean | closed |
| T-18-85 | Info disclosure | plain token via script | high | mitigate | Script reads textarea only; expression holds no token (test) | closed |
| T-18-86 | DoS | dismissible token modal | medium | mitigate | Close button, Escape, click-away disabled; submit clears token | closed |
| T-18-87 | Tampering | click expression (same class as T-18-81) | medium | mitigate | Single factory use; parser-based test | closed |
| T-18-88 | Info disclosure | test data | low | mitigate | check-sensitive and gitleaks clean | closed |

*Status: open · closed · open — below high threshold (non-blocking)*
*Severity: critical > high > medium > low — only open threats at or above `workflow.security_block_on` (high) count toward threats_open*
*Disposition: mitigate (implementation required) · accept (documented risk) · transfer (third-party)*

---

## Accepted Risks Log

| Risk ID | Threat Ref | Rationale | Accepted By | Date |
|---------|------------|-----------|-------------|------|
| AR-18-01 | T-18-65 | Mutations are coalesced into one animation-frame scan with a single selector query, so cost per burst stays constant | Plan disposition (phase 18 plans) | 2026-11-30 |
| AR-18-02 | T-18-68 | Extra Ambiguous findings on long base64 blobs and quoted prose stay overridable with one acknowledgment and the flag can be cleared by hand; ReDoS tests keep runtime under 1 s | Plan disposition (phase 18 plans) | 2026-11-30 |
| AR-18-03 | T-18-72 | A base64-only line of 40+ characters after a private-key header is the start of a real key; such a sample blocks and the Admin shortens it | Plan disposition (phase 18 plans) | 2026-11-30 |
| AR-18-04 | T-18-77 | Lines after a matched key are covered; the key already blocks the save and the next scan reports remaining lines | Plan disposition (phase 18 plans) | 2026-11-30 |
| AR-18-05 | T-18-78 | Navigation order is cosmetic; visibility comes from `canAccess()` and policies, unchanged | Plan disposition (phase 18 plans) | 2026-11-30 |
| AR-18-06 | T-18-83 | Export through the modal is unchanged by the copy rewrite: Admin access is re-checked and the exporter refuses a sensitive article before the modal opens (premise verified in code) | Plan disposition (phase 18 plans) | 2026-11-30 |

*Accepted risks do not resurface in future audit runs.*

---

## Notes

- T-18-01: a later phase added a setting-gated variant of the version trigger that allows a body-only update for redaction. Only the redaction action may name the setting (seam test). This belongs in that phase's register.
- T-18-06 / T-18-07: articles later moved to a client-bound Partner scope and policy; versions and folders stay deny-all.
- T-18-12: a later phase admits internal attachment images only; external images stay alt text.
- T-18-25: article creation authorizes only before the transaction because there is no row to re-read; the update path checks before and inside.
- Hygiene: `gitleaks dir` (filesystem mode) reports one `private-key` false positive in the secret scanner unit test, a match across lines with no key material. The hook and CI run `gitleaks git` and are clean. Optional: split that header literal like its neighbours.

---

## Security Audit Trail

| Audit Date | Threats Total | Closed | Open | Run By |
|------------|---------------|--------|------|--------|
| 2026-11-30 | 89 | 89 | 0 | gsd-security-auditor |

---

## Sign-Off

- [x] All threats have a disposition (mitigate / accept / transfer)
- [x] Accepted risks documented in Accepted Risks Log
- [x] `threats_open: 0` confirmed
- [x] `status: verified` set in frontmatter

**Approval:** verified 2026-11-30
