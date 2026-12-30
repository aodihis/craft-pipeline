# Pipeline docs

A lightweight workflow automation plugin for Craft CMS 6: a trigger, then an ordered list of steps.

Status: 1.0.0-beta.2 in progress. The runner, entry/asset/user/schedule/manual triggers (with `changedFields` filtering), cycle-aware loop-safety guards, built-in steps (continue if, loop start/end, delay with same-run waiting/resume, run pipeline, transform, find entries, create/update/delete entry, update asset, find/update user, AI text with multimodal attachments, AI image, HTTP request with headers/redirects/file uploads, send email, clear cache), step-level `runIf`, custom trigger and step registration (with rich field types and save-time validation), control panel editor (with saving, duplicating, JSON export/import, deleting, pausing, live run, and dry run), Entries bulk action, live-updating run log (including `Waiting` status) with manual retries, failure/auto-pause email alerts, Artisan CLI commands, MCP and AI assistant tools, and plugin settings are built.

| Doc                              | Covers                                                   |
| :------------------------------- | :------------------------------------------------------- |
| [design.md](design.md)           | Scope, triggers, steps, data, storage, execution         |
| [loop-safety.md](loop-safety.md) | How a pipeline is kept from running forever              |
| [security.md](security.md)       | Twig sandbox, agent output, permissions                  |
| [decision/](decision/README.md)  | Engineering decisions, with status and what each affects |
| [product/](product/README.md)    | Product decisions, in the same format                    |
| [rules/](rules/README.md)        | Constraints and how to work in this codebase             |
| [user-docs/](user-docs/README.md) | User-facing documentation (synced with GitBook)         |
