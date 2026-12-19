# Roadmap

## Build order

1. Plugin skeleton, tables, runner and run log, with a manual trigger
2. Entry saved, created and removed triggers, with every guard in [loop-safety.md](loop-safety.md)
3. Condition, transform and entry write steps
4. Agent step
5. Control panel editor and dry run
6. Schedule trigger, find entries, HTTP request, email
7. Custom step registration

Pipelines can be defined by a seeder or test until the editor exists.

## Columns not used yet

These exist in the install migration but nothing reads or writes them. Look back when the named feature is built, and drop any that turn out unneeded.

| Column                                          | Table                       | Built with                                    |
| :---------------------------------------------- | :-------------------------- | :-------------------------------------------- |
| `version`                                       | `pline_pipelines`           | The first change to the step JSON format      |
| `pausedAt`, `pausedReason`                      | `pline_pipelines`           | The breaker in [loop-safety.md](loop-safety.md) |
| `chainId`, `depth`                              | `pline_runs`                | Chain tracking in [loop-safety.md](loop-safety.md) |
| `dryRun`                                        | `pline_runs`                | Dry run                                       |
| `scheduledFor`, `nextRunAt`                     | `pline_runs`, `pline_triggers` | Schedule trigger and the claim in [decision 0011](decision/0011-triggers-in-own-table.md) |
| `position`, `status`, `tokens`, `durationMs`    | `pline_run_steps`           | Run log and the token cap                     |
| Indexes on `pline_runs`                         | `pline_runs`                | Run cap, active-run lock, pruning. Check they fit the real queries. |

Also open: a date-field trigger (an entry's date plus an offset) needs a product decision and a `checkedAt` column claimed like `nextRunAt`.

## Open questions

- Which services deserve their own connector later?
- Plugin Store release, or own sites only? This affects licensing, docs and support.
- Is a single straight line enough, or does v2 need branches on the canvas?
- Should pipelines be exportable, to move them between environments?

## Risk

Craft 6 is in beta, with stable expected around March 2027. APIs named in these docs were checked against `6.0.0-beta.4` only where they refer to element events and the Twig sandbox.
