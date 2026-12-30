# MCP & AI Assistant

Pipeline integrates with Craft CMS 6's native **authenticated MCP server** (HTTP and stdio) and **Craft AI assistant**, letting authorized users create, inspect, dry-run, and troubleshoot pipelines from an AI client or Craft's built-in assistant.

## Enabling the Feature

MCP and AI assistant tools are **disabled by default**.

1. Go to **Pipeline → Settings** (`/admin/pipeline/settings`) as an administrator.
2. Turn on **Enable MCP and AI assistant tools** (`enableMcp`).
3. Save settings.

Pipeline tools are never exposed on Craft's public (unauthenticated) MCP server.

## Permissions & Safety

- **Permissions enforced:** Users only see and call tools permitted by their Craft permissions (`pipeline:managePipelines` for pipeline tools, `pipeline:viewRuns` for run query tools).
- **OAuth scopes & approvals:** Read-only tools require `mcp:read` over HTTP and run automatically in Craft's AI assistant. Write tools require `mcp:write` and prompt for user approval in Craft's AI assistant.
- **Disabled by default:** Pipelines created with `pipeline_create` default to `enabled: false` so you can review or dry-run them before enabling live triggers.

## Available Tools

### Pipeline Management (`pipeline:managePipelines`)

| Tool | Access | Description |
| :--- | :----- | :---------- |
| `pipeline_schema` | Read | Returns built-in and custom trigger types and step types with their settings schemas and outputs, Twig variable reference, sections, entry types, fields, sites, volumes, authors, and configured AI providers. |
| `pipeline_list` | Read | Lists pipelines with status, triggers, step count, and latest run summary. Optionally filter by `enabled`. |
| `pipeline_get` | Read | Gets a pipeline's full triggers and steps by `id` or `uid`. Call before `pipeline_update` to preserve unchanged values. |
| `pipeline_create` | Write | Creates a new pipeline. Defaults to `enabled: false`. |
| `pipeline_update` | Write | Updates a pipeline by `id`. Omitted top-level fields keep their current values; passing `triggers` or `steps` replaces the entire list, so include all unchanged items with their previous values. |
| `pipeline_delete` | Write (destructive) | Permanently deletes a pipeline, its triggers, and its run history. |
| `pipeline_dry_run` | Write | Executes a pipeline in dry-run mode and returns per-step results. Accepts optional `entryId` and `options` (`siteId`, `triggerHandle`, and `aiMode`: `"live"` or `"skip"`). |
| `pipeline_pause` | Write | Pauses a pipeline by `id` or `uid`, with an optional `reason`. |
| `pipeline_resume` | Write | Resumes a paused pipeline by `id` or `uid`. |
| `pipeline_run` | Write | Queues a live run for an enabled, unpaused pipeline's manual trigger, with optional `entryId` and `options` (`siteId`, `triggerHandle`). |
| `pipeline_runs_retry` | Write | Queues a retry for a finished live run by `id` or `uid` (`mode`: `"all"` or `"fromFailed"`). |

### Run History (`pipeline:viewRuns`)

| Tool | Access | Description |
| :--- | :----- | :---------- |
| `pipeline_runs_list` | Read | Queries runs newest first, with optional `filters` (`pipelineId`, `status`, `from`, `to`) and `limit`/`offset` pagination. |
| `pipeline_runs_get` | Read | Gets a single run by `id` or `uid`, including all recorded steps with inputs, outputs, errors, tokens, and durations. |
