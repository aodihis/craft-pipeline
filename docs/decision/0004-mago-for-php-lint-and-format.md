# 0004: Mago for PHP lint and format

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** `mago.toml`, `composer.json` scripts `lint`, `fmt`, `fmt:check`, `src/`, [rules/backend.md](../rules/backend.md)

## Context

The team's other plugins use Mago. It runs as one binary for both linting and formatting, and supports extensions for custom rules.

## Decision

Mago lints and formats PHP, and only `src/` is checked. The linter runs with `--minimum-fail-level note`. The `aodihis` extension adds the house rules.

## Consequences

- `strict-types` is enforced.
- The copied rule code under `tools/mago-rules/` is not linted. See [0006](0006-copy-house-lint-rules.md).
- `composer install` needs `ext-gd` through `craftcms/cms`. Install the extension, or pass `--ignore-platform-req=ext-gd` for tooling only.
