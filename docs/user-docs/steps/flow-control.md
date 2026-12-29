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
