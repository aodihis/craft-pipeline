# Custom Steps

Developers can extend Pipeline with custom PHP steps from any Craft plugin or Laravel service provider. Custom steps appear in the control panel's step picker, render their own settings form in the side drawer, and expose their outputs to later steps' **Insert data** helper.

## Implementing a Custom Step

Extend `aodihis\craftpipeline\Steps\CustomStep` (which implements `aodihis\craftpipeline\Contracts\Step`):

```php
<?php

declare(strict_types=1);

namespace myplugin\steps;

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\Twig;
use aodihis\craftpipeline\Steps\CustomStep;

final class SlugifyStep extends CustomStep
{
    public function __construct(
        private readonly Twig $twig,
    ) {}

    public static function type(): string
    {
        return 'myPluginSlugify';
    }

    public static function label(): string
    {
        return 'Slugify text';
    }

    public static function about(): string
    {
        return 'Converts a rendered Twig string into a URL-friendly slug.';
    }

    public static function group(): string
    {
        return 'Custom';
    }

    public static function icon(): string
    {
        return 'puzzle-piece';
    }

    public static function fields(): array
    {
        return [
            [
                'key' => 'text',
                'label' => 'Text',
                'editor' => 'template',
                'help' => 'Supports Twig, e.g. {{ entry_saved.data.entry.title }}',
            ],
        ];
    }

    public static function outputs(): array
    {
        return ['slug'];
    }

    public function run(RunContext $context, array $settings): array
    {
        $text = $this->twig->render((string) ($settings['text'] ?? ''), $context);

        return [
            'slug' => str($text)->slug()->toString(),
        ];
    }
}
```

> **Tip:** Steps are resolved through Laravel's service container (`app($class)`), so you can type-hint Craft/Laravel services (including `aodihis\craftpipeline\Services\Twig`) directly in `__construct()`.

## Registering Your Step

Register one or more step classes with `aodihis\craftpipeline\Services\Steps` inside your plugin or service provider's `boot()` method:

```php
use aodihis\craftpipeline\Services\Steps;
use myplugin\steps\SlugifyStep;

app(Steps::class)->register(SlugifyStep::class);
```

## Field Definition Options

Each entry returned by `CustomStep::fields()` supports:

| Key | Type | Description |
| :-- | :--- | :---------- |
| `key` | `string` *(required)* | Setting key stored in the pipeline and passed to `run($context, $settings)` |
| `label` | `string` *(required)* | Field label shown in the editor drawer |
| `type` | `'text' \| 'textarea' \| 'number' \| 'select' \| 'checkbox'` | Control rendered in the editor (defaults to `'text'`). `'checkbox'` renders a Craft lightswitch storing a boolean |
| `options` | `list<array{value: string, label: string}>` | Select choices when `type` is `'select'` (or whenever `options` is provided) |
| `optional` | `bool` | Marks the field as optional (default: required; `'checkbox'` fields are never treated as missing) |
| `plain` | `bool` | Renders as a plain input without Twig insertion helpers |
| `editor` | `'expression' \| 'template'` | Opens the Twig expression or template editor helper |
| `help` | `string` | Helper text displayed below the field |

## Save-Time Validation

Override `validateSettings(array $settings): ?string` on your `CustomStep` subclass to reject invalid step settings whenever a pipeline is saved (from the control panel, MCP, or JSON import). Return an error message to fail validation on that step, or `null` when valid:

```php
public static function validateSettings(array $settings): ?string
{
    $retries = $settings['maxRetries'] ?? null;

    if ($retries !== null && (!is_numeric($retries) || (int) $retries < 0 || (int) $retries > 5)) {
        return 'Max retries must be between 0 and 5.';
    }

    return null;
}
```

## Working with `RunContext`

Your `run(RunContext $context, array $settings): array` method receives the current `RunContext`:

- `$context->entry`: the triggering Craft `Entry` (or `null`)
- `$context->entryId`: the triggering entry ID (or `null`)
- `$context->trigger`: `TriggerType` enum for built-in triggers, or a `string` type for custom triggers (use `$context->triggerType()` to always get a string)
- `$context->triggerData`: hydrated trigger payload array (such as `changedFields`, `asset`, or custom trigger keys)
- `$context->triggeredAt`: `DateTimeInterface` (or `null`)
- `$context->dryRun`: `true` during a [Dry Run](../pipelines/dry-run.md). **Always check this before performing external writes, HTTP calls, or emails.**
- `$context->outputs()`: array of earlier steps' outputs keyed by handle
- `$context->loop`: current loop metadata (`item`, `index`, `count`, `first`, `last`) when inside a loop, otherwise `null`
- `$context->stop()`: cleanly stops the rest of the pipeline (or skips the current loop iteration)
- `$context->recordTokens(int $tokens)`: records AI token usage against the run step and daily token cap

## Step Execution Events & Lifecycle Hooks

Before and after every step runs, Pipeline dispatches standard Craft 6 / Laravel events:

- `aodihis\craftpipeline\Events\StepExecuting`: dispatched before `run()`. Uses Craft's `ValidatableEvent` (`$event->isValid`). Listeners can inspect `$runStep` (including `$runStep->handle` and `$runStep->run`), `$step`, `$context`, modify `$event->settings`, or set `$event->isValid = false` to skip the step.
- `aodihis\craftpipeline\Events\StepExecuted`: dispatched after `run()` succeeds. Listeners can inspect `$runStep`, `$step`, `$context`, `$settings`, and modify `$event->output` before it is recorded and passed to later steps.

```php
use aodihis\craftpipeline\Events\StepExecuted;
use aodihis\craftpipeline\Events\StepExecuting;
use Illuminate\Support\Facades\Event;

Event::listen(StepExecuting::class, function (StepExecuting $event): void {
    if ($event->runStep->handle === 'notify' && $event->context->dryRun) {
        $event->isValid = false;
    }
});

Event::listen(StepExecuted::class, function (StepExecuted $event): void {
    $event->output['auditedAt'] = now()->toIso8601String();
});
```

All built-in steps and `CustomStep` extend `aodihis\craftpipeline\Steps\BaseStep`, which also provides `beforeRun(StepExecuting $event): void` and `afterRun(StepExecuted $event): void` hooks you can override directly on a step class. Execution order is: `StepExecuting` event → `beforeRun()` → `run()` → `afterRun()` → `StepExecuted` event.
