# 0007: Commit built frontend assets

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** `public/build/`, `.gitignore`, `package.json`, release process

## Context

Craft publishes a plugin's Vite output from `public/build/` into the site. Sites that install the plugin with Composer don't have Node or a build step.

## Decision

`public/build/` is committed. `public/hot` and `node_modules/` are not.

## Consequences

- Run `npm run build` and commit the result with any change to `resources/js/`.
- Build output shows up in diffs. Review the source, not the bundle.
