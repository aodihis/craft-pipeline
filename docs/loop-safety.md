# Loop safety

The main risk: an entry or user is saved → a pipeline edits that entry or user → Craft saves again → the pipeline runs again. With an agent step, every pass costs money.

## Ignored saves

A save doesn't trigger anything (for entries or users) when the element is:

- a draft or provisional draft
- a revision
- being propagated to another site
- being resaved in bulk (`resaving`)

## Chain tracking

Each run carries a chain in Laravel `Context`, which follows into queued jobs.

Rule:

1. A pipeline run never triggers itself or another pipeline. Any entry or user event raised while a chain is active in `Context` is ignored.

Elements created, updated or disabled by a run belong to that active chain, so entry and user triggers do not fire from inside a run. The context must be cleared when a run ends, so later saves in the same process aren't treated as part of it.

A custom step that clears the context, or an outside system that saves the entry again after an HTTP request, gets around this rule. The limits below still apply.

## Save-time conflict guard

Saving a pipeline runs `TriggerConflictGuard` (backed by `TriggerCycleFinder`) to check **publishing** entry-write steps (`createEntry`, `updateEntry` with `publish: true`) against entry triggers (`entryCreated`, `entrySaved`, or `entryRemoved` when disabling an entry) and `updateUser` steps against `userSaved` triggers for directed cycles:

- Draft-saving entry writes (`publish: false`, the default) cannot trigger entry events and are always allowed, enabling self-enrichment workflows that save drafts.
- `userCreated` → `updateUser` is allowed because `updateUser` updates an existing user and does not re-fire `userCreated`.
- A pipeline cannot save a publishing entry step whose section, entry type and site overlap its own entry triggers, or an `updateUser` step alongside its own `userSaved` trigger (self-loops).
- An enabled pipeline cannot save triggers or write steps that form a directed cycle across enabled pipelines (e.g. A → B → A, A → B → C → A, or cross-domain Entry ↔ User cycles such as `entrySaved` → `updateUser` paired with `userSaved` → `updateEntry` with `publish: true`). Acyclic combinations (such as a manual pipeline that publishes entries alongside an entry-triggered pipeline that sends email) are allowed.

## Two-way sync

If a third party calls back into Craft after a request, the save arrives in a new request with no chain, so the chain rules don't apply. v1 has no incoming webhook trigger. The run cap still limits the damage if a site builds its own return path.

## Limits

| Guard            | Behavior                                                                  |
| :--------------- | :------------------------------------------------------------------------ |
| Lock             | One active run per pipeline and entry, or per pipeline and user (`LoopGuard` + cache-backed `TargetLock` at `pipe:active:{pipelineId}:user:{userId}`, claimed safely via `DB::afterCommit()` and released when `Runner` / `RunPipeline` finishes or fails) |
| Debounce         | Repeated saves within `entryCooldownSeconds` make one run per pipeline and entry or user (`pipe:debounce:{pipelineId}:user:{userId}`) |
| Run cap          | Maximum runs per pipeline per hour                                        |
| Token cap        | Maximum agent tokens per pipeline per day                                 |
| Breaker          | Reaching a cap, or repeated failures, pauses the pipeline and records why |
| Schedule overlap | A scheduled run is skipped while the previous one is active               |

A paused pipeline stays paused until someone turns it back on. Automatic pauses dispatch `Events\PipelinePaused` (`automatic: true`) and live failures dispatch `Events\RunFailed`; when `alertEmails` is configured in settings, Pipeline sends an email alert on automatic pauses (and optionally on every failed live run when `notifyOnRunFailure` is enabled).

## Tests required before release

- A pipeline that updates its own trigger entry runs once.
- Two pipelines that trigger each other stop.
- One click on Save in the control panel, on a multi-site entry, makes one run.
- Publishing a new entry fires "created" once.
