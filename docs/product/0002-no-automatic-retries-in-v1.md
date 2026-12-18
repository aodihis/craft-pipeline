# 0002: No automatic retries in v1

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** runner, run log, failed-run screen, [../design.md](../design.md) execution

## Context

A retry could repeat an entry write, an email or an HTTP request.

## Decision

The first error stops the run and marks it failed. Nothing is retried automatically.

## Consequences

- Users have to start a new run by hand after a failure.
- A manual re-run action may follow later. See the run log in the editor.
