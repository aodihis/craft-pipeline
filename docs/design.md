# Design

## Package

|               |                                                               |
| :------------ | :------------------------------------------------------------ |
| Composer name | `aodihis/craft-pipeline`                                      |
| Plugin handle | `pipeline`                                                    |
| Namespace     | `aodihis\craftpipeline\`                                      |
| Requires      | PHP `^8.5`, `craftcms/cms` `^6.0.0-beta.6`, `laravel/ai` `^1.4` |

Laravel has its own `Pipeline` class and facade, so alias imports where both appear.

## Scope

In v1: a flow canvas editor (one straight line of steps, with paired loop start/end blocks), eight built-in triggers plus custom triggers, the steps below, a run log and loop guards.

Not in v1: branching or parallel paths, nested loops, PHP typed into the control panel, agent tools.

## Model

A **pipeline** has one or more triggers and an ordered list of steps. A **run** is one execution of it. A **run step** records one step of a run.

## Triggers

| Trigger       | Source                                              | Settings                     |
| :------------ | :-------------------------------------------------- | :--------------------------- |
| Entry created | `ElementSaved`, first save only                     | sections, entry types, sites |
| Entry saved   | `ElementSaved`                                      | sections, entry types, sites, changed fields |
| Entry removed | `ElementDeleted`, or a save that disables the entry | sections, entry types, sites |
| Asset saved   | `ElementSaved` for Craft assets                     | volumes                      |
| User created  | `ElementSaved` for Craft users, first save only     | — (Craft assigns default groups after `ElementSaved`) |
| User saved    | `ElementSaved` for Craft users                      | user groups (Craft Pro+), changed fields |
| Schedule      | Laravel scheduler                                   | date and time, repeat interval, or cron expression |
| Manual        | "Run now" button or Entries index bulk action       | entry (optional)             |

The schedule needs the Laravel scheduler's cron entry on the server.

"Created" should check the element's `firstSave` flag. `isNew` may be false when the control panel publishes a new entry from its draft, so cover this with a test.

Which saves are ignored is defined in [loop-safety.md](loop-safety.md).

### Custom triggers

Developers register a PHP class implementing `Contracts\Trigger` (or extending `Triggers\CustomTrigger`) with `Triggers::register()` from a plugin, module, or service provider's `boot()` method. A trigger declares its type, label, and `matches(array $settings, array $payload): bool` filter. Extending `CustomTrigger` also adds optional editor metadata (`about()`, `icon()`, `defaultHandle()`, plain config `fields()`, and `outputs()`), save-time `validateSettings()`, worker-time `hydratePayload()`, and dry-run `samplePayload()`. Developers fire registered triggers with `TriggerDispatcher::fire($type, $payload, entryId: ..., siteId: ...)`, which runs `matches()` and queues matching pipelines through `LoopGuard`, chain tracking, and `afterCommit()`.

## Steps

| Step         | Does                                                              |
| :----------- | :---------------------------------------------------------------- |
| Continue if  | Stops the run (or skips the current loop iteration) unless a Twig expression is true |
| Loop start   | Repeats steps until the matching Loop end for each item in a Twig list |
| Loop end     | Marks the end of a Loop start block                               |
| Delay        | Suspends the run for a duration or until an ISO-8601 timestamp, then resumes the same run (not allowed inside loops) |
| Run pipeline | Queues another pipeline's manual trigger asynchronously with chain tracking and optional entry/site/input |
| Find entries | Queries by section, type and criteria, with a required limit      |
| Create entry | Writes mapped fields to a new entry                               |
| Update entry | Writes mapped fields to an existing entry                         |
| Delete entry | Soft-deletes (trashes) or permanently deletes an existing entry   |
| Update asset | Updates an existing Craft asset's title, alt text and fields      |
| Find users   | Queries Craft users by group, status, admin flag and allowlisted criteria, with a required limit |
| Update user  | Updates a single Craft user's names, custom fields, groups or account status |
| Agent        | Sends a prompt (and optional Craft asset attachments) through `laravel/ai` and returns structured output |
| AI image     | Generates an image through `laravel/ai` and saves it as a Craft asset in a chosen volume and optional folder, with configurable filename and format |
| Transform    | Builds a text or parsed JSON value with sandboxed Twig            |
| HTTP request | Sends a request you build, see [HTTP request](#http-request)      |
| Send email   | Uses Laravel mail                                                 |
| Clear cache  | Invalidates allowlisted Craft 6 caches (`template`, `graphql`, `elements`, `transformIndexes`, `compiledTemplates`, `compiledViews`) and optional custom Twig cache tags |

Entry writes save a **draft** by default. Publishing is a setting on the step. Author is optional on create steps, and when omitted the entry is saved with no author.

Any step (except `loopEnd` and `continueIf`) also accepts an optional `runIf` sandboxed Twig condition: when `runIf` evaluates to `false`, that step is recorded as `skipped` (`{ skipped: true }`) and the pipeline continues to later steps (allowing lightweight conditional / if-else steps without branching the canvas).

Find entries returns a list. An entry write step can take that list as its target, or a Loop start / Loop end pair can repeat any sequence of steps over a list or range (for example `find_entries.data.entries` or `1..5`), capped by a max-iterations limit (default 100). Nested loops are not allowed.

### HTTP request

| Setting | Content                                                                 |
| :------ | :---------------------------------------------------------------------- |
| Method  | GET, POST, PUT, PATCH or DELETE                                         |
| URL     | Twig string, for example `https://api.example.com/items/{{ entry_saved.data.entry.id }}` |
| Headers | Name and value pairs, which can reference environment variables         |
| Body    | Field and value pairs sent as JSON (or multipart fields when uploading a file), or a raw Twig template |
| File upload | Optional Craft asset ID (`fileAssetId`, Twig supported, max 10 MiB) and form field name (`fileField`, default `file`) |
| Redirects | Optional `followRedirects` (default `false`; when `true`, follows up to 5 hops with SSRF validation on every hop) |
| Error handling | Optional `failOnError` (default `true`; set `false` to return 4xx/5xx status, headers and body without failing) |

