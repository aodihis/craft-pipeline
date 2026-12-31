# Data & Twig Expressions

Step settings in Pipeline accept **sandboxed Twig** strings and expressions, allowing you to pass data from the trigger and earlier steps into later steps.

## Available Variables

Every node (trigger or step) has a unique handle across the pipeline, with node metadata at `<handle>.type` and output payload at `<handle>.data.*`:

| Variable | Description | Example |
| :------- | :---------- | :------ |
| `<trigger_handle>` | Firing trigger metadata (`type`, `time`) and payload (`data.entry` for entry/manual triggers, `data.changedFields` on `entrySaved` and `userSaved`, `data.asset` on `assetSaved`, sanitized `data.user` on `userCreated` and `userSaved`, and `data.<key>` for `Run pipeline` inputs on manual triggers and custom triggers) | `{{ entry_saved.data.entry.title }}`, `{{ user_saved.data.user.fullName }}`, `{{ manual.data.reason }}`, `{{ entry_saved.type }}` |
| `<step_handle>` | Earlier step metadata (`type`) and output payload (`data.<key>`, or directly `data` for `Transform` steps) | `{{ ai_text.data.text }}`, `{{ run_pipeline.data.runId }}`, `{{ delay.data.resumeAt }}`, `{{ clear_cache.data.targets }}`, `{{ transform.data }}` |
| `loop` | Available inside a `Loop start` / `Loop end` block only: `item`, `index`, `count`, `first`, `last` | `{{ loop.item.title }}`, `{{ loop.index }}` |

## Using Insert Data

Fields that accept Twig include an **Insert data** helper in the step drawer. It lists available trigger values, loop variables (when inside a loop), and outputs from earlier steps so you don't have to memorize handle names or output keys.

![Step settings drawer with Twig fields and Insert data helper](../.gitbook/assets/step-drawer.png)

## User Data & Step Outputs

User triggers and user steps expose a sanitized user object (with passwords, tokens, and login/lockout metadata stripped):

| Expression | Description |
| :--------- | :---------- |
| `{{ user_created.data.user.* }}` | Created user payload: `id`, `uid`, `username`, `email`, `name`, `fullName`, `firstName`, `lastName`, `status`, `active`, `pending`, `suspended`, `locked`, `admin`, `affiliatedSiteId`, `groups` (`id`, `handle`, `name`), `dateCreated`, `dateUpdated`, plus custom user field handles |
| `{{ user_saved.data.user.* }}` | Saved user payload with the same allowlisted fields and custom user fields |
| `{{ user_saved.data.changedFields }}` | List of non-sensitive user attribute and custom field handles that changed on save |
| `{{ find_users.data.* }}` | `find_users.data.users` (list of sanitized user payloads), `find_users.data.ids` (matched user IDs), and `find_users.data.count` (number of matched users) |
| `{{ update_user.data.* }}` | `update_user.data.userId`, `username`, `email`, `fullName`, `status`, and `groups` (`id`, `handle`, `name`); dry runs also include `dryRun` and `fields` |

## One-Pass Sandboxed Rendering

- Templates are defined only in the pipeline configuration and rendered **once** per step execution.
- Output produced by a step (including AI responses, HTTP bodies, and entry field values) is treated strictly as **data** and is **never** re-rendered as Twig.
- All rendering uses Craft's Twig sandbox (`renderSandboxedString()`), which blocks element saves/deletes, database queries, environment/config reads, and unsafe tags like `include` or `source`.

See [Security](../safety/security.md) for more details on Twig sandboxing.
