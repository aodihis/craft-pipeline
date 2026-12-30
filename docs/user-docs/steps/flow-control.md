# Flow Control

## Step-Level `Run if` Condition

Any step (except **Continue if** and **Loop end**) accepts an optional **Run if** sandboxed Twig condition in its side drawer (`settings.runIf`).

- When left blank, the step always runs.
- When set and evaluated to `false`, **only that step is skipped** (recorded with status `skipped` and output `{{ <handle>.data.skipped }}` equal to `true`) and the rest of the pipeline continues.
- To build a lightweight **if / else** pair, set `runIf` on the first step (e.g. `entry_saved.data.entry.featured`) and set `runIf` on the fallback step to `first_step.data.skipped ?? false`.

---

## Continue if

Evaluates a sandboxed Twig expression. If the expression evaluates to `false`:

- **Outside a loop:** stops the rest of the pipeline cleanly (the run succeeds, remaining steps are skipped).
- **Inside a loop:** skips the rest of the current iteration and moves to the next item.

### Settings

- **Expression** *(required)*: a Twig expression that evaluates to truthy or falsy, e.g. `entry_saved.data.entry.status == 'live'` or `find_entries.data.count > 0`.

### Output

| Key | Description |
| :-- | :---------- |
| `passed` | Boolean result (`true` or `false`) |

---

## Loop start & Loop end

Repeats every step between a paired **Loop start** and **Loop end** block for each item in a list or range.

> **Note:** Nested loops (a `Loop start` inside another `Loop start`) are not allowed.

### Loop start Settings

- **Items** *(required)*: a Twig expression that evaluates to a list or range, e.g. `find_entries.data.entries` or `1..5`.
- **Max iterations** *(optional)*: upper cap on the number of items allowed (capped at `1000`, or `defaultLoopMaxIterations` if configured higher). Defaults to `defaultLoopMaxIterations` from [Plugin Settings](../get-started/configuration.md) (`100` by default). If the evaluated list exceeds this limit, the step fails.

### Loop Variables

Inside a loop block, every step can reference the `loop` variable:

- `loop.item`: current item in the list
- `loop.index`: 0-based iteration index (`0`, `1`, `2`, ...)
- `loop.count`: total number of items
- `loop.first`: `true` on the first iteration
- `loop.last`: `true` on the last iteration

### Outputs

**Loop start:**

| Key | Description |
| :-- | :---------- |
| `items` | The resolved list of items |
| `count` | Total number of items |

**Loop end:**

| Key | Description |
| :-- | :---------- |
| `iterations` | Number of iterations executed |
| `skipped` | Number of iterations skipped (e.g. by a `Continue if` step inside the loop) |

---

## Delay

Suspends the current pipeline run for a configured duration or until an ISO-8601 timestamp, then resumes the **same run** on the queue at the next step.

> **Not allowed inside loops:** **Delay** steps cannot be placed inside a `Loop start` / `Loop end` block. The editor hides **Delay** inside loop step pickers, blocks moving or dragging it into a loop, and both save-time and runtime validation reject loops containing a delay.

### Settings

Configure either a **duration** (`Amount` + `Unit`) or a **timestamp** (`Until`). When **Until** is non-blank, it takes precedence over **Amount** and **Unit**.

- **Amount** *(required when `Until` is blank)*: positive integer or sandboxed Twig expression resolving to a positive integer.
- **Unit** *(optional, default: `seconds`)*: `seconds`, `minutes`, `hours`, or `days`.
- **Until** *(optional)*: ISO-8601 future timestamp (supports sandboxed Twig, for example `{{ entry_saved.data.entry.postDate|date('c') }}`). Past timestamps are rejected.

The computed delay must be at least `1` second and no greater than **Maximum delay (seconds)** (`maxDelaySeconds`) in [Plugin Settings](../get-started/configuration.md) (default: `604800` seconds / 7 days).

### Waiting & Resume Behavior

