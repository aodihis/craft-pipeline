# Loop safety

The main risk: entry saved → pipeline edits the entry → entry saved → pipeline runs again. With an agent step, every pass costs money.

## Ignored saves

A save doesn't trigger anything when the element is:

- a draft or provisional draft
- a revision
- being propagated to another site
- being resaved in bulk (`resaving`)

## Chain tracking

Each run carries a chain in Laravel `Context`, which follows into queued jobs.

Rule:

1. A pipeline run never triggers itself or another pipeline. Any entry event raised while a chain is active in `Context` is ignored.

Entries created, updated or disabled by a run belong to that active chain, so entry triggers do not fire from inside a run. The context must be cleared when a run ends, so later saves in the same process aren't treated as part of it.

A custom step that clears the context, or an outside system that saves the entry again after an HTTP request, gets around this rule. The limits below still apply.

## Save-time conflict guard

Saving a pipeline rejects entry-write steps (`createEntry`, `updateEntry`, whether saving drafts or publishing) whose section, entry type and site overlap an entry trigger (`entryCreated`, `entrySaved`, or `entryRemoved` when disabling an entry):

- A pipeline cannot save a step that overlaps its own entry triggers.
- An enabled pipeline cannot save a step that overlaps another enabled pipeline's entry triggers, or a trigger that overlaps another enabled pipeline's entry-write steps.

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
