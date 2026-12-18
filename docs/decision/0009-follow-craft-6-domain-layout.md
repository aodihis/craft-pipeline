# 0009: Follow the Craft 6 domain layout

- **Status:** Accepted
- **Date:** 2026-12-19
- **Affects:** everything under `src/`, `database/migrations/`, `routes/`, [rules/architecture.md](../rules/architecture.md), [rules/backend.md](../rules/backend.md)

## Context

Craft 6 core is organised by domain. Each one has `Models/` (Eloquent, extending `BaseModel`), a service class registered with a container attribute, `Enums`, `Events`, `Exceptions` and single-action controllers. Plugins add an `Install` migration under `database/migrations/`. New code should look familiar to anyone who knows core.

## Decision

- **Models** extend `CraftCms\Cms\Shared\BaseModel` and use `HasUid`. They hold relations and casts, not business logic.
- **Services** are `final` classes in `Services/`, marked `#[Singleton]` or `#[Scoped]`, and injected through the constructor. Controllers and jobs call services.
- **Contracts** are interfaces in `Contracts/`. The only one is `Step`, because steps are the extension point. Nothing else gets an interface until a second implementation exists.
- **Enums** in `Enums/` replace string constants.
- **Data** holds plain objects passed between layers, such as `RunContext`.
- **Jobs** extend `CraftCms\Cms\Queue\Job` and only call a service.
- **Table names** are constants in `Database/Table.php`, and columns use Craft's camelCase with `dateCreated`, `dateUpdated` and `uid`.
- **Migrations:** one `database/migrations/Install.php`. Later changes are separate migration files.

## Consequences

- A step type is a class implementing `Step`, registered with the `Steps` service. The runner never changes for a new step.
- Services have no static state. See [rules/backend.md](../rules/backend.md).
- Core is in beta, so base class names such as `BaseModel` may change.
