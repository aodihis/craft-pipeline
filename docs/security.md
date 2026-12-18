# Security

## Twig

Twig is the only code typed into the control panel, and it is always sandboxed, using Craft's `renderSandboxedString()`. There is no PHP step. Developers use [custom steps](design.md#custom-steps) instead.

The allowed tags, filters and methods come from Craft's `craft.twig-sandbox` config, which the whole site shares. A site that loosens it also loosens pipelines.

To verify before release: the default policy doesn't let a template save or delete elements, read environment variables or reach the database.

## Agent output

A model can't reliably separate instructions from the content it reads. Text in an entry, such as a front-end submission, can change what the agent does (prompt injection).

- The step's settings decide which fields are written, not the agent.
- Output must match a declared schema, with allowed values and maximum lengths.
- Entry writes default to drafts.
- Agents get no tools in v1.
- Output is data. It is never rendered as Twig.

Auto-publish is safe only when the pipeline's input comes from trusted people.

## Permissions

| Permission       | Allows                       |
| :--------------- | :--------------------------- |
| Manage pipelines | Create, edit, enable and run |
| View runs        | Read the run log             |

Both are admin only by default. Someone who can manage pipelines can change any content the steps reach, and can send content to outside URLs or by email, so it is a highly trusted permission.

## Secrets and logs

- Provider keys stay in the site's `laravel/ai` config. The plugin doesn't store them.
- HTTP headers reference environment variables rather than holding secret values, and resolved values are not logged.
- Run logs contain entry content and may contain personal data, hence pruning.
