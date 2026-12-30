# 0008: Store pipelines in the database

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** `pipe_pipelines`, `pipe_triggers`, `pipe_runs`, `pipe_run_steps` (originally `pline_*`, renamed in [0014](0014-use-pipe-prefix.md)), the editor, [../design.md](../design.md)

## Context

Pipelines must be editable on production, where admin changes are often off. Project config is blocked there.

## Decision

Pipelines are rows in `pline_pipelines` (renamed to `pipe_pipelines` in [0014](0014-use-pipe-prefix.md)), with steps as JSON, not project config.

## Consequences

- Pipelines aren't versioned in git or deployed via Project Config; portable JSON export and import is documented in [../design.md](../design.md).
- Step JSON needs a version field once the format changes.
