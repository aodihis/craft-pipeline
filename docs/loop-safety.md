# Loop safety

The main risk: an entry or user is saved → a pipeline edits that entry or user → Craft saves again → the pipeline runs again. With an agent step, every pass costs money.

## Ignored saves

A save doesn't trigger anything (for entries or users) when the element is:

- a draft or provisional draft
- a revision
- being propagated to another site
- being resaved in bulk (`resaving`)

## Chain tracking

Each run carries a `Chain` (`id`, `depth`, and `visited` pipeline IDs) in Laravel `Context`, which follows into queued jobs (and is explicitly serialized on `Jobs\RunPipeline::$pipelineChain` for child runs and delayed resumes so `RunSuspension::resolveChain()` preserves depth without double-incrementing).

Rules:

1. **Implicit triggers are blocked inside a chain:** Any entry, asset, user, or custom trigger raised while a chain is active in `Context` is ignored by `LoopGuard::allow()`. Elements created, updated, or disabled by a run belong to that active chain, so implicit triggers do not fire from inside a run.
2. **Explicit sub-pipelines (`runPipeline`) are depth- and cycle-bounded:** `TriggerDispatcher::dispatchSubPipeline()` validates the target via `LoopGuard::allowSubPipeline($target, $chain)` instead of `allow()`. A child run inherits the parent `chainId`, appends each executed pipeline ID to `Chain::$visited`, increments `depth`, and is blocked if the target is disabled or paused, already in `Chain::$visited`, exceeds `Chain::MAX_DEPTH` (`5`, hard cap `255`), or fails `CircuitBreaker::withinCaps()`.

The context must be cleared (restored to its previous value) when a run ends, so later saves in the same process aren't treated as part of it.

A custom step that clears the context, or an outside system that saves the entry again after an HTTP request, gets around rule 1. The limits below still apply.

## Save-time conflict guard

Saving a pipeline runs `TriggerConflictGuard` (backed by `TriggerCycleFinder` and `PipelineCallScope`) to check **publishing** entry-write steps (`createEntry`, `updateEntry` with `publish: true`) against entry triggers (`entryCreated`, `entrySaved`, or `entryRemoved` when disabling an entry), `updateUser` steps against `userSaved` triggers, and `runPipeline` steps against target pipelines for directed cycles:

- Draft-saving entry writes (`publish: false`, the default) cannot trigger entry events and are always allowed, enabling self-enrichment workflows that save drafts.
- `userCreated` → `updateUser` is allowed because `updateUser` updates an existing user and does not re-fire `userCreated`.
- A pipeline cannot save a publishing entry step whose section, entry type and site overlap its own entry triggers, an `updateUser` step alongside its own `userSaved` trigger, or a `runPipeline` step targeting its own pipeline ID or UID (direct self-calls `A → A`, rejected even when the pipeline is disabled).
- An enabled pipeline cannot save triggers, write steps, or `runPipeline` steps that form a directed cycle across enabled pipelines—including multi-hop `runPipeline` cycles (`A → B → A`, `A → B → C → A`, without skipping manual-only pipelines), cross-domain Entry ↔ User cycles (`entrySaved` → `updateUser` paired with `userSaved` → `updateEntry` with `publish: true`), and hybrid entry/user-write + `runPipeline` cycles. Dynamic Twig `runPipeline` targets skip save-time resolution and are enforced at runtime by `Chain::$visited` and `Chain::MAX_DEPTH`. Acyclic combinations (such as a manual pipeline that publishes entries alongside an entry-triggered pipeline that sends email) are allowed.

## Loop structure constraints

- Nested loops (`loopStart` inside another `loopStart`) are rejected.
- `delay` steps are forbidden inside `loopStart..loopEnd` blocks (enforced by `LoopStructure::validate()` on save and at runtime, and prevented in the editor picker and drag/move guards) so a loop cannot multiply delayed queue jobs.

## Two-way sync

If a third party calls back into Craft after a request, the save arrives in a new request with no chain, so the chain rules don't apply. v1 has no incoming webhook trigger. The run cap still limits the damage if a site builds its own return path.

## Limits

| Guard            | Behavior                                                                  |
| :--------------- | :------------------------------------------------------------------------ |
| Lock             | One active run per pipeline and entry, or per pipeline and user (`LoopGuard` + cache-backed `TargetLock` at `pipe:active:{pipelineId}:user:{userId}`, claimed safely via `DB::afterCommit()` and released when `Runner` / `RunPipeline` finishes, fails, or suspends into `Waiting`). `LoopGuard::hasActiveRun()` checks only `Queued` and `Running`, so a run suspended in `Waiting` does not block overlapping runs. |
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