In a raw template, pass values through `json_encode` so quotes in content don't break the JSON.

The response status, lowercase headers map, and body are available to later steps, for example `{{ send.data.body.id }}` or `{{ send.data.headers['etag'] }}`. By default a response of 400 or above fails the step unless `failOnError` is `false`.

To sync removals, make a pipeline with the "Entry removed" trigger and send a DELETE. The job must load trashed entries.

Ready-made connectors for specific services can come later, as custom steps.

### Custom steps

Developers register a PHP class implementing `Contracts\Step` (or extending `Steps\BaseStep` / `Steps\CustomStep`) with `Steps::register()` from a plugin or service provider's `boot()` method. A step declares its type, label, and `run()` method that receives `RunContext` and settings and returns an array. Extending `BaseStep` adds optional `beforeRun(StepExecuting $event)` and `afterRun(StepExecuted $event)` hooks. Extending `CustomStep` also adds optional editor metadata (`about()`, `group()`, `icon()`, `fields()`, and `outputs()`) so the step appears in the control panel picker, renders its settings form, and exposes its outputs to later steps' Insert data list.

Before and after each step executes, `Runner` dispatches Laravel/Craft 6 events `Events\StepExecuting` (validatable via `$isValid`, mutable `$settings`) and `Events\StepExecuted` (mutable `$output`, dispatched on success only).

## Data between steps

Every node (trigger or step) has a unique handle across the pipeline (`loop`, `true`, `false`, and `null` are reserved). Settings are Twig strings rendered against:

- `<trigger_handle>`: metadata (`type`, `time`) and payload (`data.entry` for entry/manual triggers, `data.changedFields` on `entrySaved` and `userSaved`, `data.asset` on `assetSaved`, sanitized `data.user` on `userCreated` and `userSaved`, `data.<key>` for `runPipeline` inputs on manual triggers and custom triggers, e.g. `{{ entry_saved.data.entry.title }}`, `{{ user_saved.data.user.fullName }}`)
- `<step_handle>`: metadata (`type`) and payload (`data.<key>`, for example `{{ summary.data.text }}`; for Transform steps, directly `data`, e.g. `{{ transform.data }}` or `{{ transform.data.title }}`)
- `loop`: inside a loop only (`item`, `index`, `count`, `first`, `last`)

The editor's Insert data list offers only outputs defined here. A step type with no row offers none until its output is documented.

