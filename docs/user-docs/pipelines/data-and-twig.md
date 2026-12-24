# Data & Twig Expressions

Step settings in Craft Pipeline accept **sandboxed Twig** strings and expressions, allowing you to pass data from the trigger and earlier steps into later steps.

## Available Variables

Every Twig field is rendered against the current run context:

| Variable | Description | Example |
| :------- | :---------- | :------ |
| `entry` | The triggering Craft entry (or target entry for manual runs), if any | `{{ entry.title }}`, `{{ entry.id }}`, `{{ entry.url }}` |
| `trigger` | Metadata about what started the run (`trigger.type`, `trigger.time`) | `{{ trigger.type }}` |
| `steps.<handle>` | Output returned by an earlier step, keyed by its handle | `{{ steps.ai_text.text }}`, `{{ steps.http_request.body.id }}` |
| `loop` | Available inside a `Loop start` / `Loop end` block only: `item`, `index`, `count`, `first`, `last` | `{{ loop.item.title }}`, `{{ loop.index }}` |

## Using Insert Data

Fields that accept Twig include an **Insert data** helper in the step drawer. It lists available trigger values, loop variables (when inside a loop), and outputs from earlier steps—so you don't have to memorize handle names or output keys.

![Step settings drawer with Twig fields and Insert data helper](../.gitbook/assets/step-drawer.png)

## One-Pass Sandboxed Rendering

- Templates are defined only in the pipeline configuration and rendered **once** per step execution.
- Output produced by a step (including AI responses, HTTP bodies, and entry field values) is treated strictly as **data** and is **never** re-rendered as Twig.
- All rendering uses Craft's Twig sandbox (`renderSandboxedString()`), which blocks element saves/deletes, database queries, environment/config reads, and unsafe tags like `include` or `source`.

See [Security](../safety/security.md) for more details on Twig sandboxing.
