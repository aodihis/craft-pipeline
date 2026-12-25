# Requirements

Before installing Craft Pipeline, make sure your environment meets these requirements:

- **PHP** `8.5` or later
- **Craft CMS** `6.0.0-beta.6` or later
- **Laravel AI (`laravel/ai`)** `^1.4` (installed automatically via Composer)

## Server Requirements

- **Queue worker:** Pipelines run asynchronously on Craft's queue after the triggering database transaction commits. Make sure a queue worker is running in production.
- **Laravel scheduler (for scheduled triggers):** If you use [Schedule triggers](../pipelines/triggers.md#schedule), your server must run the Laravel scheduler cron entry (`* * * * * php artisan schedule:run`).
- **AI provider credentials (optional):** Required only if you use [AI text or AI image steps](../steps/ai.md). Provider keys are configured in your site's `laravel/ai` configuration, and Craft Pipeline does not store API keys itself.
- **Mail transport (optional):** Required only if you use [Send email steps](../steps/data-and-messaging.md#send-email). Emails are sent through Laravel's configured mail driver.
