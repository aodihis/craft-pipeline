# Security

## Twig

Twig is the only code typed into the control panel, and it is always sandboxed, using Craft's `renderSandboxedString()`. There is no PHP step. Developers use [custom steps](design.md#custom-steps) instead.

The allowed tags, filters and methods come from Craft's `craft.twig-sandbox` config, which the whole site shares. A site that loosens it also loosens pipelines.

Verified by integration tests: the default policy blocks saving or deleting elements, reading environment variables or Craft config, querying the database, unsafe tags (`include`, `source`), and re-rendering step output or entry data as Twig.

## Agent output

A model can't reliably separate instructions from the content it reads. Text in an entry, such as a front-end submission, can change what the agent does (prompt injection).

- The step's settings decide which fields are written, not the agent.
- Output matches a declared schema (with allowed values and maximum lengths) when a schema is configured. Free-form JSON mode (`outputFormat: 'json'` without a schema) skips schema constraints and should only be used with trusted inputs.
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

## Outbound HTTP and email

- Outbound HTTP requests block loopback, private RFC1918, link-local, and cloud metadata hosts by default (`allowPrivateUrls: false`), disable automatic redirects by default (when `followRedirects` is enabled, each hop is capped at 5, validated against the same SSRF guard, and stripped of `Authorization`, `Cookie`, `Proxy-Authorization`, and auth headers on cross-origin redirects), cap multipart asset uploads at 10 MiB, and cap response bodies at 2 MiB.
- Environment variable references in HTTP URLs are kept isolated from Twig evaluation (neither env→Twig nor Twig→env expansion occurs) and remain symbolic in dry-run outputs and error messages.
- HTML emails (`html: true`) render with Twig HTML autoescaping enabled so interpolated untrusted values are escaped while template markup stays intact.

## Users

- **Allowlisted payload (`UserPayload`):** `data.user` (exposed by `userCreated`, `userSaved` and `findUsers`) serializes only an explicit allowlist of non-sensitive user attributes (`id`, `uid`, `username`, `email`, `name`, `fullName`, `firstName`, `lastName`, `status`, `active`, `pending`, `suspended`, `locked`, `admin`, `affiliatedSiteId`, `groups`, `dateCreated`, `dateUpdated`) plus JSON/Twig-safe custom user field values. Sensitive attributes (`password`, `newPassword`, `currentPassword`, `remember_token`, `unverifiedEmail`, `lastLoginAttemptIp`, `invalidLoginCount`, `lastInvalidLoginDate`, `invalidLoginWindowStart`, `lockoutDate`, `passwordResetRequired`, `lastPasswordChangeDate`, `verificationCode`, `verificationCodeIssuedDate`, and `User::HIDDEN_ATTRIBUTES`) are redacted and never included.
- **Sensitive-attribute stripping in `userSaved` `changedFields`:** `UserChangedFields` strips all sensitive attributes before matching `changedFields` trigger filters or recording `changedFields` in `triggerData`, so password changes, tokens or login/lockout counters cannot trigger rules or leak into run logs.
- **Privilege-escalation and admin-lockout guardrails (`updateUser`):** `UserUpdateSpec` blocks updates to credentials, identity, privileges and login/lockout attributes (`email`, `username`, `password`, `newPassword`, `currentPassword`, `remember_token`, `admin`, `permissions`, `unverifiedEmail`, `lastLoginAttemptIp`, `invalidLoginCount`, `lastInvalidLoginDate`, `invalidLoginWindowStart`, `lockoutDate`, `passwordResetRequired`, `lastPasswordChangeDate`, `lastLoginDate`, `verificationCode`, `verificationCodeIssuedDate`) in both top-level settings and `fields`, and refuses to `suspend` or `deactivate` admin users on both live runs and dry runs.
- **Allowlisted user queries (`findUsers`):** `UserQueryCriteria` allows only standard user filter keys and non-Matrix custom user fields, rejecting arbitrary query methods (such as `can` or `where`) and Matrix fields.

## Cache clearing

- **Curated safe allowlist (`CacheTargets`):** `clearCache` allows only six Craft 6 targets (`template`, `graphql`, `elements`, `transformIndexes`, `compiledTemplates`, `compiledViews`). It explicitly excludes `data` (`Cache::clear()`), because clearing Laravel/Craft's general data cache would wipe `TargetLock` active and debounce cache keys (`pipe:active:*`, `pipe:debounce:*`) and bypass loop-safety guards.
- **Custom tag caps:** Optional Twig-rendered cache `tags` are trimmed, deduplicated, and capped at `50` tags (`CacheTargets::MAX_TAGS`) and `255` characters per tag (`CacheTargets::MAX_TAG_LENGTH`). At least one allowlisted target or valid tag is required.

## Sub-pipelines (`runPipeline`)

- **Target validation (`RunPipelineSpec`):** `runPipeline` resolves the target by numeric ID or UID and requires the target pipeline to exist, be enabled, not paused, and have a matching `manual` trigger (either the explicitly specified `triggerHandle` or the target's first `manual` trigger).
- **Cycle and depth caps:** Direct self-calls (`A → A`), multi-hop `runPipeline` cycles, and hybrid entry/user-write + `runPipeline` cycles are rejected on save by `TriggerConflictGuard`. At runtime (including for dynamic Twig pipeline references), `LoopGuard::allowSubPipeline()` enforces `Chain::$visited` (no revisiting a pipeline already in the chain), `Chain::MAX_DEPTH` (`5`, hard cap `255`), and `CircuitBreaker::withinCaps()`.

## Secrets and logs

- Provider keys stay in the site's `laravel/ai` config. The plugin doesn't store them.
- HTTP headers and auth settings reference environment variables rather than holding secret values; resolved values are not logged, and literal non-env values are redacted in recorded step inputs.
- Run logs contain entry content and may contain personal data, hence pruning.
