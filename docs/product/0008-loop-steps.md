# 0008: Paired loop start and loop end steps

- **Status:** Accepted
- **Date:** 2026-12-23
- **Affects:** step list, `Runner`, `PipelineDefinition`, control panel editor, [../design.md](../design.md) scope

## Context

[0004](0004-no-branching-or-loops-in-v1.md) restricted iteration to entry writes targeting a Find entries result. Pipelines also need to repeat HTTP requests, emails, transforms, or multi-step sequences over any list or numeric range from Twig.

## Decision

Add paired `loopStart` and `loopEnd` steps in the flat step list. Steps between them run once per item returned by a Twig expression on `loopStart`, capped by a max-iterations limit (default 100). Inside a loop, steps read `loop.item`, `loop.index`, `loop.count`, `loop.first` and `loop.last`. `Continue if` inside a loop skips the current iteration; step errors still fail the run. Nested loops and branching remain out of scope.

## Consequences

- Supersedes [0004](0004-no-branching-or-loops-in-v1.md).
- Stored pipelines stay a flat ordered list of steps with no schema change.
- Both backend validation and the editor enforce matching, non-nested `loopStart`/`loopEnd` pairs.
