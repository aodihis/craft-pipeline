# Data & Twig Expressions

Step settings in Pipeline accept **sandboxed Twig** strings and expressions, allowing you to pass data from the trigger and earlier steps into later steps.

## Available Variables

Every node (trigger or step) has a unique handle across the pipeline, with node metadata at `<handle>.type` and output payload at `<handle>.data.*`:

| Variable | Description | Example |
| :------- | :---------- | :------ |
| `<trigger_handle>` | Firing trigger metadata (`type`, `time`) and payload (`data.entry` for entry/manual triggers, `data.changedFields` on `entrySaved`, `data.asset` on `assetSaved`, and `data.<key>` for custom triggers) | `{{ entry_saved.data.entry.title }}`, `{{ form_submitted.data.email }}`, `{{ entry_saved.type }}` |
| `<step_handle>` | Earlier step metadata (`type`) and output payload (`data.<key>`, or directly `data` for `Transform` steps) | `{{ ai_text.data.text }}`, `{{ http_request.data.body.id }}`, `{{ transform.data }}` |
| `loop` | Available inside a `Loop start` / `Loop end` block only: `item`, `index`, `count`, `first`, `last` | `{{ loop.item.title }}`, `{{ loop.index }}` |

## Using Insert Data

Fields that accept Twig include an **Insert data** helper in the step drawer. It lists available trigger values, loop variables (when inside a loop), and outputs from earlier steps so you don't have to memorize handle names or output keys.

![Step settings drawer with Twig fields and Insert data helper](../.gitbook/assets/step-drawer.png)

## One-Pass Sandboxed Rendering

- Templates are defined only in the pipeline configuration and rendered **once** per step execution.
- Output produced by a step (including AI responses, HTTP bodies, and entry field values) is treated strictly as **data** and is **never** re-rendered as Twig.
- All rendering uses Craft's Twig sandbox (`renderSandboxedString()`), which blocks element saves/deletes, database queries, environment/config reads, and unsafe tags like `include` or `source`.

See [Security](../safety/security.md) for more details on Twig sandboxing.
