---
phase: 20-image-attachments
verified: 2026-11-30T16:30:00Z
status: passed
score: 3/3 roadmap success criteria verified; 12/12 plans' must-haves verified; both former human items passed in 20-UAT.md
covered_files:
  - ".planning/phases/20-image-attachments/20-01-PLAN.md"
  - ".planning/phases/20-image-attachments/20-01-SUMMARY.md"
  - ".planning/phases/20-image-attachments/20-02-PLAN.md"
  - ".planning/phases/20-image-attachments/20-02-SUMMARY.md"
  - ".planning/phases/20-image-attachments/20-03-PLAN.md"
  - ".planning/phases/20-image-attachments/20-03-SUMMARY.md"
  - ".planning/phases/20-image-attachments/20-04-PLAN.md"
  - ".planning/phases/20-image-attachments/20-04-SUMMARY.md"
  - ".planning/phases/20-image-attachments/20-05-PLAN.md"
  - ".planning/phases/20-image-attachments/20-05-SUMMARY.md"
  - ".planning/phases/20-image-attachments/20-06-PLAN.md"
  - ".planning/phases/20-image-attachments/20-06-SUMMARY.md"
  - ".planning/phases/20-image-attachments/20-07-PLAN.md"
  - ".planning/phases/20-image-attachments/20-07-SUMMARY.md"
  - ".planning/phases/20-image-attachments/20-08-PLAN.md"
  - ".planning/phases/20-image-attachments/20-08-SUMMARY.md"
  - ".planning/phases/20-image-attachments/20-09-PLAN.md"
  - ".planning/phases/20-image-attachments/20-09-SUMMARY.md"
  - ".planning/phases/20-image-attachments/20-10-PLAN.md"
  - ".planning/phases/20-image-attachments/20-10-SUMMARY.md"
  - ".planning/phases/20-image-attachments/20-11-PLAN.md"
  - ".planning/phases/20-image-attachments/20-11-SUMMARY.md"
  - ".planning/phases/20-image-attachments/20-12-PLAN.md"
  - ".planning/phases/20-image-attachments/20-12-SUMMARY.md"
  - "app/Domain/Knowledge/Actions/BindArticleImages.php"
  - "app/Domain/Knowledge/Actions/DeleteImageForGood.php"
  - "app/Domain/Knowledge/Actions/PruneImages.php"
  - "app/Domain/Knowledge/Actions/StoreArticleImage.php"
  - "app/Domain/Knowledge/Images/ImagePipeline.php"
  - "app/Domain/Knowledge/Jobs/PruneKnowledgeImages.php"
  - "app/Filament/RelationManagers/KnowledgeArticleImagesRelationManager.php"
  - "app/Http/Controllers/KnowledgeAttachmentController.php"
  - "database/migrations/2026_11_27_000100_create_knowledge_article_images_tables.php"
  - "resources/js/knowledge-editor.js"
  - "tests/Feature/Knowledge/ImageEditorWiringTest.php"
covered_digest: "v4:sha256:741bd67fd982cf6b7023f8b6fad19b82b148da9e50ea2539f5146f58e6672f79"
behavior_unverified: 0
overrides_applied: 0
re_verification:
  previous_status: human_needed
  previous_score: 3/3
  gaps_closed:
    - "G-20-1 (20-UAT.md): editor image upload sent no request because wireOf() unwrapped the Livewire wire object a second time; closed by plan 20-12 and confirmed by a passing browser re-run (UAT test 1)"
  gaps_remaining: []
  regressions: []
---

# Phase 20: Image Attachments Verification Report

**Phase Goal:** Admin can put screenshots and other images into an article while no image becomes publicly reachable or carries hidden metadata
**Verified:** 2026-11-30
**Status:** passed
**Re-verification:** Yes. The previous report (status `human_needed`) went stale when `resources/js/knowledge-editor.js` changed through gap-closure plan 20-12 (G-20-1) and its follow-up fix, and its two open human items were later recorded as passed in `20-UAT.md`.

## What changed since the previous report

