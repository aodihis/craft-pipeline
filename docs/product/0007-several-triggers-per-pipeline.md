# 0007: A pipeline can have several triggers

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** control panel editor, [../design.md](../design.md), [../decision/0011-triggers-in-own-table.md](../decision/0011-triggers-in-own-table.md)

## Context

Most useful pipelines want to start in more than one way, for example on a schedule and from a "Run now" button. One trigger per pipeline forces a copy for each.

## Decision

A pipeline has one or more triggers. Any of them starts the same steps. The steps are still one straight line, so [0004](0004-no-branching-or-loops-in-v1.md) holds.

## Consequences

- Amends [0005](0005-flow-canvas-editor.md) and [0006](0006-flow-canvas-pans.md): the canvas will show one trigger node per trigger. The editor still edits a single trigger until a follow-up changes it.
- Each run records which trigger started it.
