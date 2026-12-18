# 0005: oxlint and oxfmt for TypeScript and Vue

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** `.oxlintrc.json`, `.oxfmtrc.json`, `package.json` scripts `lint`, `fmt`, `fmt:check`, `resources/js/`, [rules/frontend.md](../rules/frontend.md)

## Context

The frontend needs a linter and a formatter. oxlint supports JS plugins, so the house rules can run in it, and it reads `<script>` blocks in `.vue` files.

## Decision

oxlint lints and oxfmt formats `resources/js/`. oxlint uses the `typescript`, `vue`, `unicorn`, `oxc` and `import` plugins. It does not use the `react` plugin from the shared base config.

## Consequences

- `public/build`, `tools`, `vendor` and `node_modules` are excluded.
- `npm run build` does not type-check. `vue-tsc` is not set up.