| Change | Commits | Effect on the Phase 20 goal |
|--------|---------|------------------------------|
| UAT test 1 failed on 2026-11-30 (gap G-20-1, severity blocker): the editor showed the generic failed toast and no upload request was sent | `c2c1080c` | The phase goal was not reachable from the editor until this was repaired. The server side was never affected. |
| Plan 20-12: `wireOf()` returns the object `Livewire.find()` returns, with a capability guard; client-side breaks of the upload chain are reported to the console with a named stage; the store call runs inside a Promise executor so a throw cannot hang the serial queue | `67f4111d`, `0088588c`, `54300cb9`, `45e44488`, merge `272e8886` | Root cause fixed. Two new region-scoped source guards in `ImageEditorWiringTest` (9 tests in the file now). |
| UAT re-run | `a78fe38e` | `20-UAT.md`: 2 tests, 2 passed, 0 issues, 0 pending; G-20-1 `status: resolved`. |

No other covered implementation file changed after the previous report's last checked state (a `git log` since the start of 2026-11-30 over every covered source path lists only the two 20-12 fix commits above).

## Goal Achievement

### Observable Truths (ROADMAP success criteria, the contract)

| # | Truth | Status | Evidence |
|---|-------|--------|----------|
| 1 | Admin uploads a PNG, JPEG, WebP or GIF from the article editor and sees it inline in the preview and on the view screen; an SVG, a renamed non-image or a file over the cap is rejected with a message | VERIFIED | Server: `ImagePipeline::process()` decides the type by magic bytes, refuses SVG with its own reason, anything else as not-an-image, over the size cap, over the pixel and memory budget (header only, before decode) and animated formats; `HandlesImageUploads::storeImageUpload()` returns the Czech refusal and deletes the Livewire temporary original in `finally`; preview, view screen, version view and restore build their `ImageContext` from the article's own images (`ImagePipelineTest`, `ImageUploadTest`, `KnowledgeImageScreensTest` and `ImageEditorWiringTest` were green when the previous report was written, and none of those sources changed since). Editor: the former blocker is fixed. `wireOf()` (lines 214-231 of `resources/js/knowledge-editor.js`) now returns `window.Livewire.find(id)` as is and returns null unless `upload` and `storeImageUpload` are functions; there is no `.$wire` read left (grep: 0 matches). I extracted the real `wireOf()` text and ran it under Node against a Livewire-shaped proxy (accepted), a bare function carrying a `$wire` property (rejected) and null (rejected). `node --check` on the script is clean. The published asset `public/js/app/knowledge-editor.js` is byte-identical to the source. UAT test 1 (button, paste, drop with an SVG, as in the old human item 1) passed in a real browser after the fix, which is the behavioral evidence for the clipboard, drag and drop, CodeMirror and Livewire morph behavior that no test in this repository can exercise. |
| 2 | A stored image carries no EXIF (a fictional GPS photo comes back without it) and is served only through an authorised route: a guest, a Partner without access or a stale signed link is refused, and no direct bucket URL appears in the page | VERIFIED | Only GD-encoded output is stored (fresh canvas, no input byte copied); `ImageMetadataStripTest` asserts no EXIF, GPS, orientation or sentinel bytes in any format. I re-read `KnowledgeAttachmentController` in full: `viewAny` Gate else 403, UUID shape 404, lowercase lookup 404, a pending image only to its uploader, a bound image only if the article `view` Gate allows (else the same 404), the 304 only after authorisation, bytes through `Storage::disk()->response()` with `nosniff`, `Content-Security-Policy: default-src 'none'; sandbox`, `Cache-Control: private, max-age=300`, inline disposition, no file name. No `temporaryUrl`, redirect or `signed` middleware exists, so there is no signed link that could go stale and nothing opens after logout. The renderer's `InternalImageSrcSanitizer` lets through only the internal route path. `KnowledgeAttachmentRouteTest` and `KnowledgeImageScreensTest` pin the refusals and the absence of a bucket host, presigned query or `livewire-tmp` path in the rendered pages. |
| 3 | After an image is removed from an article body, the cleanup job deletes it once no stored version references it, while an image still referenced by an earlier version survives and shows when that version is viewed or restored | VERIFIED | `SaveArticle` binds and indexes references per version inside the save transaction (`BindArticleImages`). The reference table's two foreign keys are `ON DELETE RESTRICT` (migration lines 111-112), so a referenced image cannot be deleted at all. `PruneImages` decides from SQL over the reference table only, rechecks under `lockForUpdate` before every delete (lines 107 and 181), and since `01db6f3f` counts refused object deletes in `$failures`, keeps those rows, lets the other images and all four passes carry on, and `PruneKnowledgeImages` throws after all passes when `failures() > 0` (job lines 34-35). `PruneKnowledgeImagesTest`, `SaveArticleImagesTest`, `DeleteImageForGoodTest` and `KnowledgeImageScreensTest` (earlier version shows the image, restore shows it again, restore with a deleted image shows alt text) cover the transitions by name, and `KnowledgeImageCleanupConcurrencyTest` covers the real-process race against a save. |

