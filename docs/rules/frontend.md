# Frontend

- Use Vue 3 + Inertia only for interactive screens (such as the editor and run log). Standard tables and settings forms use Craft 6's `CpScreenResponse::ui()` in PHP. See [decision 0012](../decision/0012-craft-ui-screens-for-simple-cp-pages.md).
- Vue 3 single-file components with `<script setup lang="ts">`. TypeScript, not JavaScript.
- A page is a component in `resources/js/pages/`, registered in the entry file with `registerPage('pipeline/<Name>', Component)`. The name matches the controller's `Inertia::render()` call.
- Page data comes from controller props. Declare them with `defineProps`.
- `vue`, `@inertiajs/vue3`, `@craftcms/cp` and `@craftcms/garnish` are external. Import them. Never bundle a second copy. Add the specifier to `rollupOptions.external` for any new shared module.
- Prefer what the control panel provides over new UI libraries or CSS. Add a package only after reading [packages.md](packages.md).
- No Twig, jQuery or inline scripts.
- Same style rules as the backend: short JSDoc, no line comments, no variable comments, no module-level mutable state, no chained type assertions, no `any` without a reason. Use `import type` for types.
- Run `npm run lint`, `npm run fmt:check` and `npm run build` before you commit. Commit `public/build/`. See [decision 0007](../decision/0007-commit-built-assets.md).
