# 0014: Use `pipe` as the plugin prefix

- **Status:** Accepted
- **Date:** 2026-12-24
- **Affects:** `src/Database/Table.php`, `src/Data/Chain.php`, `src/Services/LoopGuard.php`, `resources/views/`, [../design.md](../design.md), [../rules/backend.md](../rules/backend.md)

## Context

Decision [0011](0011-triggers-in-own-table.md) chose `pline_` as the table prefix. `pipe` is shorter and clearer across database tables, cache/context keys and view CSS classes.

## Decision

Use `pipe` instead of `pline` as the prefix:

- Database tables: `pipe_pipelines`, `pipe_triggers`, `pipe_runs`, `pipe_run_steps`.
- Internal keys and view classes: `pipe.chain`, `pipe:debounce:...`, `.pipe-*`.

## Consequences

- Updates only the prefix in [0011](0011-triggers-in-own-table.md); the trigger table design and atomic schedule claiming remain unchanged.
- No migration is added while still in development; uninstall and reinstall the plugin to recreate the tables.
