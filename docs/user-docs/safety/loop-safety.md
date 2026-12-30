# Loop Safety

Automation plugins carry a classic hazard: an entry save triggers a pipeline, which edits the entry, which triggers the pipeline again, potentially burning through AI tokens or flooding email and APIs. Pipeline prevents infinite loops at multiple layers.

## 1. Ignored Saves

Entry and user triggers automatically ignore saves when the element is:

- A draft or provisional draft
- A revision
- Being propagated to another site
- Being resaved in bulk (`resaving`)

## 2. Active Chain Tracking

Every pipeline run carries a chain (`id`, `depth`, and `visited` pipeline IDs) in Laravel `Context` (propagated into queued jobs).

- **Implicit triggers are blocked inside a chain:** Any entry, asset, user, or custom trigger raised while a chain is active in `Context` is ignored.
- **Explicit sub-pipelines (`Run pipeline`) are bounded:** A child run queued by [Run pipeline](../steps/flow-control.md#run-pipeline) inherits the parent chain ID, records every visited pipeline ID, and increments `depth`. Dispatching fails if the target pipeline is disabled or paused, is already in the active chain's visited list (preventing dynamic cycles), exceeds the maximum chain depth of **`5`**, or fails its circuit-breaker caps.

When a run finishes, the chain context is restored so unrelated later saves in the same process behave normally.

## 3. Save-Time Conflict Guard

When saving a pipeline, Pipeline checks **publishing** entry-write steps (`Create entry` and `Update entry` with **Publish** enabled) against entry triggers, **Update user** steps against **User saved** triggers, and **Run pipeline** steps against target pipelines for directed cycles:

- Draft writes (**Publish** off, the default) never fire entry triggers, so self-enrichment workflows (for example, saving an AI-generated summary to a draft on `Entry saved`) are allowed.
- `User created` → `Update user` is allowed because updating an existing user does not re-fire `User created`.
- A pipeline cannot save a publishing entry step whose section, entry type, and site overlap its own entry triggers, an `Update user` step alongside its own `User saved` trigger, or a `Run pipeline` step targeting itself (`A → A`, rejected even when disabled).
- An enabled pipeline cannot form a directed cycle with other enabled pipelines—including multi-hop `Run pipeline` cycles (`A → B → A`, `A → B → C → A`, even when intermediate pipelines are manual-only), cross-domain Entry ↔ User cycles (`Entry saved` → `Update user` paired with `User saved` → `Update entry` with **Publish** enabled), and hybrid entry/user-write + `Run pipeline` cycles. Dynamic Twig `Run pipeline` targets are enforced at runtime by visited-pipeline tracking and the max chain depth of `5`. Non-cyclic combinations (for example, a manual pipeline that publishes entries alongside an `Entry saved` pipeline that sends an email) are allowed.

## 4. Loop Structure Constraints

- **No nested loops:** Placing a `Loop start` inside another `Loop start` is rejected.
- **No `Delay` inside loops:** [Delay](../steps/flow-control.md#delay) steps are forbidden inside `Loop start` / `Loop end` blocks (prevented in the editor and rejected on save and at runtime) so a loop cannot fan out into unbounded delayed queue jobs.

## 5. Runtime Limits & Circuit Breaker

Even if an external system calls back into Craft after an HTTP request (outside the active chain), runtime guards cap the blast radius:

| Guard | Behavior |
| :---- | :------- |
| **Per-entry / per-user lock** | Only one active (`queued` or `running`) run per pipeline and entry, or per pipeline and user, at a time. Runs suspended in **`Waiting`** by a [Delay](../steps/flow-control.md#delay) step release their lock and do not block overlapping runs |
| **Debounce / cooldown** | Repeated saves of the same entry or user within `entryCooldownSeconds` collapse into a single run |
| **Hourly run cap** | Stops and pauses the pipeline if it exceeds `runsPerHour` |
| **Daily token cap** | Stops and pauses the pipeline if AI token use exceeds `tokensPerDay` |
| **Circuit breaker** | Reaching a cap or `maxFailures` consecutive failures pauses the pipeline and records the reason |
| **Schedule overlap** | Skips a scheduled tick if the previous run of that pipeline is still active |

A paused pipeline remains paused until an editor reviews the reason banner and clicks **Resume**. All limits can be tuned in [Plugin Settings](../get-started/configuration.md).