**Score:** 3/3 roadmap criteria verified. 0 behavior-unverified truths: every state-transition or cleanup truth has a named test, and the editor interaction has a passing UAT run.

### Plan must-haves (all 12 plans)

| Plan | Requirements | Key must-haves checked | Status |
|------|--------------|------------------------|--------|
| 20-01 | IMG-02, IMG-03 | Image and reference tables, composite same-article keys, frozen-column trigger, CHECKs, models, morph map, matrix and canary rows | VERIFIED (migration present, RESTRICT keys confirmed in source) |
| 20-02 | IMG-01, IMG-02 | `ImagePipeline` check order, header-only pixel gate, animation refusal, orientation, downscale, same-format re-encode without metadata | VERIFIED |
| 20-03 | IMG-02 | `GdCapability`, fifth `gd` step of `kokpit:deploy:verify`, `php85-gd`, `ext-gd` | VERIFIED; the real-container proof (assumptions A1, A7) is UAT test 2, passed |
| 20-04 | IMG-01, IMG-02 | Per-call `ImageContext`, muted fallback for unknown or foreign ids, `InternalImageSrcSanitizer`, Czech copy | VERIFIED |
| 20-05 | IMG-01, IMG-02 | `StoreArticleImage` object first then pending row, temporary original deleted, refusals, inert alt text | VERIFIED |
| 20-06 | IMG-03 | `BindArticleImages` lock order, foreign or other-user pending images refused, deleted images skipped on restore, `RedactVersion` resync, Arch rule on reference writers | VERIFIED |
| 20-07 | IMG-02 | Authorised delivery route and headers as under criterion 2 (with the Phase 23 Partner share widening) | VERIFIED |
| 20-08 | IMG-01, IMG-02, IMG-03 | Images on every surface; editor wiring (button, paste, drop, serial queue, status line, secret notice) | VERIFIED; browser behavior proven by UAT test 1 |
| 20-09 | IMG-03 | Four-pass `PruneImages`, recheck under row lock, daily job on one server, concurrency proof, refused-delete hardening | VERIFIED |
| 20-10 | IMG-03 | `DeleteImageForGood` with discarded reason and metadata-only history row, object deleted last before commit | VERIFIED |
| 20-11 | IMG-02, IMG-03 | Obrazky relation manager, Admin-only, matrix row, CONTRIBUTING hand-over (the Phase 20 bullet and the deploy-verify bullet both mention GD) | VERIFIED |
| 20-12 | IMG-01 (gap G-20-1) | `wireOf()` direct `find()` result with capability guard; single `console.error` call site (`report`) with stage-named `failed()`; store call inside a Promise executor; asset republished; UAT test 1 re-run | VERIFIED (source read, Node check, UAT pass) |

### Required Artifacts

