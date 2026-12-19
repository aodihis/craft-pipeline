# 0001: Form-based step list, no canvas in v1

- **Status:** Superseded by [0005](0005-flow-canvas-editor.md)
- **Date:** 2026-12-19
- **Affects:** control panel editor, [../design.md](../design.md) scope, [../roadmap.md](../roadmap.md) step 5

## Context

An n8n-style canvas is costly to build. Most pipelines are a trigger and a few steps in order.

## Decision

The editor is a form: one trigger, then an ordered list of steps that can be added and reordered. No drag-and-drop canvas.

## Consequences

- Whether this is enough is still an open question in the roadmap.
- Ordering is the only structure. See [0004](0004-no-branching-or-loops-in-v1.md).
