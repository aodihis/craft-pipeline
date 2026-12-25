# Craft Pipeline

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
| Entry saved   | Any time a matching entry is saved                                                 |
| Entry removed | When a matching entry is deleted or disabled                                       |
| Schedule      | One-off date/time, repeat interval, or cron expression (via the Laravel scheduler) |
| Manual        | On demand from the control panel ("Run now"), optionally targeting an entry        |

### Built-in Steps

- **Flow control:** `Continue if`, `Loop start`, `Loop end`
- **Entries:** `Find entries`, `Create entry`, `Update entry` (writes save as drafts by default, and publishing is opt-in)
- **AI:** `Agent` (structured output via `laravel/ai`), `AI image` (generates and saves an image to a Craft volume)
- **Data & messaging:** `Transform` (sandboxed Twig), `HTTP request`, `Send email` (via Laravel mail)
- **Custom steps:** Register your own PHP steps via `Steps::register()`

### Passing Data Between Steps

Step settings accept sandboxed Twig expressions with an **Insert data** helper in the editor:

- `entry`: the triggering entry, if any
- `trigger`: trigger type and timestamp
- `steps.<handle>`: outputs from earlier steps (e.g. `{{ steps.summary.text }}`, `{{ steps.http_request.body.id }}`)
- `loop`: inside loops: `item`, `index`, `count`, `first`, `last`

### Safety, Testing & Observability

- **Dry run:** Preview a pipeline without writing entries, saving assets, sending emails, or firing non-GET HTTP requests.
- **Loop safety:** Built-in guards prevent infinite trigger chains, with configurable limits and automatic pausing.
- **Run log & retries:** Inspect every run's inputs, outputs, errors, duration, and AI token usage, and manually retry a failed run from the start or from the failed step.
- **Database-backed:** Pipelines are stored in the database (not Project Config), so they can be edited in production even when admin changes are disabled.

## Requirements

- PHP 8.5+
- Craft CMS 6.0.0-beta.6+

## Installation

### Local development

From your Craft project:

```sh
composer config repositories.pipeline path ../craft-pipeline
composer require aodihis/craft-pipeline:@dev
php artisan craft:plugin:install pipeline
```

Once installed, open **Pipeline** in the Craft control panel sidebar to create a workflow, inspect runs, or configure plugin settings.

> **Note:** Scheduled triggers require the Laravel scheduler cron entry to be running on your server.

## Documentation

- [User documentation](docs/user-docs/README.md) (synced with GitBook)
- [Engineering & design docs](docs/README.md)
