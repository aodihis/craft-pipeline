# Release Notes for Pipeline

## 1.0.0-beta.1 - 2026-12-27

Initial beta release for Craft CMS 6.

### Added

- Visual flow editor in the Craft control panel for building, reordering, enabling, pausing, resuming, and dry-running pipelines.
- Database-backed pipeline storage so authorized users can manage workflows even when Project Config admin changes are disabled.
- Five trigger types: Entry created, Entry saved, Entry removed, Schedule (one-off, repeat interval, or cron via the Laravel scheduler), and Manual ("Run now").
- Eleven built-in steps:
  - Flow control: `Continue if`, `Loop start`, and `Loop end`.
  - Entries: `Find entries`, `Create entry`, and `Update entry` (drafts by default, with opt-in publishing).
  - AI: `AI text` (freeform, JSON, or structured schema output) and `AI image` (generates and saves assets to a Craft volume), powered by `laravel/ai`.
  - Data and messaging: `Transform` (plain text or parsed JSON via sandboxed Twig), `HTTP request`, and `Send email`.
- Unified node handles with `<handle>.data.*` outputs, sandboxed one-pass Twig rendering, and an **Insert data** helper in the step editor.
- Built-in loop safety guards: active chain tracking, save-time conflict checks, entry cooldown debouncing, SSRF protection, and automatic circuit breakers (hourly run limit, daily AI token cap, and consecutive failure threshold).
- Filterable run log and run detail page with live progress polling, per-step inputs/outputs/durations/token usage, automatic run pruning, and manual retries (from the start or from the failed step).
- Plugin permissions (`Manage pipelines` and `View runs`) and control panel settings, including a configurable queue name for pipeline jobs.
- Opt-in Craft MCP server and Craft AI assistant tools for inspecting, creating, updating, deleting, and dry-running pipelines and reading run history.
- Custom PHP step registration via `Steps::register()`, `CustomStep`, and `StepExecuting` / `StepExecuted` lifecycle events.
