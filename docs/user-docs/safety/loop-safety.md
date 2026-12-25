# Loop Safety

Automation plugins carry a classic hazard: an entry save triggers a pipeline, which edits the entry, which triggers the pipeline again, potentially burning through AI tokens or flooding email and APIs. Craft Pipeline prevents infinite loops at multiple layers.

## 1. Ignored Saves

Entry triggers automatically ignore saves when the entry is:

- A draft or provisional draft
- A revision
- Being propagated to another site
- Being resaved in bulk (`resaving`)

## 2. Active Chain Tracking

Every pipeline run carries a chain ID in Laravel `Context` (propagated into queued jobs).

**Rule:** A pipeline run never triggers itself or another pipeline. Any entry event raised while a chain is active in `Context` is ignored.

When the run finishes, the chain context is cleared so unrelated later saves in the same process behave normally.

## 3. Save-Time Conflict Guard

When saving a pipeline, Craft Pipeline checks for conflicting entry triggers and entry-write steps (`Create entry` and `Update entry`, whether saving drafts or publishing):

- A pipeline cannot save an entry-write step whose section, entry type, and site overlap its own entry triggers.
- An enabled pipeline cannot save a step that overlaps another enabled pipeline's entry triggers, or a trigger that overlaps another enabled pipeline's entry-write steps.

## 4. Runtime Limits & Circuit Breaker

Even if an external system calls back into Craft after an HTTP request (outside the active chain), runtime guards cap the blast radius:

| Guard | Behavior |
| :---- | :------- |
| **Per-entry lock** | Only one active run per pipeline and entry at a time |
| **Debounce / cooldown** | Repeated saves within `entryCooldownSeconds` collapse into a single run |
| **Hourly run cap** | Stops and pauses the pipeline if it exceeds `runsPerHour` |
| **Daily token cap** | Stops and pauses the pipeline if AI token use exceeds `tokensPerDay` |
| **Circuit breaker** | Reaching a cap or `maxFailures` consecutive failures pauses the pipeline and records the reason |
| **Schedule overlap** | Skips a scheduled tick if the previous run of that pipeline is still active |

A paused pipeline remains paused until an editor reviews the reason banner and clicks **Resume**. All limits can be tuned in [Plugin Settings](../get-started/configuration.md).
