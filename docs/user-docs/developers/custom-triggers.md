# Custom Triggers

Developers can extend Pipeline with custom PHP triggers from any Craft plugin, module, or Laravel service provider. Custom triggers appear in the control panel's trigger picker, render their own settings form in the side drawer, validate settings on save, and expose their outputs to steps' **Insert data** helper.

## Implementing a Custom Trigger

Extend `aodihis\craftpipeline\Triggers\CustomTrigger` (which implements `aodihis\craftpipeline\Contracts\Trigger`):

```php
<?php

declare(strict_types=1);

namespace myplugin\triggers;

use aodihis\craftpipeline\Triggers\CustomTrigger;

final class FormSubmittedTrigger extends CustomTrigger
{
    public static function type(): string
    {
        return 'myPluginFormSubmitted';
    }

    public static function label(): string
    {
        return 'Form submitted';
    }

    public static function about(): string
    {
        return 'Starts the pipeline when a matching form submission is received.';
    }

    public static function icon(): string
    {
        return 'bolt';
    }

    public static function defaultHandle(): string
    {
        return 'form_submitted';
    }

    public static function fields(): array
    {
        return [
            [
                'key' => 'formHandle',
                'label' => 'Form handle',
                'help' => 'Leave blank to match any form.',
                'optional' => true,
            ],
            [
                'key' => 'verifiedOnly',
                'label' => 'Verified submissions only',
                'type' => 'checkbox',
            ],
        ];
    }

    public static function validateSettings(array $settings): ?string
    {
        $handle = trim((string) ($settings['formHandle'] ?? ''));

        if ($handle !== '' && preg_match('/^[a-zA-Z0-9_-]+$/', $handle) !== 1) {
            return 'Form handle may only contain letters, numbers, dashes, and underscores.';
        }

        return null;
    }

    public static function outputs(): array
    {
        return ['submissionId', 'formHandle', 'email', 'fields'];
    }

    public function matches(array $settings, array $payload): bool
    {
        $expected = trim((string) ($settings['formHandle'] ?? ''));

        if ($expected !== '' && ($payload['formHandle'] ?? null) !== $expected) {
            return false;
        }

        if (!empty($settings['verifiedOnly']) && empty($payload['verified'])) {
            return false;
        }

        return true;
    }

    public function hydratePayload(array $payload, array $settings): array
    {
        // Load full models or enrich lightweight queued data before steps execute.
        return $payload;
    }

    public function samplePayload(array $settings): array
    {
        return [
            'submissionId' => 1001,
            'formHandle' => ($settings['formHandle'] ?? '') !== '' ? $settings['formHandle'] : 'contact',
            'email' => 'ada@example.com',
            'fields' => ['message' => 'Hello from a dry run'],
        ];
    }
}
```

> **Tip:** Triggers are resolved through Laravel's service container (`app($class)`), so you can type-hint Craft or Laravel services directly in `__construct()`.

If you do not need editor metadata, validation, payload hydration, or dry-run sample data, you can also implement `aodihis\craftpipeline\Contracts\Trigger` directly (which only requires `type()`, `label()`, and `matches()`). Extending `CustomTrigger` is recommended so the control panel editor, MCP schema, and dry runs have full metadata.

## Static Metadata

| Method | Required | Default | Description |
| :----- | :------- | :------ | :---------- |
| `type(): string` | Yes | — | Unique identifier stored in the database. Must be non-empty and must not collide with a built-in or previously registered trigger type |
| `label(): string` | Yes | — | Human-readable label shown in the trigger picker and run log |
| `about(): string` | No | `''` | Short description displayed in the editor |
| `icon(): string` | No | `'bolt'` | Icon name shown on the trigger node and in the picker |
| `defaultHandle(): string` | No | Snake-cased `type()` | Base handle generated when adding the trigger (e.g. `form_submitted`) |
| `fields(): array` | No | `[]` | Plain configuration fields rendered in the trigger drawer |
| `validateSettings(array $settings): ?string` | No | `null` | Save-time validator; return an error message to reject, or `null` when valid |
| `outputs(): array` | No | `[]` | Output keys exposed to later steps in the editor's **Insert data** list and `pipeline_schema` |

### Field Definition Options

Trigger settings are plain configuration values (not Twig templates). Each entry returned by `CustomTrigger::fields()` supports:

