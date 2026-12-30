# Configuration

Global defaults for loop safety, step limits, and run retention are configured in the Craft control panel under **Pipeline → Settings** (`/admin/pipeline/settings`).

> **Note:** Plugin settings are restricted to administrators.

![Pipeline plugin settings](../.gitbook/assets/plugin-settings.png)

## Available Settings

| Setting | Key | Default | Minimum | Description |
| :------ | :-- | :------ | :------ | :---------- |
| **Runs per hour** | `runsPerHour` | `60` | `0` | Maximum number of runs a single pipeline may execute per hour before the circuit breaker pauses it. Set to `0` to disable the cap. |
| **Tokens per day** | `tokensPerDay` | `100000` | `0` | Maximum total AI tokens a single pipeline may consume per day across AI text and AI image steps before the circuit breaker pauses it. Set to `0` to disable the cap. |
| **Max consecutive failures** | `maxFailures` | `5` | `0` | Number of consecutive failed runs before the circuit breaker automatically pauses the pipeline. Set to `0` to disable. |
| **Entry cooldown (seconds)** | `entryCooldownSeconds` | `5` | `0` | Debounce window in seconds for repeated saves of the same entry on the same pipeline. Repeated saves within this window collapse into a single run. |
| **Default loop max iterations** | `defaultLoopMaxIterations` | `100` | `1` | Default upper limit on iterations for a `Loop start` step when the step does not set its own limit. |
| **HTTP timeout (seconds)** | `httpTimeoutSeconds` | `15` | `1` | Request timeout in seconds applied to `HTTP request` steps. |
| **Maximum delay (seconds)** | `maxDelaySeconds` | `604800` | `1` | Maximum seconds a [Delay](../steps/flow-control.md#delay) step may wait before resuming (`604800` seconds = 7 days). |
| **Prune runs after (days)** | `pruneDays` | `30` | `0` | Number of days to keep historical run records and step logs before pruning. Set to `0` to disable automatic pruning. |
| **Queue name** | `queueName` | *(blank)* | — | Queue name for pipeline jobs. Leave blank to use Craft's default queue. Supports environment variables (for example `$PIPELINE_QUEUE`). |
| **Job timeout (seconds)** | `jobTimeoutSeconds` | `300` | `10` | Maximum seconds a queued pipeline job may run before the queue worker times it out (`10`–`3600`). |
| **Alert email addresses** | `alertEmails` | *(blank)* | — | Comma-separated email addresses notified when a pipeline is auto-paused by a circuit breaker. Leave blank to disable alert emails. Supports environment variables (for example `$PIPELINE_ALERTS`). |
| **Notify on every failed run** | `notifyOnRunFailure` | `false` | — | Also email alert recipients on every failed live run, before the consecutive-failure breaker trips. |
| **Enable MCP and AI assistant tools** | `enableMcp` | `false` | — | Exposes Pipeline tools to Craft's authenticated MCP server and AI assistant. Users still need the `Manage pipelines` or `View runs` permission. |
| **Allow private network URLs** | `allowPrivateUrls` | `false` | — | Allows `HTTP request` steps to reach loopback, private network, or local addresses. Leave disabled in production to prevent SSRF. |

## Where Pipelines Are Stored

Pipelines are stored in the database (`pipe_pipelines`, `pipe_triggers`), **not** in Craft Project Config. This lets authorized editors create, edit, pause, or resume workflows directly on production even when `allowAdminChanges` is disabled.

> **Tip:** Because pipelines live in the database, they are not automatically versioned in Git or synced across environments via `project-config/apply`.