- **Same-run `Waiting` status:** When a `Delay` step runs, the current run transitions to **`Waiting`** (and the delay step row is marked `waiting`), releases its per-target lock so overlapping runs are not blocked, and dispatches a delayed queue job after the database transaction commits.
- **Resume:** When the delay expires, the worker atomically reclaims the same run, hydrates all prior step outputs without duplicating earlier run-step rows, marks the delay step `succeeded` with a `resumedAt` timestamp, and continues from the step immediately after the delay.
- **Multiple delays:** A pipeline can include multiple `Delay` steps; each suspends and resumes the same run in turn.
- **Deleted or paused pipelines:** If the pipeline is disabled, paused, or deleted—or the `Delay` step itself was removed—before the delayed job runs, the run fails cleanly.
- **`sync` queue driver:** When Laravel's default queue driver is `sync`, the delayed job executes immediately without waiting and records a `note` explaining that the `sync` driver resumed immediately.

### Output

| Key | Description |
| :-- | :---------- |
| `seconds` | Computed delay duration in seconds |
| `resumeAt` | ISO-8601 timestamp when the run is scheduled to resume |
| `delayed` | `true` on live runs (`false` on dry runs) |
| `resumedAt` | ISO-8601 timestamp when the run actually resumed (added upon resume) |
| `note` | Present when using the `sync` queue driver (`Queue driver is sync; resumed immediately without waiting.`) |

### Dry-run behavior

During a dry run, **Delay** renders Twig, validates the duration or timestamp against `maxDelaySeconds`, and returns `{ dryRun: true, seconds, resumeAt, delayed: false }` **without** suspending the run. Subsequent steps continue previewing normally.

---

## Run pipeline

Queues another pipeline **asynchronously** (after the database transaction commits) while preserving chain tracking and loop-safety guards.

### Settings

- **Target pipeline** *(required)*: choose another pipeline from the dropdown (the current pipeline is excluded), or switch to a sandboxed Twig expression that resolves to a pipeline numeric ID or UID. On JSON export, static pipeline references are exported by `uid` and resolved by `uid` (with `name` fallback) on import; Twig expressions are preserved as-is.
- **Manual trigger** *(optional)*: manual trigger handle on the target pipeline (Twig-supported). When omitted, Pipeline uses the target pipeline's **first `Manual` trigger**. The target pipeline must have a matching `Manual` trigger.
- **Entry ID** *(optional)*: Craft entry ID or Twig expression resolving to a positive integer (for example `{{ entry_saved.data.entry.id }}`) passed to the child run.
- **Site ID** *(optional)*: Craft site ID or Twig expression resolving to a positive integer passed to the child run.
- **Input** *(optional)*: key-value map or Twig-rendered JSON object string passed as the child run's trigger data. Steps in the target pipeline read these values via `{{ <trigger_handle>.data.<key> }}` (for example `{{ manual.data.reason }}`).

### Loop Safety & Runtime Checks

- **Save-time checks:** Direct self-calls (`A → A`, even when disabled), multi-hop `Run pipeline` cycles (`A → B → A`, `A → B → C → A`), and hybrid entry/user-write + `Run pipeline` cycles are rejected on save.
- **Runtime checks:** The target pipeline must exist, be enabled, not be paused, have a matching `Manual` trigger, stay within its run/token circuit-breaker caps, not already appear in the active chain's visited pipeline list, and stay within the maximum chain depth of **`5`**. See [Loop Safety](../safety/loop-safety.md#2-active-chain-tracking).

### Output

**Live run:**

| Key | Description |
| :-- | :---------- |
| `pipelineId` | Numeric ID of the target pipeline |
| `pipelineName` | Name of the target pipeline |
| `triggerHandle` | Handle of the target pipeline's manual trigger that was queued |
| `runId` | ID of the newly queued child run (`null` on dry runs) |
| `status` | `'queued'` on live runs (`'dryRun'` on dry runs) |
| `dispatched` | `true` on live runs (`false` on dry runs) |

### Dry-run behavior

During a dry run, **Run pipeline** resolves the target pipeline, manual trigger, optional `entryId`/`siteId`, and `input`, and checks enabled/paused state, visited-pipeline cycles, and max chain depth (`5`) **without** queueing a child run. It returns `{ dryRun: true, pipelineId, pipelineName, triggerHandle, runId: null, status: "dryRun", dispatched: false, entryId, input }`.