| Step         | Output                   |
| :----------- | :----------------------- |
| Continue if  | `passed`                 |
| Loop start   | `items`, `count`         |
| Loop end     | `iterations`, `skipped`  |
| Delay        | `seconds`, `resumeAt`, `delayed`, `resumedAt` (added on resume), `note` (added on `sync` queue driver) |
| Run pipeline | `pipelineId`, `pipelineName`, `triggerHandle`, `runId`, `status`, `dispatched` |
| Transform    | Direct on `data` (text/array as `<handle>.data`, JSON object keys as `<handle>.data.<key>`) |
| Find entries | `entries`, `ids`, `count` |
| Create entry | `entryId`, `draftId` |
| Update entry | `entryId`, `draftId` (or `entryIds`, `draftIds`, `count`, `results` for bulk updates) |
| Delete entry | `entryId`, `hardDelete`, `deleted` |
| Update asset | `assetId`, `title`, `alt`, `filename`, `url` |
| Find users   | `users`, `ids`, `count` |
| Update user  | `userId`, `username`, `email`, `fullName`, `status`, `groups` |
| Agent        | `text`, `json` (in JSON mode), and declared schema fields |
| AI image     | `assetId`, `filename`, `volume`, `folder`, `url` |
| HTTP request | `status`, `headers`, `body` |
| Send email   | `to`, `cc`, `bcc`, `subject`, `sent` |
| Clear cache  | `targets`, `tags`, `cleared` |

Templates come only from the pipeline definition and are rendered once. Output from a step is never rendered as a template. See [security.md](security.md).

## Storage

| Table                | Holds                                                                      |
| :------------------- | :------------------------------------------------------------------------- |
| `pipe_pipelines`     | name, enabled, steps (JSON), version |
| `pipe_triggers`      | pipeline, handle, type, settings (JSON), next run time (schedules)         |
| `pipe_runs`          | pipeline, trigger, scheduled time, status, trigger entry and site, chain ID, depth, times |
| `pipe_run_steps`     | run, step handle, input, output, error, token use, duration                |

Entry events find triggers by the indexed `type`. Their filters (sections, entry types, sites) live in `settings` and are checked in PHP. A due schedule is claimed with one compare-and-swap update on `nextRunAt`, and `pipe_runs` is unique on trigger and scheduled time, so two schedulers never start the same tick. See [decision 0011](decision/0011-triggers-in-own-table.md).

Pipelines live in the database, not project config, so they can be edited on production where admin changes are off. Pipelines can be duplicated in place or moved between environments using portable JSON export/import, which maps sections, entry types, sites, volumes, user groups (`userGroup`), and authors by handle, maps `runPipeline` targets by pipeline `uid` on export (resolving by `uid` with `name` fallback on import while leaving Twig expressions unchanged), and imports new pipelines disabled.

Old runs are pruned after a configurable number of days.

## Execution

1. A trigger passes the filters and guards.
2. A queued job is dispatched after the database transaction commits.
3. The job reloads the entry, then runs the steps in order.
4. Each step writes its run step row.
5. If a `delay` step suspends execution, the `Run` is marked `RunStatus::Waiting` (`finishedAt: null`), its delay step is marked `waiting`, its `TargetLock` is released, and a delayed `Jobs\RunPipeline` job (`withResumeAfter`, `withTriggerData`, `withPipelineChain`) is dispatched `afterCommit()`. When the delayed job runs, `RunSuspension::claimRun()` atomically transitions the same `Run` from `Waiting` back to `Running`, `RunResumer::seedWaiting()` hydrates prior step outputs without duplicating `RunStep` rows and marks the delay step `succeeded` (adding `resumedAt`), and execution continues at the next step. Multiple `delay` steps are supported in one pipeline; if the pipeline is disabled, paused, or deleted—or the delay step was removed—before resume, the run fails cleanly. With Laravel's `sync` queue driver, the delayed job resumes immediately without waiting and records a `note` on the step output.
6. The first error stops the run and marks it failed.

Failed runs aren't retried automatically in v1, because a retry could repeat a write or an email. Operators can trigger a manual retry from a run's detail page (either retrying all steps or resuming from the failed step), which queues a new `Run` record. See [product 0009](product/0009-manual-run-retries.md).

**Dry run** executes a pipeline without entry writes, user writes, asset saves, cache clears, sub-pipeline dispatches, delay suspension, email, or HTTP requests, and shows what would have happened (subsequent steps after a `delay` continue previewing). Dry runs and manual runs accept an optional trigger selection, entry ID and site ID (dry runs also accept an optional user ID for user triggers); dry runs also support skipping live AI text calls (`skipAi` / `aiMode: "skip"`) to preview rendered prompts without spending tokens.

