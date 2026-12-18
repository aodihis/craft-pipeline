# Pipeline

A lite, n8n-style automation plugin for Craft CMS 6: a trigger, then an ordered list of steps. See [docs](docs/README.md).

## Requirements

- PHP 8.5+
- Craft CMS 6.0.0-beta.1+

## Local installation

From your Craft project:

```sh
composer config repositories.pipeline path ../craft-pipeline
composer require aodihis/craft-pipeline:@dev
php artisan craft:plugin:install pipeline
```
