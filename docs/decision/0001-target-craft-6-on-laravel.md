# 0001: Target Craft 6 on Laravel

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** `composer.json`, `src/Plugin.php`, every PHP file, [rules/backend.md](../rules/backend.md)

## Context

Craft 6 is built on Laravel. Plugins extend `CraftCms\Cms\Plugin\Plugin`, use service providers, Laravel queues and routes, and Eloquent. The agent step needs `laravel/ai`, which only fits a Laravel host.

## Decision

The plugin supports Craft 6 only: PHP `^8.5`, `craftcms/cms` `^6.0.0-beta.1`, `laravel/ai` `^1.4`. There is no Craft 5 version.

## Consequences

- Craft 6 is in beta. APIs can change before stable. See the risk in [../roadmap.md](../roadmap.md).
- Laravel's `Pipeline` class has the same name as our concept, so alias imports where both appear.
- The plugin can't be installed on Craft 5 sites.
