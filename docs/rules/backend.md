# Backend

- Every PHP file starts with `declare(strict_types=1);`.
- Target PHP 8.5 and Craft 6 only. Use Laravel and Craft 6 APIs. No Yii or Craft 5 patterns.
- The plugin class extends `CraftCms\Cms\Plugin\Plugin`. Settings go in the plugin's settings class, routes in `routes/cp.php`.
- Models extend `BaseModel` and use `HasUid`. Services are `final`, marked `#[Singleton]` or `#[Scoped]`, and injected by constructor. Jobs extend Craft's `Queue\Job` and call a service.
- Table names come from `Database\Table` and start with `pline_`. Columns are camelCase, with `dateCreated`, `dateUpdated` and `uid`.
- Controllers are single-action and `final`: `__invoke()` returns a `CpScreenResponse`, Inertia, redirect, or JSON response. Keep logic out of them.
- Alias Laravel's `Pipeline` where it meets ours.
- Entry writes save drafts unless the step says to publish. Author is optional on create steps; when omitted, no author is set. See [product 0003](../product/0003-entry-writes-save-drafts.md).
- Twig is rendered only from the pipeline definition, once, in the sandbox. Never render step output as a template. See [../security.md](../security.md).
- Docblocks are short: 50 words, 15 for a class or type. No line comments and no comments on variables. Describe code with a docblock or by naming it well.
- No global or static mutable state.
- Put a blank line between logical groups, and before `return` and control structures.
- Check with `composer lint` and `composer fmt:check`.
