# Craft Pipeline docs

A lite, n8n-style automation plugin for Craft CMS 6: a trigger, then an ordered list of steps.

Status: early build. The runner, entry and schedule triggers, loop-safety guards, built-in steps (continue if, loop start/end, transform, find entries, create/update entry, agent, HTTP request, send email), control panel editor (with saving, deleting and dry run), and run log are built; settings saving and custom step registration are not built yet.

| Doc                              | Covers                                                   |
| :------------------------------- | :------------------------------------------------------- |
| [design.md](design.md)           | Scope, triggers, steps, data, storage, execution         |
| [loop-safety.md](loop-safety.md) | How a pipeline is kept from running forever              |
| [security.md](security.md)       | Twig sandbox, agent output, permissions                  |
| [roadmap.md](roadmap.md)         | Build order and open questions                           |
| [decision/](decision/README.md)  | Engineering decisions, with status and what each affects |
| [product/](product/README.md)    | Product decisions, in the same format                    |
| [rules/](rules/README.md)        | Constraints and how to work in this codebase             |
