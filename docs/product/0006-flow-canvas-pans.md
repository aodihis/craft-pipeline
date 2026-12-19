# 0006: The flow canvas pans and resizes

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** control panel editor, [../design.md](../design.md) control panel

## Context

[0005](0005-flow-canvas-editor.md) ruled out zoom and pan to keep the canvas small. The canvas now fills the page and scrolls inside itself. A long pipeline means scrolling to reach the last step, and dragging the canvas is the gesture users expect from a flow editor.

## Decision

The canvas can be panned by dragging empty space, and resized vertically from its bottom corner. Everything else in 0005 stands: one straight line, nodes are not placed freely, and there is no zoom.

## Consequences

- Supersedes [0005](0005-flow-canvas-editor.md).
- Its single trigger node is amended by [0007](0007-several-triggers-per-pipeline.md): the canvas shows one node per trigger.
- Dragging a node still reorders it. Only empty space pans.
- Branching, if ever added, is still a new decision. See [0004](0004-no-branching-or-loops-in-v1.md).