| Artifact | Status | Details |
|----------|--------|---------|
| `database/migrations/2026_11_27_000100_create_knowledge_article_images_tables.php` | VERIFIED | RESTRICT keys and trigger present; unchanged |
| `app/Domain/Knowledge/Images/ImagePipeline.php` and siblings | VERIFIED | Used by `StoreArticleImage` and `GdCapability` |
| `app/Domain/Knowledge/Actions/{StoreArticleImage,BindArticleImages,PruneImages,DeleteImageForGood}.php` | VERIFIED | Wired through the upload trait, `SaveArticle`, the job and the relation manager |
| `app/Domain/Knowledge/Jobs/PruneKnowledgeImages.php` | VERIFIED | Fails visibly after all passes when an object delete was refused |
| `app/Http/Controllers/KnowledgeAttachmentController.php` | VERIFIED | Read in full; route constant used by `path()` and the sanitiser |
| `app/Filament/RelationManagers/KnowledgeArticleImagesRelationManager.php` | VERIFIED | Registered, Admin-only |
| `resources/js/knowledge-editor.js` | VERIFIED | Fixed `wireOf()`, named-stage diagnostics, executor-wrapped store call; published asset identical |
| `tests/Feature/Knowledge/ImageEditorWiringTest.php` | VERIFIED | 9 tests, including the two region-scoped guards added by 20-12 (lines 189 and 200) |

### Key Link Verification

| From | To | Status |
|------|----|--------|
| Editor script -> `wireOf()` -> `wire.upload('imageUpload', ...)` -> `storeImageUpload()` -> `StoreArticleImage` -> `ImagePipeline` -> private disk and pending row | WIRED (UAT test 1 passed end to end after 20-12) |
| `SaveArticle` -> `BindArticleImages` (lock, bind, index) inside the save transaction | WIRED |
| `RedactVersion` / `DeleteImageForGood` -> reference table (the reviewed writers) | WIRED |
| Renderer reference `kokpit-attachment:<uuid>` -> `ImageContext` -> `KnowledgeAttachmentController::path()` -> sanitiser pattern | WIRED |
| Controller -> `KnowledgeArticle` view Gate for a bound image | WIRED |
| `PruneKnowledgeImages` -> `PruneImages::run()` / `failures()` -> reference-table SQL | WIRED |
| `DeployVerifyCommand` -> `GdCapability` | WIRED |

### Data-Flow Trace (Level 4)

| Artifact | Data | Source | Real data | Status |
|----------|------|--------|-----------|--------|
| Preview, view screen, version view `img` | `ImageContext` | `ArticleImages::forBody()` over `knowledge_article_images` by the uuids in the body | Yes | FLOWING |
| Obrazky table | thumbnail, usage badge | image rows and the reference table | Yes | FLOWING |
| Image route | bytes | private disk object of the stored row | Yes | FLOWING |
| Editor insertion | reference text and file name | `storeImageUpload()` reply | Yes (UAT test 1) | FLOWING |

### Behavioral Spot-Checks

| Behavior | Command | Result | Status |
|----------|---------|--------|--------|
| Editor script is valid JavaScript | `node --check resources/js/knowledge-editor.js` | no output, exit 0 | PASS |
| `wireOf()` accepts a Livewire-shaped proxy, rejects a bare function and null | Node harness over the real function text | `proxy ok: true`, `bare fn rejected: true`, `null rejected: true` | PASS |
| Published asset equals the source | `cmp resources/js/knowledge-editor.js public/js/app/knowledge-editor.js` | identical | PASS |
| No second unwrap left | `grep -n '\.\$wire' resources/js/knowledge-editor.js` | 0 matches | PASS |
| Database-backed Pest suite | not run here, by the project rule (worktree and migration discipline in `.claude/CLAUDE.md`) | the previous report recorded 173 phase-relevant tests green and the orchestrator's full suite green (7468 passed, 0 failed, 3 skipped); the only source change since is `knowledge-editor.js` plus its source-string test | SKIPPED (stated, not claimed) |

### Probe Execution

No phase-declared probe scripts. Step skipped.

### Requirements Coverage

