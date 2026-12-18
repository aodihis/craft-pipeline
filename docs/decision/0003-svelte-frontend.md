# 0003: Svelte for the control panel

- **Status:** Rejected
- **Date:** 2026-12-19
- **Affects:** `resources/js/`, `vite.config.ts`

## Context

Svelte was considered as an alternative to Vue for the editor.

## Decision

Rejected. A Svelte bundle would run beside the control panel's Inertia app, not inside it. It would lose the shared props, theme and navigation, and would add a second framework to load.

## Consequences

- If a part of the UI needs something Vue can't do, raise it as a new decision.
- See [0002](0002-vue-inertia-vite-frontend.md).
