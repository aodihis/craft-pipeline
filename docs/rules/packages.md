# Packages

- Add a dependency only when it saves real work. Say why in the commit.
- Composer: `craftcms/cms` and `laravel/ai` are the only runtime dependencies. Everything else is `require-dev`.
- npm: all packages are `devDependencies`. The build output is what ships, and `vue` comes from the control panel.
- Don't bundle anything the control panel shares. See [frontend.md](frontend.md).
- Use the control panel's existing libraries before adding a new one.
- `composer.lock` is ignored, and `package-lock.json` is committed.
- `tools/mago-rules/` and `tools/oxlint-rules/` are copied from `aodihis/lint-rules`. Don't edit them here. Copy the updated files over. See [decision 0006](../decision/0006-copy-house-lint-rules.md).
- A change to the supported Craft, PHP or Laravel versions needs a decision in [../decision](../decision/README.md).
