# 0010: Pest, Vitest and Playwright with a 90% coverage floor

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** `tests/`, `phpunit.xml`, `vitest.config.ts`, `playwright.config.ts`, `vite.e2e.config.ts`, `composer.json`, `package.json`

## Context

Craft 6 ships `PluginTestCase`, built on Orchestra Testbench and Pest, which installs a plugin into an in-memory app. The control panel page is a Vue component loaded by Craft, so a real end-to-end run needs a Craft site with a logged-in user.

## Decision

- PHP: Pest on `PluginTestCase`. Unit tests need no app. Integration tests use the app and SQLite.
- Frontend: Vitest with Vue Test Utils for unit and integration tests.
- End-to-end: Playwright against a Vite harness that mounts the registered pages with props from the URL. `@craftcms/cp` is replaced by a stub.
- Coverage must stay at or above 90% for `src/` and `resources/js/`.

## Consequences

- End-to-end tests prove the page renders in a real browser. They don't prove the Craft shell, login or Inertia round trip. Add a test against a real Craft site when pages start posting data.
- PHP coverage needs pcov or Xdebug installed. Without one, `composer test:coverage` cannot run.
- Stubs must follow the real `@craftcms/cp` API. Change the stub when the API changes.
