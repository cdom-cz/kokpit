# Phase 22: Knowledge Search - Discussion Log

> **Audit trail only.** Do not use as input to planning, research, or execution agents.
> Decisions are captured in CONTEXT.md — this log preserves the alternatives considered.

**Date:** 2026-11-28
**Phase:** 22-Knowledge Search
**Areas discussed:** What is searched, Matching and ranking, Result presentation, Page and filters

---

## What is searched

| Option | Description | Selected |
|--------|-------------|----------|
| Yes, result = hub | Row text joins the hub's vector; snippet names the section | ✓ |
| No, title and Markdown only | Simpler, rows stay unfindable | |
| Only causes and follow-ups | Compromise | |

**User's choice:** Structured incident rows are searchable, result is the hub.

| Option | Description | Selected |
|--------|-------------|----------|
| Hidden, include switch | Same as the General knowledge list | |
| Always included and marked | Nothing lost, more noise | |
| Never included | Restore from the list only | ✓ |

**User's choice:** Archived articles are never searched.

| Option | Description | Selected |
|--------|-------------|----------|
| Yes, exact number match first | `INC-NNNN` ranks above text | ✓ |
| No, text only | | |

**User's choice:** Incident found by number.

---

## Matching and ranking

| Option | Description | Selected |
|--------|-------------|----------|
| All words (AND), each as prefix | Predictable | ✓ |
| At least one word (OR) | | |
| AND, fall back to OR | | |

| Option | Description | Selected |
|--------|-------------|----------|
| Trigram leg always, union with FTS | | ✓ |
| Only when FTS returns few rows | | |

| Option | Description | Selected |
|--------|-------------|----------|
| Prefix FTS and a UI notice for 1-2 characters | | ✓ |
| Require at least 3 characters | | |

| Option | Description | Selected |
|--------|-------------|----------|
| Title A, body B, newer wins a tie | | ✓ |
| Title A, body B, alphabetical tie | | |

**User's choice:** All recommended options.

---

## Result presentation

| Option | Description | Selected |
|--------|-------------|----------|
| Kind badge | | ✓ |
| Folder path | | ✓ |
| Client and project | | ✓ |
| Tags and change date | | |

**User's choice:** Kind badge, folder path, client and project on the row.

| Option | Description | Selected |
|--------|-------------|----------|
| One snippet, about 200 characters | | ✓ |
| Up to three snippets | | |

| Option | Description | Selected |
|--------|-------------|----------|
| Classic pages of 20 | | ✓ |
| Load more | | |

| Option | Description | Selected |
|--------|-------------|----------|
| Straight to the sub-page with breadcrumb | | ✓ |
| To the incident hub | | |

**User's choice:** All recommended options.

---

## Page and filters

| Option | Description | Selected |
|--------|-------------|----------|
| Run on submit, state in URL | | ✓ |
| Live while typing | | |

| Option | Description | Selected |
|--------|-------------|----------|
| Kind and tags multi, folder with subfolders, client/project single | | ✓ |
| Everything single-value | | |

| Option | Description | Selected |
|--------|-------------|----------|
| Help plus recently changed | | ✓ |
| Help only | | |
| Require a query | | |

| Option | Description | Selected |
|--------|-------------|----------|
| Search item last in the Knowledge group | | ✓ |
| Item plus search boxes in the lists | | |

**User's choice:** All recommended options.

---

## Claude's Discretion

- PostgreSQL objects (`kokpit_cs`, generated vector, indexes), how incident row text reaches the hub's search document, trigram threshold and merge ranking, Czech copy and icons, filter layout, body length cap, Livewire structure and safe snippet rendering.

## Deferred Ideas

- Include-archived switch, search boxes in lists, live search, semantic search and typo tolerance (SRCH-05).