## Control panel

- Pipeline list: enabled state, last run, pause/resume, a play button to queue a live run for pipelines with a manual trigger, and a JSON import form
- Editor: a canvas with one or more trigger nodes, then step nodes. Clicking a node opens its settings in a side drawer. The action menu offers Pause or Resume, Duplicate, Export JSON, and Dry run for saved pipelines, and Run now when the pipeline has a manual trigger. Paused pipelines show a banner with the reason and a Resume button.
  - Triggers can be added and removed while at least one remains. Entry triggers filter by sections, entry types and sites (all when none are selected). User saved triggers filter by user groups (Craft Pro+) and changed fields. Schedule triggers take a date and time, a repeat interval, or a cron expression.
  - Steps are added with "+" from a searchable picker, and reordered by dragging, the drawer's move buttons, or Alt and the arrow keys.
  - The canvas fills the page and scrolls inside itself. Drag empty space to pan it, or its bottom corner to resize it.
  - A handle is letters, numbers and underscores, cannot start with a number, cannot be a reserved word (`loop`, `true`, `false`, `null`), and is unique across all triggers and steps in the pipeline. New triggers and steps are named after their type, with a number added only when that handle is taken. The backend must enforce the same rule.
  - Each node shows whether it is ready, needs setup, has an invalid handle, or reads a step that is no longer earlier. This check is in the editor only.
  - Fields that take Twig offer an Insert data list of trigger and earlier step values.
- Runs: paginated index filterable by date range, pipeline and status (`queued`, `running`, `waiting`, `succeeded`, `failed`), plus an individual run detail screen showing trigger, metadata, live step-by-step progress while queued, running, or waiting, per-step input, output, error, duration and token use, with actions to retry all steps or retry from the failed step
- Settings: loop-safety limits, run retention, maximum delay duration (`maxDelaySeconds`, default `604800`s / 7 days), queue name (`queueName`) and worker job timeout (`jobTimeoutSeconds`), failure/auto-pause alert emails (`alertEmails`, `notifyOnRunFailure`), opt-in MCP/AI assistant tools (`enableMcp`), and private network URL opt-in (`allowPrivateUrls`)
- Routes: `pipeline` (list), `pipeline/import` (JSON import), `pipeline/new` and `pipeline/{id}` (editor), `pipeline/{id}/duplicate`, `pipeline/{id}/export`, `pipeline/runs` (run index), `pipeline/runs/{id}` (run detail), `pipeline/runs/{id}/status` (live status poll), `pipeline/runs/{id}/retry` (manual retry), `pipeline/settings`. The plugin's sidebar section links the list, runs and settings.

## Craft MCP and AI assistant

When **Enable MCP and AI assistant tools** (`enableMcp`, off by default) is enabled in plugin settings, `PipelineCapabilities`, `PipelineOperationCapabilities` and `RunCapabilities` register tools with Craft 6's `CapabilityRegistry`, making them available to Craft's authenticated MCP server (HTTP and stdio) and Craft's built-in AI assistant:

- Pipeline management (`pipeline:managePipelines`): `pipeline_schema`, `pipeline_list`, `pipeline_get`, `pipeline_create` (defaults to `enabled: false`), `pipeline_update`, `pipeline_delete`, `pipeline_dry_run`, `pipeline_pause`, `pipeline_resume`, `pipeline_run`, `pipeline_runs_retry`
- Run history (`pipeline:viewRuns`): `pipeline_runs_list`, `pipeline_runs_get`

## Artisan CLI commands

The plugin registers console commands via Craft 6's `HasCommands` concern for CI/CD, cron, and server operations:

- `pipeline:list` (`--enabled`, `--disabled`, `--paused`, `--json`)
- `pipeline:run {pipeline}` (`--entry=`, `--site=`, `--user=`, `--trigger=`, `--dry-run`, `--skip-ai`, `--json`)
- `pipeline:retry {run}` (`--from-failed`, `--json`)
- `pipeline:prune` (`--days=`)
- `pipeline:export {pipeline}` (`--output=`)
- `pipeline:import {file}` (`--enable`, `--json`, supports `-` for stdin)