| Requirement | Source plans | Description | Status | Evidence |
|-------------|--------------|-------------|--------|----------|
| IMG-01 | 20-02, 20-04, 20-05, 20-08, 20-12 | Only images (PNG, JPEG, WebP, GIF) can be attached; SVG is rejected | SATISFIED | Content-based sniff and SVG refusal in the pipeline, DB CHECK on mime type as backstop, editor upload works in a browser after 20-12 (UAT test 1) |
| IMG-02 | 20-01, 20-02, 20-03, 20-04, 20-05, 20-07, 20-08, 20-11 | Images are stored privately, re-encoded without EXIF and delivered only through an authorised route | SATISFIED | Pipeline, private default disk, controller, sanitiser, route tests; GD on the real deploy target proven by UAT test 2 |
| IMG-03 | 20-01, 20-06, 20-08, 20-09, 20-10, 20-11 | Orphaned images are cleaned up, respecting references from stored versions | SATISFIED | RESTRICT reference keys, `PruneImages` with recheck under lock, schedule, concurrency test, delete-for-good |

The IDs declared in the PLAN frontmatter across the 12 plans are exactly IMG-01, IMG-02 and IMG-03, and all three exist in `.planning/REQUIREMENTS.md` (lines 44-46, traceability rows 137-139, each mapped to Phase 20). The ROADMAP Requirements line for the phase lists the same three. No orphaned requirement ID.

### Anti-Patterns Found

None. `TBD`, `FIXME`, `XXX`, `TODO` and `HACK` found no match in the covered implementation files. No stub returns, hardcoded empty props or console-only handlers (the one `console.error` call site in the editor script is the deliberate diagnostic channel of 20-12).

### Human Verification

None pending. The two items of the previous report were run and recorded in `20-UAT.md`:

| Former item | UAT test | Result |
|-------------|----------|--------|
| Editor behavior in a real browser (button, paste, drop with an SVG, and so on) | Test 1 | pass, after gap G-20-1 was closed by plan 20-12 |
| First Zerops deploy rehearsal prints the GD check (`php85-gd`, WebP in GD) | Test 2 | pass |

`20-UAT.md` frontmatter: `status: complete`, total 2, passed 2, issues 0, pending 0. `20-UAT.md` records only the verdict "pass" for each test, not a per-step log; I take the verdict as given and mark it as the single piece of evidence that is not independently reproducible from the repository.

### Advisory Observations (not gaps)

| # | Observation | Severity |
|---|-------------|----------|
| 1 | Tracking not yet updated: `.planning/ROADMAP.md` still shows `[ ] 20-12-PLAN.md` and `11/12 plans executed` (the working-tree edit adds the 20-12 entry unchecked), and `.planning/REQUIREMENTS.md` still shows IMG-01 to IMG-03 unchecked and "Pending". Orchestrator bookkeeping once this report is accepted. | Info |
| 2 | The 20-07 plan text and its summary still say a Partner is refused 403 before any lookup; since Phase 23 a Partner with a client reaches the scoped lookup and gets the same 404 for every image it may not open. Code and controller doc comment are correct and tested; only old plan prose drifted. | Info |
| 3 | The ImageEditorWiringTest guards are source-string assertions (the repository has no JS test runner). They pin the shape that caused G-20-1, but a future Livewire change in what `find()` returns would again be caught only by a browser run or a console message, which the new diagnostics make visible. | Info |
| 4 | `Cache-Control: private, max-age=300` lets a browser keep a copy for up to five minutes after a delete or logout; accepted decision D-12, the server refuses every fresh request. | Info |

### Gaps Summary

No gaps. Every ROADMAP success criterion and every plan must-have (including 20-12) is backed by source read in this verification, by the checks listed above and by the passed UAT. The G-20-1 blocker is closed with evidence in both code (no second unwrap, capability guard, diagnostics) and behavior (UAT test 1 passed in a browser). The database-backed suite was not re-run from this session by project rule; the last recorded full-suite result is green and the only later source change is the editor script and its string-guard test.

---

_Verified: 2026-11-30_
_Verifier: Claude (gsd-verifier)_
