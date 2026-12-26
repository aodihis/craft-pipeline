# Security

## Twig

Twig is the only code typed into the control panel, and it is always sandboxed, using Craft's `renderSandboxedString()`. There is no PHP step. Developers use [custom steps](design.md#custom-steps) instead.

The allowed tags, filters and methods come from Craft's `craft.twig-sandbox` config, which the whole site shares. A site that loosens it also loosens pipelines.

Verified by integration tests: the default policy blocks saving or deleting elements, reading environment variables or Craft config, querying the database, unsafe tags (`include`, `source`), and re-rendering step output or entry data as Twig.

## Agent output

A model can't reliably separate instructions from the content it reads. Text in an entry, such as a front-end submission, can change what the agent does (prompt injection).

- The step's settings decide which fields are written, not the agent.
- Output must match a declared schema, with allowed values and maximum lengths.
- Entry writes default to drafts.
- Agents get no tools in v1.
- Output is data. It is never rendered as Twig.

Auto-publish is safe only when the pipeline's input comes from trusted people.

## Permissions

| Permission | Key | Allows |
| :--------- | :-- | :----- |
| Manage pipelines | `pipeline:managePipelines` | Create, edit, enable, pause, delete, run, dry-run and retry pipelines |
| View runs | `pipeline:viewRuns` | Read the run log and step history |

Both are admin only by default, and plugin settings (`pipeline/settings`) are admin only. Someone who can manage pipelines can change any content the steps reach, and can send content to outside URLs or by email, so it is a highly trusted permission.

## MCP and AI assistant tools

- Disabled by default (`enableMcp: false` in plugin settings).
- Never exposed on Craft's public (unauthenticated) MCP server.
- Enforces Craft's `pipeline:managePipelines` and `pipeline:viewRuns` permissions, plus OAuth `mcp:read` / `mcp:write` scopes over HTTP and approval prompts for write tools in Craft's AI assistant.
- Pipelines created through `pipeline_create` default to disabled (`enabled: false`) so they can be reviewed or dry-run before running live.

## Secrets and logs

- Provider keys stay in the site's `laravel/ai` config. The plugin doesn't store them.
- HTTP headers reference environment variables rather than holding secret values, and resolved values are not logged.
- Run logs contain entry content and may contain personal data, hence pruning.