| Key | Type | Description |
| :-- | :--- | :---------- |
| `key` | `string` *(required)* | Setting key stored in the pipeline and passed to `matches()`, `hydratePayload()`, and `samplePayload()` |
| `label` | `string` *(required)* | Field label shown in the trigger drawer |
| `type` | `'text' \| 'textarea' \| 'number' \| 'select' \| 'checkbox'` | Control rendered in the editor (defaults to `'text'`). `'checkbox'` renders a Craft lightswitch storing a boolean |
| `options` | `list<array{value: string, label: string}>` | Select choices when `type` is `'select'` (or whenever `options` is provided) |
| `optional` | `bool` | Marks the field as optional (default: required; `'checkbox'` fields are never treated as missing) |
| `help` | `string` | Helper text displayed below the field |

### Save-Time Validation

Override `validateSettings(array $settings): ?string` to reject invalid trigger settings whenever a pipeline is saved (from the control panel, MCP, or JSON import). Return a non-empty error string to fail validation on that trigger, or `null` when valid.

## Runtime Hooks

- **`matches(array $settings, array $payload): bool`**: Called synchronously inside `TriggerDispatcher::fire()` for each enabled pipeline using this trigger type. Return `true` to queue a run, or `false` to skip. Defaults to `true`.
- **`hydratePayload(array $payload, array $settings): array`**: Called by the runner just before steps execute. Use this to keep queued payloads small and serializable (for example, pass an ID to `fire()` and load the full record here). Defaults to returning `$payload` unchanged.
- **`samplePayload(array $settings): array`**: Called instead of `hydratePayload()` during a [Dry Run](../pipelines/dry-run.md) when no event payload was supplied, so steps can preview realistic trigger data. Defaults to `[]`.

## Registering Your Trigger

Register one or more trigger classes with `aodihis\craftpipeline\Services\Triggers` inside your plugin, module, or service provider's `boot()` method:

```php
use aodihis\craftpipeline\Services\Triggers;
use myplugin\triggers\FormSubmittedTrigger;

app(Triggers::class)->register(FormSubmittedTrigger::class);
```

## Firing Your Trigger

When your event happens (for example, in a Craft/Laravel event listener, controller, or webhook handler), call `TriggerDispatcher::fire()`:

```php
use aodihis\craftpipeline\Services\TriggerDispatcher;
use myplugin\triggers\FormSubmittedTrigger;

$queuedRuns = app(TriggerDispatcher::class)->fire(
    FormSubmittedTrigger::type(),
    [
        'submissionId' => $submission->id,
        'formHandle' => $submission->formHandle,
        'email' => $submission->email,
        'verified' => $submission->isVerified,
        'fields' => $submission->fields,
    ],
    entryId: $relatedEntry?->id,
    siteId: $relatedEntry?->siteId,
);
```

`fire()` returns the number of runs queued (`int`). Every matching trigger passes through the same safety and execution path as built-in triggers:

- **Loop guard:** Respects enabled/paused state, active-run locks (when `entryId` is passed), entry debounce cooldown, hourly run caps, daily token caps, and the circuit breaker.
- **Chain tracking:** Ignores triggers fired from inside an active pipeline run (`Chain` in Laravel `Context`) so a run cannot trigger itself or another pipeline in a loop.
- **Transactional queueing:** Each queued `RunPipeline` job is dispatched with `afterCommit()` so the worker only starts after the surrounding database transaction commits.

## Reading Outputs in Twig & Dry Runs

All keys returned by `hydratePayload()` (or `samplePayload()` during a dry run) are exposed under the trigger's handle at `{{ <trigger_handle>.data.<key> }}`:

- `{{ form_submitted.data.email }}`
- `{{ form_submitted.data.fields.message }}`
- `{{ form_submitted.type }}` (the trigger type string)
- `{{ form_submitted.time }}` (the trigger timestamp)
- `{{ form_submitted.data.entry }}` (the Craft `Entry`, if an `entryId` was passed to `fire()` or entered in a dry run)

Any keys listed in `outputs()` appear automatically in the editor's **Insert data** helper for downstream steps.

During a [Dry Run](../pipelines/dry-run.md) without an incoming event payload, Pipeline calls `samplePayload($settings)` on your `CustomTrigger` so editors can test Twig expressions and downstream steps immediately without needing to fire a live event.
