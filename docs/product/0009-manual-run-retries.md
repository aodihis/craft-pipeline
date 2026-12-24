# 0009: Manual run retries

- **Status:** Accepted
- **Date:** 2026-12-24
- **Affects:** runner, run log, run detail screen, [../design.md](../design.md) execution

## Context

Decision [0002](0002-no-automatic-retries-in-v1.md) keeps failures from retrying automatically because a retry can repeat side effects such as entry writes, emails or HTTP requests. Operators still need a way to retry a finished run by hand from the run detail page, either from the beginning or starting at the failed step.

## Decision

- Add manual retry actions on the individual run detail screen:
  - **Retry all:** creates a new queued `Run` for the same pipeline, trigger and entry and dispatches `RunPipeline`.
  - **Retry from failed step:** available on failed runs when the failed step still exists in the pipeline. Creates a new queued `Run` that seeds `RunContext` with the succeeded outputs of earlier steps, records those earlier steps as `skipped`, and resumes execution from the failed step (or the enclosing `Loop start` if the failure occurred inside a loop).
- Automatic retries remain off.

## Consequences

- Original runs stay immutable for auditing; every retry creates its own `Run` record.
- Retries run through the Craft queue like normal runs and require the pipeline to be enabled and not paused.
- Retrying from a failed step inside a loop re-runs that loop block from its `Loop start` because per-iteration state is not persisted.
