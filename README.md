# Pipeline

A lightweight workflow automation plugin for Craft CMS 6. Build workflows directly in the Craft control panel with one or more **triggers** followed by an ordered list of **steps**, with no external workflow server required.

## What You Can Build

- **Content automation:** React when entries are created, saved, or removed to transform fields, create or update related entries, or send notifications.
- **AI-powered workflows:** Run structured AI prompts with `laravel/ai` agents or generate images and save them directly as Craft assets.
- **External integrations:** Send HTTP requests (`GET`, `POST`, `PUT`, `PATCH`, `DELETE`) to external APIs and pass response data into later steps.
- **Scheduled jobs:** Run pipelines at a specific date and time, on a repeat interval, or with a cron expression.
- **Batch operations:** Query entries and iterate over lists or ranges with `Loop start` / `Loop end` blocks.

## Features

### Triggers

| Trigger       | When it runs                                                                       |
| :------------ | :--------------------------------------------------------------------------------- |
| Entry created | First time an entry is saved (filtered by section, entry type, site)               |
| Entry saved   | Any time a matching entry is saved (optionally filtered by `changedFields`)        |
| Entry removed | When a matching entry is deleted or disabled                                       |
| Asset saved   | When an asset is uploaded or saved (filtered by volume)                            |
| Schedule      | One-off date/time, repeat interval, or cron expression (via the Laravel scheduler) |
| Manual        | On demand from the control panel ("Run now"), Entries bulk action, CLI, or MCP     |

### Built-in Steps

- **Flow control:** `Continue if`, `Loop start`, `Loop end`, plus optional step-level `runIf` conditions on any step
- **Entries & assets:** `Find entries`, `Create entry`, `Update entry` (writes save as drafts by default, and publishing is opt-in), `Delete entry`, `Update asset`
- **AI:** `AI text` (freeform, JSON, or structured output via `laravel/ai`, with Craft asset multimodal attachments), `AI image` (generates and saves an image to a Craft volume)
- **Data & messaging:** `Transform` (plain text or parsed JSON via sandboxed Twig), `HTTP request` (response headers, opt-in redirects, `failOnError`, and multipart Craft asset uploads), `Send email` (via Laravel mail)
- **Custom steps:** Register your own PHP steps via `Steps::register()` with `CustomStep` fields (`text`, `textarea`, `number`, `select`, `checkbox`) and save-time `validateSettings()` hooks

### Passing Data Between Steps

Every trigger and step has a unique handle across the pipeline, with node metadata at `<handle>.type` and output payload at `<handle>.data.*`. Step settings accept sandboxed Twig expressions with an **Insert data** helper in the editor:

- `<trigger_handle>`: firing trigger metadata (`type`, `time`) and payload (`data.entry` for entry and manual triggers, e.g. `{{ entry_saved.data.entry.title }}`)
- `<step_handle>`: outputs from earlier steps (e.g. `{{ ai_text.data.text }}`, `{{ http_request.data.body.id }}`)
- `loop`: inside loops: `item`, `index`, `count`, `first`, `last`

### Safety, Testing & Observability

- **Dry run:** Preview a pipeline (including trigger/site selection and optional `skipAi` prompt previews) without writing entries, saving assets, sending emails, or sending HTTP requests.
- **Loop safety & alerts:** Cycle-aware guards prevent infinite trigger chains, with configurable limits, automatic pausing, Craft events (`RunFailed`, `PipelinePaused`), and optional email alerts.
- **Portability & CLI:** Duplicate pipelines, export/import portable JSON between environments, and operate via Artisan CLI (`pipeline:list`, `pipeline:run`, `pipeline:retry`, `pipeline:prune`, `pipeline:export`, `pipeline:import`).
- **Run log & retries:** Inspect every run's live progress, inputs, outputs, errors, duration, and AI token usage, and manually retry a failed run from the start or from the failed step.
- **MCP & AI assistant:** Optional integration with Craft's authenticated MCP server and AI assistant to inspect, create, update, pause/resume, run, retry, and dry-run pipelines.
- **Database-backed:** Pipelines are stored in the database (not Project Config), so they can be edited in production even when admin changes are disabled.

## Requirements

- PHP 8.5+
- Craft CMS 6.0.0-beta.6+

## Installation

From your Craft CMS 6 project root:

```sh
composer require aodihis/craft-pipeline:^1.0.0-beta.1
php artisan craft:plugin:install pipeline
```

Once installed, open **Pipeline** in the Craft control panel sidebar to create a workflow, inspect runs, or configure plugin settings.

> **Note:** Scheduled triggers require the Laravel scheduler cron entry to be running on your server.

## Documentation

- [User documentation](https://aodihis.gitbook.io/craft-pipeline/) ([source](docs/user-docs/README.md))
- [Changelog](CHANGELOG.md)
- [Engineering & design docs](docs/README.md)
- [License](LICENSE.md)
