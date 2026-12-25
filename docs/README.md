# Craft Pipeline docs

A lightweight workflow automation plugin for Craft CMS 6: a trigger, then an ordered list of steps.

Status: early build. The runner, entry and schedule triggers, loop-safety guards, built-in steps (continue if, loop start/end, transform, find entries, create/update entry, agent, AI image, HTTP request, send email), custom step registration, control panel editor (with saving, deleting and dry run), run log, and plugin settings are built.

| Doc                              | Covers                                                   |
| :------------------------------- | :------------------------------------------------------- |
| [design.md](design.md)           | Scope, triggers, steps, data, storage, execution         |
| [loop-safety.md](loop-safety.md) | How a pipeline is kept from running forever              |
| [security.md](security.md)       | Twig sandbox, agent output, permissions                  |
| [roadmap.md](roadmap.md)         | Build order and open questions                           |
| [decision/](decision/README.md)  | Engineering decisions, with status and what each affects |
| [product/](product/README.md)    | Product decisions, in the same format                    |
| [rules/](rules/README.md)        | Constraints and how to work in this codebase             |
| [user-docs/](user-docs/README.md) | User-facing documentation (synced with GitBook)         |
