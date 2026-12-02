---
quick_id: 261202-7zq
status: complete
---

# Summary

The status filter of the admin projects list is now multi-select and defaults to every state
except Done, the same pattern as the task list. Clearing it shows all projects, and Done can be
picked explicitly. Added a Livewire test for the default, the Done selection and the cleared filter.

Checks: `tests/Feature/Projects` and the accent-insensitive search tests pass; Pint passes.
Final full-suite verdict follows the project rule (run after merge into the HEAD branch).
