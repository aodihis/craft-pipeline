# 0015: Require Craft CMS `6.0.0-beta.6`

- **Status:** Accepted
- **Date:** 2026-12-25
- **Affects:** `composer.json`, `README.md`, [../design.md](../design.md), [../user-docs/get-started/requirements.md](../user-docs/get-started/requirements.md)

## Context

Decision [0001](0001-target-craft-6-on-laravel.md) set the minimum `craftcms/cms` constraint to `^6.0.0-beta.1`. Craft 6 is actively evolving across beta releases, and the plugin is developed and tested against the latest beta (`6.0.0-beta.6`).

## Decision

Raise the minimum `craftcms/cms` requirement in `composer.json` from `^6.0.0-beta.1` to `^6.0.0-beta.6`.

## Consequences

- Updates only the minimum `craftcms/cms` constraint from [0001](0001-target-craft-6-on-laravel.md); PHP `^8.5` and `laravel/ai` `^1.4` remain unchanged.
- Sites running earlier Craft 6 betas (`beta.1` through `beta.5`) must upgrade to `6.0.0-beta.6` or later before installing or updating the plugin.
