# 0006: Copy the house lint rules into the repo

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** `tools/mago-rules/`, `tools/oxlint-rules/`, `mago.toml`, `.oxlintrc.json`, [rules/packages.md](../rules/packages.md)

## Context

The rules live in `aodihis/lint-rules`. Composer can't install a package from a subfolder of a VCS repository, and the TypeScript rules are not published as a package.

## Decision

Copy the rules into `tools/mago-rules/` (PHP) and `tools/oxlint-rules/` (TypeScript). Their tests are not copied.

## Consequences

- Rule updates are manual. Copy the new files over, and keep local edits out of these folders.
- The two folders are excluded from linting and formatting.
- If the rules become installable packages, supersede this decision.
