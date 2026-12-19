# 0011: Triggers in their own table, schedule ticks claimed atomically

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** `pline_triggers`, `pline_runs`, [../design.md](../design.md)

## Context

A pipeline should start from more than one trigger, for example "Run now" plus a schedule. Entry events fire on every save, so finding the matching pipelines must be cheap. A schedule can be heard by two scheduler processes at once, and must not run twice.

## Decision

- A pipeline has many triggers, one row each in `pline_triggers`: a `type`, a JSON `settings`, and for schedules an indexed `nextRunAt`.
- Entry events look up triggers by indexed `type` for enabled pipelines. Section, entry type and site filters stay in `settings` and are checked in PHP. They are never queried in JSON.
- A due schedule is claimed with one compare-and-swap update: `UPDATE ... SET nextRunAt = :next WHERE id = :id AND nextRunAt = :due`. Only the process that changes one row dispatches the run. The run row is created in the same transaction.
- `pline_runs` has a unique index on `(triggerId, scheduledFor)` as a backstop. Event and manual runs leave `scheduledFor` empty.
- Tables use the prefix `pline_`.

## Consequences

- No mutex or cache lock is needed for scheduling, and it works on servers that don't share a cache.
- The next run is computed from the due time, so a late scheduler doesn't replay missed ticks.
- The models, `Pipelines`, `Runner` and the editor still use the old single trigger. Moving them to `pline_triggers` is a separate task.
- Not built yet: the scheduler, a date-field trigger (needs a `checkedAt` window claimed the same way, and a product decision) and the loop-safety lock. Columns that nothing uses yet are listed in [../roadmap.md](../roadmap.md).
- Supersedes "one trigger per pipeline" in [../design.md](../design.md). Decision 0008 is unchanged apart from the new table names.
