# Data & Twig Expressions

Step settings in Pipeline accept **sandboxed Twig** strings and expressions, allowing you to pass data from the trigger and earlier steps into later steps.

## Available Variables

Every node (trigger or step) has a unique handle across the pipeline and is exposed directly at `<handle>.*`:

| Variable | Description | Example |
| :------- | :---------- | :------ |
| `<trigger_handle>` | Data of the trigger that started the run (`type`, `time`, and `entry` for entry/manual triggers) | `{{ entry_saved.entry.title }}`, `{{ entry_saved.type }}` |
| `<step_handle>` | Output returned by an earlier step, keyed by its handle | `{{ ai_text.text }}`, `{{ http_request.body.id }}` |
| `loop` | Available inside a `Loop start` / `Loop end` block only: `item`, `index`, `count`, `first`, `last` | `{{ loop.item.title }}`, `{{ loop.index }}` |

## Using Insert Data

Fields that accept Twig include an **Insert data** helper in the step drawer. It lists available trigger values, loop variables (when inside a loop), and outputs from earlier steps so you don't have to memorize handle names or output keys.

![Step settings drawer with Twig fields and Insert data helper](../.gitbook/assets/step-drawer.png)

## One-Pass Sandboxed Rendering

- Templates are defined only in the pipeline configuration and rendered **once** per step execution.
- Output produced by a step (including AI responses, HTTP bodies, and entry field values) is treated strictly as **data** and is **never** re-rendered as Twig.
- All rendering uses Craft's Twig sandbox (`renderSandboxedString()`), which blocks element saves/deletes, database queries, environment/config reads, and unsafe tags like `include` or `source`.

See [Security](../safety/security.md) for more details on Twig sandboxing.
