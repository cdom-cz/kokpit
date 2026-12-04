---
phase: 21
review: 21-REVIEW.md
---

# Phase 21 review disposition

| Finding | Severity | Disposition | Note |
|---------|----------|-------------|------|
| WR-01 | warning | fixed | Editor label now uses `knowledge.incidents.sections.description`. |
| WR-02 | warning | open | `affected_system` is not scanned by the secret guard on create or on the details dialog. |
| WR-03 | warning | open | Task title and description edited in the follow-up dialog are not scanned. A UI callout warns for client-visible projects. |
| WR-04 | warning | open | `RestoreArticle` picks the retrospective advisory lock before re-reading the row. Safe today because the list selects both columns. |
| IN-01 | info | open | Project is validated before the already-linked branch. |
| IN-02 | info | open | `ViewRetrospective::mount` writes the overview on GET. |
| IN-03 | info | open | Refresh and open actions do not handle `ModelNotFoundException` or `ArticleWriteFailed`. |
| IN-04 | info | open | Sub-pages of an archived hub stay editable. |
| IN-05 | info | open | `RetrospectiveSections::ALIASES` is empty; repeated zone literal. |
