# Tooling

| Task                | Command                                      |
| :------------------ | :------------------------------------------- |
| PHP lint            | `composer lint`                              |
| PHP format          | `composer fmt` (check: `composer fmt:check`) |
| Frontend lint       | `npm run lint`                               |
| Frontend format     | `npm run fmt` (check: `npm run fmt:check`)   |
| Frontend build      | `npm run build`                              |
| Frontend dev server | `npm run dev`                                |

- Lint and format must pass before a commit. New code gets no new warnings.
- Pull requests to `main` run [`.github/workflows/ci.yml`](../../.github/workflows/ci.yml) (`PHP`, `Frontend`, and `E2E` jobs covering validation, lint, format check, test coverage, production build, and Playwright harness tests).
- `composer install` may need `--ignore-platform-req=ext-gd` on a machine without `ext-gd`.
- Test in the local `cms 6` project: add this folder as a path repository and require `aodihis/craft-pipeline:@dev`.

## Tests

- PHP: Pest on Craft's `PluginTestCase`. `tests/Unit/` needs no app. `tests/Integration/` boots Craft with the plugin installed on in-memory SQLite.
- Frontend: Vitest and Vue Test Utils in `tests/js/unit/` and `tests/js/integration/`. `@craftcms/cp` is replaced by `tests/js/stubs/cp.ts`.
- End-to-end (harness): Playwright in `tests/e2e/` (`npm run test:e2e`). It drives a small Vite harness that mounts the registered pages, not a running Craft site. See [decision 0010](../decision/0010-test-stack.md).
- End-to-end (full-stack Craft): Playwright in `tests/e2e-craft/` (`npm run test:e2e:craft`, excluded from normal `test:e2e`). Configured per user in `.env.e2e` (copied from `.env.e2e.example`, with flags for CKEditor, local dummy HTTP/AI server host, `CRAFT_E2E_AI_MODE=dummy|real`, and Mailpit or Mailtrap email checks); run `npm run test:e2e:craft:setup` to generate `.env.e2e` and import the default section, entry type, asset volume, seed entry, and native fields from `tests/e2e-craft/fixtures/craft-schema.json`, or point `.env.e2e` at your own handles.
- Coverage is at least 90% for PHP (`src/`) and the frontend (`resources/js/`). New code ships with tests.
- Write tests per the `unit-testing` and `test-audit` skills.

## Commits

- The subject says what the commit does. Start it with `(FIX)` for a bug fix.
- Then a `*` bullet for each change, most important first. Each bullet is at most three sentences.
- Present tense. Split the commit if it lists more than five or six unrelated changes.
- Don't commit `vendor/`, `node_modules/`, `composer.lock` or secrets.

## Docs

- Engineering choices go in [../decision](../decision/README.md), product choices in [../product](../product/README.md). Don't edit an Accepted decision to change it. Write a new one that supersedes it.
