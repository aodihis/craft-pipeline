# 0010: Unified node handles for triggers and steps

- **Status:** Accepted
- **Date:** 2026-12-26
- **Affects:** triggers, steps, Twig context, control panel editor, [../design.md](../design.md)

## Context

Pipelines can have multiple triggers (see [0007](0007-several-triggers-per-pipeline.md)), including multiple triggers of the same type for different sections or entry types. Previously, triggers had no handles and exposed data through separate top-level `entry` and `trigger` variables while steps exposed data under `steps.<handle>`.

## Decision

Triggers and steps share one node model (`handle`, `type`, `settings`) with handles unique across the entire pipeline (`loop`, `true`, `false`, and `null` are reserved). In Twig, every node is addressed directly by its handle with metadata at top level and payload under `data`:

- Active trigger: `<trigger_handle>.type`, `<trigger_handle>.time`, and `<trigger_handle>.data.entry` (for entry and manual triggers).
- Earlier steps: `<step_handle>.type` and `<step_handle>.data.<key>` (e.g. `transform.data.value`, `find_entries.data.entries`).
- Loop variables remain under `loop.*` inside loops.

Keeping payload under `data` prevents collisions between node metadata (`type`) and step/response fields named `type`. Top-level `entry`, `trigger`, and `steps` wrappers are removed.

## Consequences

- Trigger handles are stored in `pipe_triggers.handle` (unique per pipeline), auto-generated from the trigger type, and customizable in the editor like step handles.
- When a pipeline has multiple triggers, only the firing trigger's handle is populated in Twig for that run.
