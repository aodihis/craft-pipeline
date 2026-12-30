# Run Log & Retries

Every execution of a pipeline creates a **Run** record, and each executed step records a **Run step** row with its input, output, error (if any), duration, and AI token usage.

## Run Log Index

Open **Pipeline → Runs** (`/admin/pipeline/runs`) to view a paginated log of pipeline executions.

![Pipeline runs index in the Craft control panel](../.gitbook/assets/run-log.png)

You can filter runs by:

- **Date range**
- **Pipeline**
- **Status** (`queued`, `running`, `waiting`, `succeeded`, `failed`)

## Run Detail

Click any run to inspect its full execution history (`/admin/pipeline/runs/{id}`):

- Trigger metadata and triggering entry (if applicable)
- Execution timestamps and duration
- Live progress banner and automatic step-by-step updates while a run is queued, running, or waiting on a [Delay](../steps/flow-control.md#delay) step (stops automatically when finished and pauses when the tab is hidden)
- Step-by-step inputs, outputs, error messages, duration, and AI token usage

## Manual Retries

Failed runs are **not** retried automatically, because retrying blindly could duplicate entry writes, HTTP requests, or emails.

When a run fails, users with the **Manage pipelines** permission can retry it from the run detail screen:

- **Retry all steps:** queues a new run from the first step using the original trigger context.
- **Retry from failed step:** queues a new run reusing outputs from previously succeeded steps and resuming at the failed step.

Each retry creates a new `Run` record so the original failure remains in the audit log.

## Failure & Auto-Pause Notifications

Configure **Alert email addresses** in [Plugin Settings](../get-started/configuration.md) to receive an email whenever a circuit breaker automatically pauses a pipeline (run cap, token cap, or consecutive failures). Enable **Notify on every failed run** if you also want an alert on each individual failed live run.

Developers can also listen to `aodihis\craftpipeline\Events\RunFailed` and `aodihis\craftpipeline\Events\PipelinePaused` to integrate with Slack, PagerDuty, or custom monitoring.

## Pruning Old Runs

Run logs can contain entry content and personal data. Configure **Prune runs after (days)** in [Plugin Settings](../get-started/configuration.md) (default: `30` days) to automatically clean up old runs.
