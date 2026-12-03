---
phase: 22
review: 22-REVIEW.md
---

# Phase 22 review disposition

| Finding | Severity | Disposition | Note |
|---------|----------|-------------|------|
| WR-01 | warning | open | Snippets show a false leading or trailing ellipsis when the text near its start or end contains `<` or `>`; `SearchHeadlines::entry()` compares restored text with the stand-in head and tail columns. |
| WR-02 | warning | open | Migration `2026_11_29_000100` accepts an existing `public.kokpit_cs` by name only; a configuration pre-created without the unaccent mapping is frozen into the generated column. |
| WR-03 | warning | open | `KnowledgeSearchPage::getViewData()` runs `filters()` and `rows()` outside the guarded block, so a database failure there is a 500. |
| WR-04 | warning | open | `KnowledgeSearchFailed` logs class and SQLSTATE only, which hides the origin of programming errors. |
| WR-05 | warning | open | Necessity: `rows()` treats retrospectives as folder holders although the folder check limits folders to general articles. |
| IN-01 | info | open | Stale docblocks in `SearchQuery` and the `DeployVerifyCommand` description. |
| IN-02 | info | open | Czech button label grammar ("v znalostech"). |
| IN-03 | info | open | `wire:loading.attr="aria-busy"` writes an empty value. |
| IN-04 | info | open | Stylesheet header claims no literal colour; inline styles duplicate stylesheet rules. |
| IN-05 | info | open | A page number past the last page shows an empty list under a non-zero count. |
| IN-06 | info | open | The 10-word cap is applied before tokenless words are dropped. |
| IN-07 | info | open | Necessity: `isTrue()` accepts string and integer booleans that `pdo_pgsql` does not return. |
| IN-08 | info | open | The incident row trigger can lose a concurrent writer's row when writers do not lock the hub first; the migration header does not document this. |
