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

Language models cannot reliably separate instructions from untrusted content (such as front-end entry submissions). Pipeline mitigates prompt injection by design:

- **Fixed target fields:** The step configuration determines which entry fields are written, not the AI model.
- **Schema validation:** Structured AI outputs are validated against declared field types, allowed values, and max lengths before being returned.
- **Drafts by default:** `Create entry` and `Update entry` save drafts unless **Publish** is explicitly enabled.
- **No model tools:** AI text steps do not expose executable tools to the model.
- **Data only:** AI output is never rendered as Twig.

> **Recommendation:** Enable **Publish** on entry-write steps only when the pipeline's input comes strictly from trusted editors.

## Outbound HTTP & Email

- **SSRF protection:** `HTTP request` steps block loopback, private network, link-local, and cloud metadata addresses by default, disable redirects unless `followRedirects` is enabled (which caps hops at 5, validates every hop against the same SSRF guard, and strips `Authorization`, `Cookie`, and auth headers on cross-origin redirects), cap multipart uploads at 10 MiB, and enforce a 2 MiB response size cap. Enable **Allow private network URLs** (`allowPrivateUrls`) only when local or internal hosts are intentionally required.
- **HTML email autoescaping:** When `Send email` uses HTML mode, interpolated Twig values are automatically HTML-escaped while literal HTML tags in the template remain intact.

## Users

- **Allowlisted user payloads:** User triggers (`User created`, `User saved`) and `Find users` expose only an explicit allowlist of non-sensitive user attributes and custom fields. Passwords, `remember_token`, `unverifiedEmail`, `lastLoginAttemptIp`, login/lockout counters, and verification codes are never exposed.
- **Sensitive-attribute stripping:** `User saved` strips all sensitive attributes before checking `changedFields` filters or storing `changedFields` in run logs.
- **Privilege & admin guardrails:** `Update user` blocks updates to credentials, identity, and privileges (`email`, `username`, `password`, `admin`, `permissions`, and login/lockout fields), and refuses to suspend or deactivate admin users on both live runs and dry runs.

## Cache Clearing

- **Curated safe allowlist:** [Clear cache](../steps/system.md#clear-cache) only allows six Craft 6 targets (`template`, `graphql`, `elements`, `transformIndexes`, `compiledTemplates`, `compiledViews`). It explicitly excludes Craft's general `data` cache (`Cache::clear()`), because clearing the general data cache would wipe Pipeline's cache-backed `TargetLock` active and debounce keys and weaken loop safety.
- **Tag limits:** Optional Twig-rendered custom cache tags are trimmed, deduplicated, and capped at **50 tags** per step and **255 characters** per tag.

## Sub-Pipelines (`Run pipeline`)

- **Target validation:** [Run pipeline](../steps/flow-control.md#run-pipeline) verifies that the target pipeline exists, is enabled, is not paused, and has a matching `Manual` trigger before queueing a child run.
- **Cycle and depth caps:** Save-time conflict checks reject self-calls, multi-hop `Run pipeline` cycles, and hybrid write + `Run pipeline` cycles; at runtime, `LoopGuard` enforces visited-pipeline cycle detection, a maximum chain depth of **`5`**, and the target pipeline's circuit-breaker run and token caps.

## Secrets & Logs

- **AI provider keys** stay in your application's `laravel/ai` configuration. Pipeline never stores them.
- **HTTP request headers and auth** should reference environment variables (`$MY_API_KEY`). Resolved environment values are never written to run logs, and literal auth/header secrets are redacted in recorded step inputs.
- **Run log retention:** Because run logs record step inputs and outputs (which may include entry content or personal data), configure `pruneDays` in [Plugin Settings](../get-started/configuration.md) appropriately.

## Permissions

Both `pipeline:managePipelines` and `pipeline:viewRuns` are admin-only by default, and plugin settings are restricted to administrators. See [Permissions](../get-started/permissions.md).
