# Pipeline docs

A lightweight workflow automation plugin for Craft CMS 6: a trigger, then an ordered list of steps.

Status: 1.0.0-beta.1. The runner, entry/schedule/manual triggers, loop-safety guards, built-in steps (continue if, loop start/end, transform, find entries, create/update entry, AI text, AI image, HTTP request, send email), custom step registration, control panel editor (with saving, deleting, pausing, and dry run), live-updating run log with manual retries, MCP and AI assistant tools, and plugin settings are built.

| Doc                              | Covers                                                   |
| :------------------------------- | :------------------------------------------------------- |
| [design.md](design.md)           | Scope, triggers, steps, data, storage, execution         |
| [loop-safety.md](loop-safety.md) | How a pipeline is kept from running forever              |
| [security.md](security.md)       | Twig sandbox, agent output, permissions                  |
| [decision/](decision/README.md)  | Engineering decisions, with status and what each affects |
| [product/](product/README.md)    | Product decisions, in the same format                    |
| [rules/](rules/README.md)        | Constraints and how to work in this codebase             |
| [user-docs/](user-docs/README.md) | User-facing documentation (synced with GitBook)         |
