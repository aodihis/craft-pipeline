# 0013: Blade templates for server-rendered control panel pages

- **Status:** Accepted
- **Date:** 2026-12-24
- **Supersedes:** [0012](0012-craft-ui-screens-for-simple-cp-pages.md)
- **Affects:** `src/Http/Controllers/`, `resources/views/`, `resources/js/`, `public/build/`, [rules/frontend.md](../rules/frontend.md), [rules/backend.md](../rules/backend.md), [rules/architecture.md](../rules/architecture.md)

## Context

Decision [0012](0012-craft-ui-screens-for-simple-cp-pages.md) used `CpScreenResponse::ui()` for simple tables/settings and Vue + Inertia for interactive screens including the run log. As the run log grew to include multi-field filters (date range, pipeline, status), pagination, an individual run detail view, and manual retry actions, a server-rendered Blade template inside `CpScreenResponse` fits better than a Vue SPA page or `UiTable` alone.

## Decision

- Use `CpScreenResponse::ui()` with `CraftCms\Cms\Ui` nodes (`Table`, `Field`) for control panel tables and settings forms (such as the pipelines index, runs index admin table with a Blade filter bar in `noticeHtml()`, and settings screens).
- Use `CpScreenResponse::contentTemplate()` with Blade templates in `resources/views/` for server-rendered control panel detail screens that need custom layout (such as the individual run detail screen).
- Keep Vue 3 + Inertia pages registered via `registerPage()` from `@craftcms/cp` and built with Vite for rich interactive screens (such as the pipeline editor). `vue`, `@inertiajs/vue3`, `@craftcms/cp` and `@craftcms/garnish` remain external.

## Consequences

- Server-rendered CP screens use Craft 6's native `HasViews` (`resources/views/`) and `CpScreenResponse` shell without adding Vue components or JS build weight.
- Filters and pagination work as standard GET query parameters with bookmarkable URLs.
- No Twig templates are used in the control panel.
