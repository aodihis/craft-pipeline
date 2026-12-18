# Tooling

| Task | Command |
| :--- | :--- |
| PHP lint | `composer lint` |
| PHP format | `composer fmt` (check: `composer fmt:check`) |
| Frontend lint | `npm run lint` |
| Frontend format | `npm run fmt` (check: `npm run fmt:check`) |
| Frontend build | `npm run build` |
| Frontend dev server | `npm run dev` |

- Lint and format must pass before a commit. New code gets no new warnings.
- `composer install` may need `--ignore-platform-req=ext-gd` on a machine without `ext-gd`.
- Test in the local `cms 6` project: add this folder as a path repository and require `aodihis/craft-pipeline:@dev`.

## Commits

- The subject says what the commit does. Start it with `(FIX)` for a bug fix.
- Then a `*` bullet for each change, most important first. Each bullet is at most three sentences.
- Present tense. Split the commit if it lists more than five or six unrelated changes.
- Don't commit `vendor/`, `node_modules/`, `composer.lock` or secrets.

## Docs

- Engineering choices go in [../decision](../decision/README.md), product choices in [../product](../product/README.md). Don't edit an Accepted decision to change it. Write a new one that supersedes it.
