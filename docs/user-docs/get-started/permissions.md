# Permissions

Pipeline registers two user permissions. Both are **admin-only by default**.

| Permission | Handle | What it allows |
| :--------- | :----- | :------------- |
| **Manage pipelines** | `pipeline:managePipelines` | Create, edit, enable, pause, resume, delete, run, dry-run, and retry pipelines |
| **View runs** | `pipeline:viewRuns` | View the run log index and individual run step history |

## Plugin Settings

Access to **Pipeline → Settings** (`/admin/pipeline/settings`) is always restricted to administrators.

## MCP and AI Assistant Tools

When **Enable MCP and AI assistant tools** is enabled in plugin settings, Craft's authenticated MCP server and AI assistant enforce the same two permissions:

- `pipeline:managePipelines` grants access to pipeline schema, list, get, create, update, delete, and dry-run tools.
- `pipeline:viewRuns` grants access to run query and run detail tools.

## Security Considerations

Grant **Manage pipelines** only to highly trusted users:

- A user who can manage pipelines can read and write entries across any section or site their steps target.
- They can send entry data to external URLs using `HTTP request` steps or via email using `Send email` steps.
- They can invoke configured AI models using `AI text` and `AI image` steps.

See [Security](../safety/security.md) for details on Twig sandboxing, prompt injection protections, and secret handling.
