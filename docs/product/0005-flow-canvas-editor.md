# 0005: Flow canvas editor, still a straight line

- **Status:** Superseded by [0006](0006-flow-canvas-pans.md)
- **Date:** 2026-12-19
- **Affects:** control panel editor, [../design.md](../design.md) scope, [../roadmap.md](../roadmap.md) step 5

## Context

A form of rows hides the shape of a pipeline. Users expect to see the trigger and steps as connected nodes, as in n8n, and to drag steps into order. [0001](0001-form-based-editor-in-v1.md) ruled this out to save cost.

## Decision

The editor is a flow canvas: a trigger node, then step nodes joined by connectors. Steps are added from a "+" on a connector and reordered by dragging. Clicking a node opens its settings beside the canvas. The flow stays one straight line, so [0004](0004-no-branching-or-loops-in-v1.md) still holds. Nodes are not placed freely and there is no zoom or pan.

## Consequences

- Supersedes [0001](0001-form-based-editor-in-v1.md).
- The stored shape is still an ordered list of steps.
- Branching, if ever added, is a new decision on top of this canvas.
