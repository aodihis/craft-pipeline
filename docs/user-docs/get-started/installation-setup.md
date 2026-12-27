# Installation & Setup

## Installing via Composer

From your Craft CMS 6 project root, require the package and install the plugin:

```sh
composer require aodihis/craft-pipeline:^1.0.0-beta.1
php artisan craft:plugin:install pipeline
```

### Local Development (Path Repository)

If you are developing against a local checkout of `craft-pipeline`:

```sh
composer config repositories.pipeline path ../craft-pipeline
composer require aodihis/craft-pipeline:@dev
php artisan craft:plugin:install pipeline
```

## Installing from the Control Panel

After requiring the package with Composer, you can also install it in the Craft control panel:

1. Go to **Settings → Plugins**.
2. Find **Pipeline** and click **Install**.

Once installed, **Pipeline** appears in the control panel sidebar with three sections:

- **Pipelines** (`/admin/pipeline`): create, edit, enable, pause, and run pipelines.
- **Runs** (`/admin/pipeline/runs`): inspect execution history, step outputs, errors, token usage, and retry failed runs.
- **Settings** (`/admin/pipeline/settings`): configure loop-safety limits, timeouts, queue name, run retention, and MCP/AI assistant access.

![Pipelines index in the Craft control panel](../.gitbook/assets/pipeline-list.png)

## Post-Install Checklist

### 1. Ensure the Queue Worker is Running

Triggered pipelines are queued as background jobs after the database transaction commits. Make sure your Craft queue runner is active so triggered runs execute promptly.

### 2. Configure the Scheduler (Optional)

If you plan to use **Schedule** triggers, ensure your server runs the Laravel scheduler every minute:

```cron
* * * * * cd /path/to/your-project && php artisan schedule:run >> /dev/null 2>&1
```

### 3. Configure AI Providers (Optional)

Pipeline uses `laravel/ai` for **AI text** and **AI image** steps. Configure your provider API keys and default models in your Craft/Laravel `config/ai.php` and `.env` file. Pipeline reads available providers and models from `laravel/ai` and never stores provider keys in the database.

### 4. Review Permissions, Limits & MCP Access

By default, only administrators can manage pipelines, view runs, or change plugin settings, and MCP/AI assistant tools are disabled. Review [Permissions](permissions.md), [Configuration](configuration.md), and [MCP & AI Assistant](../pipelines/mcp-and-ai.md) before granting access to non-admin users or enabling MCP tools.
