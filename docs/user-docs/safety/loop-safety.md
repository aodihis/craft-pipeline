# Loop Safety

Automation plugins carry a classic hazard: an entry save triggers a pipeline, which edits the entry, which triggers the pipeline again, potentially burning through AI tokens or flooding email and APIs. Pipeline prevents infinite loops at multiple layers.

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

When saving a pipeline, Pipeline checks **publishing** entry-write steps (`Create entry` and `Update entry` with **Publish** enabled) against entry triggers for directed cycles:

- Draft writes (**Publish** off, the default) never fire entry triggers, so self-enrichment workflows (for example, saving an AI-generated summary to a draft on `Entry saved`) are allowed.
- A pipeline cannot save a publishing step whose section, entry type, and site overlap its own entry triggers.
- An enabled pipeline cannot form a directed cycle with other enabled pipelines (such as A → B → A or A → B → C → A). Non-cyclic combinations (for example, a manual pipeline that publishes entries alongside an `Entry saved` pipeline that sends an email) are allowed.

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
