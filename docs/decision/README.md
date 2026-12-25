# Engineering decisions

One file per decision, named `NNNN-meaningful-name.md`. Never renumber. To change a decision, write a new one and mark the old one Superseded.

| Status     | Meaning                                                      |
| :--------- | :----------------------------------------------------------- |
| Accepted   | In force.                                                    |
| Rejected   | Considered and turned down. Kept so it isn't proposed again. |
| Deprecated | Was in force, no longer applies, and nothing replaces it.    |
| Superseded | Replaced by a newer decision, named in the file.             |

Each file has a status, a date, **Affects** (what in the codebase it touches), the context, the decision and its consequences.

Product decisions live in [../product](../product/README.md). Constraints for working in the code live in [../rules](../rules/README.md).

| #                                             | Decision                                              | Status   |
| :-------------------------------------------- | :---------------------------------------------------- | :------- |
| [0001](0001-target-craft-6-on-laravel.md)     | Target Craft 6 on Laravel                             | Accepted |
| [0002](0002-vue-inertia-vite-frontend.md)     | Vue, Inertia and Vite for the control panel           | Superseded |
| [0003](0003-svelte-frontend.md)               | Svelte for the control panel                          | Rejected |
| [0004](0004-mago-for-php-lint-and-format.md)  | Mago for PHP lint and format                          | Accepted |
| [0005](0005-oxlint-and-oxfmt-for-frontend.md) | oxlint and oxfmt for TypeScript and Vue               | Accepted |
| [0006](0006-copy-house-lint-rules.md)         | Copy the house lint rules into the repo               | Accepted |
| [0007](0007-commit-built-assets.md)           | Commit built frontend assets                          | Accepted |
| [0008](0008-pipelines-stored-in-database.md)  | Store pipelines in the database                       | Accepted |
| [0009](0009-follow-craft-6-domain-layout.md)  | Follow the Craft 6 domain layout                      | Accepted |
| [0010](0010-test-stack.md)                    | Pest, Vitest and Playwright with a 90% coverage floor | Accepted |
| [0011](0011-triggers-in-own-table.md)         | Triggers in their own table, schedule ticks claimed atomically | Accepted |
| [0012](0012-craft-ui-screens-for-simple-cp-pages.md) | Craft UI screens for simple control panel pages | Superseded |
| [0013](0013-blade-templates-for-server-rendered-cp-pages.md) | Blade templates for server-rendered control panel pages | Accepted |
| [0014](0014-use-pipe-prefix.md) | Use `pipe` as the plugin prefix | Accepted |
| [0015](0015-require-craft-6-beta-6.md) | Require Craft CMS `6.0.0-beta.6` | Accepted |
