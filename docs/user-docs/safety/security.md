# Security

## Sandboxed Twig

Twig is the only expression language available in the control panel, and there is no arbitrary PHP step. Every Twig expression and template is rendered through Craft's sandbox (`renderSandboxedString()`).

Craft's default `craft.twig-sandbox` policy blocks:

- Saving or deleting elements
- Reading environment variables or Craft config values
- Querying the database directly
- Unsafe tags such as `include` and `source`
- Re-rendering step outputs or entry field values as Twig

> **Note:** `craft.twig-sandbox` is shared site-wide. Loosening it in your Craft config also loosens what pipeline Twig expressions can access.

## AI Output & Prompt Injection

Language models cannot reliably separate instructions from untrusted content (such as front-end entry submissions). Craft Pipeline mitigates prompt injection by design:

- **Fixed target fields:** The step configuration determines which entry fields are written, not the AI model.
- **Schema validation:** Structured AI outputs are validated against declared field types, allowed values, and max lengths before being returned.
- **Drafts by default:** `Create entry` and `Update entry` save drafts unless **Publish** is explicitly enabled.
- **No model tools:** AI text steps do not expose executable tools to the model.
- **Data only:** AI output is never rendered as Twig.

> **Recommendation:** Enable **Publish** on entry-write steps only when the pipeline's input comes strictly from trusted editors.

## Secrets & Logs

- **AI provider keys** stay in your application's `laravel/ai` configuration. Craft Pipeline never stores them.
- **HTTP request headers** can reference environment variables. Resolved header values are never written to run logs.
- **Run log retention:** Because run logs record step inputs and outputs (which may include entry content or personal data), configure `pruneDays` in [Plugin Settings](../get-started/configuration.md) appropriately.

## Permissions

Both `pipeline:managePipelines` and `pipeline:viewRuns` are admin-only by default, and plugin settings are restricted to administrators. See [Permissions](../get-started/permissions.md).
