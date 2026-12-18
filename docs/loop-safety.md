# Loop safety

The main risk: entry saved → pipeline edits the entry → entry saved → pipeline runs again. With an agent step, every pass costs money.

## Ignored saves

A save doesn't trigger anything when the element is:

- a draft or provisional draft
- a revision
- being propagated to another site
- being resaved in bulk (`resaving`)

## Chain tracking

Each run carries a chain in Laravel `Context`, which follows into queued jobs:

- chain ID
- depth
- the (pipeline, entry) pairs already run

Rules:

1. A pipeline doesn't run twice for the same entry in one chain.
2. A chain stops at a maximum depth (default 3).

Entries created by a run belong to the same chain, so "created" triggers are covered by the depth limit. The context must be cleared when a run ends, so later saves in the same process aren't treated as part of it.

A custom step that clears the context, or an outside system that saves the entry again after an HTTP request, gets around these rules. The limits below still apply.

## Two-way sync

If a third party calls back into Craft after a request, the save arrives in a new request with no chain, so the chain rules don't apply. v1 has no incoming webhook trigger. The run cap still limits the damage if a site builds its own return path.

## Limits

| Guard            | Behavior                                                                  |
| :--------------- | :------------------------------------------------------------------------ |
| Lock             | One active run per pipeline and entry                                     |
| Debounce         | Repeated saves within a short window make one run                         |
| Run cap          | Maximum runs per pipeline per hour                                        |
| Token cap        | Maximum agent tokens per pipeline per day                                 |
| Breaker          | Reaching a cap, or repeated failures, pauses the pipeline and records why |
| Schedule overlap | A scheduled run is skipped while the previous one is active               |

A paused pipeline stays paused until someone turns it back on.

## Tests required before release

- A pipeline that updates its own trigger entry runs once.
- Two pipelines that trigger each other stop.
- One click on Save in the control panel, on a multi-site entry, makes one run.
- Publishing a new entry fires "created" once.
