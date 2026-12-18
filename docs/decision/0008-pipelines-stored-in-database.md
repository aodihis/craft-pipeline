# 0008: Store pipelines in the database

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** `pipeline_pipelines`, `pipeline_runs`, `pipeline_run_steps`, the editor, [../design.md](../design.md)

## Context

Pipelines must be editable on production, where admin changes are often off. Project config is blocked there.

## Decision

Pipelines are rows in `pipeline_pipelines`, with steps as JSON, not project config.

## Consequences

- Pipelines aren't versioned in git or deployed between environments. Export is an open question in [../roadmap.md](../roadmap.md).
- Step JSON needs a version field once the format changes.
