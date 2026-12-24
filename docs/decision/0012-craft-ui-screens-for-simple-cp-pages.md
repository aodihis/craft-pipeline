# 0012: Craft UI screens for simple control panel pages

- **Status:** Superseded by [0013](0013-blade-templates-for-server-rendered-cp-pages.md)
- **Date:** 2026-12-23
- **Supersedes:** [0002](0002-vue-inertia-vite-frontend.md)
- **Affects:** `src/Http/Controllers/`, `resources/js/`, `vite.config.ts`, `package.json`, `public/build/`, [rules/frontend.md](../rules/frontend.md), [rules/backend.md](../rules/backend.md), [rules/architecture.md](../rules/architecture.md)

## Context

Decision [0002](0002-vue-inertia-vite-frontend.md) put every control panel page in Vue and Inertia. That fits interactive screens such as the pipeline editor and run log, but adds unnecessary Vue boilerplate for standard tables and settings forms. Craft 6's control panel provides `CpScreenResponse::ui()` with declarative `CraftCms\Cms\Ui` nodes (`Table`, `Field`, controls) that render natively through Craft's built-in `Ui` Inertia page.

## Decision

- Use `CpScreenResponse::ui()` with `CraftCms\Cms\Ui` nodes for standard control panel tables and settings forms (such as the pipelines index and settings screens).
- Keep Vue 3 + Inertia pages registered via `registerPage()` from `@craftcms/cp` and built with Vite for interactive screens that need custom UI (such as the pipeline editor and run log). `vue`, `@inertiajs/vue3`, `@craftcms/cp` and `@craftcms/garnish` remain external.

## Consequences

- Standard list and settings screens get Craft 6's native admin table, header actions, search, sorting, row deletion and form layout with no Vue component or Twig template.
- Less frontend code and fewer frontend tests to maintain.
- Interactive pages still require Node and Vite (see [0007](0007-commit-built-assets.md)) and still depend on `registerPage()`.
