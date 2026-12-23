# 0002: Vue, Inertia and Vite for the control panel

- **Status:** Superseded by [0012](0012-craft-ui-screens-for-simple-cp-pages.md)
- **Date:** 2026-12-19
- **Affects:** `resources/js/`, `vite.config.ts`, `package.json`, `routes/cp.php`, `src/Http/Controllers/`, `public/build/`, [rules/frontend.md](../rules/frontend.md)

## Context

The pipeline editor is complex: an ordered step list with per-step settings, reordering and run logs. Twig and plain JavaScript would not hold up. The Craft 6 control panel is already an Inertia app on `@inertiajs/vue3`, and plugins load assets through a Vite config on the plugin class.

## Decision

Control panel pages are Vue 3 components, rendered with Inertia from a controller and registered with `registerPage()` from `@craftcms/cp`. Vite builds them. `vue`, `@inertiajs/vue3`, `@craftcms/cp` and `@craftcms/garnish` are external, so the plugin uses the control panel's own copies.

## Consequences

- The plugin needs Node and a build step. See [0007](0007-commit-built-assets.md).
- Pages get the control panel layout, theme and shared props.
- We depend on `registerPage()` and the shared module names, which are not documented and may change during the beta.
- No Twig templates for the control panel.
