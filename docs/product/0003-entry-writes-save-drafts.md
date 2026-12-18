# 0003: Entry writes save drafts by default

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** Create entry and Update entry steps, step settings, [../design.md](../design.md) steps

## Context

Pipelines can run from agent output, which needs review before it goes live.

## Decision

Create and update steps save a draft. Publishing is a setting on the step. A create step must set the author, because a queued run has no logged-in user.

## Consequences

- Safe by default, but a publishing pipeline needs an explicit opt-in.
- Dry run skips entry writes altogether.
