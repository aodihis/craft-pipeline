# 0004: No branching, parallel paths or general loops in v1

- **Status:** Superseded by [0008](0008-loop-steps.md)
- **Date:** 2026-12-19
- **Affects:** step list, Condition and Find entries steps, [../design.md](../design.md) scope

## Context

Branches, parallel paths and loops make runs hard to reason about, and need a canvas to show well.

## Decision

A pipeline is a straight list. A Condition step can stop the run. A Find entries result can be the target of an entry write step, capped by its limit. There are no other loops.

## Consequences

- Fan-out is limited to one Find entries list.
- Revisit together with [0001](0001-form-based-editor-in-v1.md).
