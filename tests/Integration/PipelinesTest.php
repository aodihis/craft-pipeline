<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Pipelines;

/**
 * Creates a pipeline row with one trigger.
 *
 * @param array<string, mixed> $attributes
 */
function make_pipeline(array $attributes = [], TriggerType $type = TriggerType::Manual): Pipeline
{
    $pipeline = Pipeline::query()->create(
        $attributes
        + [
            'name' => 'Pipeline',
            'enabled' => true,
            'steps' => [],
        ],
    );

    $pipeline->triggers()->create(['type' => $type]);

    return $pipeline;
}

it('lists all pipelines ordered by name', function (): void {
    make_pipeline(['name' => 'Beta']);
    make_pipeline(['name' => 'Alpha']);

    expect(app(Pipelines::class)->all()->pluck('name')->all())->toBe(['Alpha', 'Beta']);
});

it('finds the triggers of enabled pipelines for a type', function (): void {
    make_pipeline(['name' => 'On']);
    make_pipeline(['name' => 'Off', 'enabled' => false]);
    make_pipeline(['name' => 'Other'], TriggerType::EntrySaved);

    expect(app(Pipelines::class)->enabledFor(TriggerType::Manual)->pluck('pipeline.name')->all())->toBe(['On']);
});

it('stamps the current schema version when saving a pipeline', function (): void {
    $service = app(Pipelines::class);

    $payload = [
        'name' => 'Versioned',
        'enabled' => true,
        'triggers' => [['type' => TriggerType::Manual->value, 'settings' => []]],
        'steps' => [],
    ];

    $created = $service->save(null, $payload);

    expect($created->version)->toBe(Pipeline::SCHEMA_VERSION);

    $created->update(['version' => 0]);

    $updated = $service->save($created, $payload);

    expect($updated->version)->toBe(Pipeline::SCHEMA_VERSION);
});

it('swaps trigger handles safely when adding a trigger reusing the single existing handle', function (): void {
    $service = app(Pipelines::class);

    $created = $service->save(null, [
        'name' => 'Handle swap',
        'enabled' => true,
        'triggers' => [['handle' => 'manual', 'type' => TriggerType::Manual->value, 'settings' => []]],
        'steps' => [],
    ]);

    $existingId = $created->triggers->firstOrFail()->id;

    $updated = $service->save($created, [
        'name' => 'Handle swap',
        'enabled' => true,
        'triggers' => [
            ['handle' => 'manual', 'type' => TriggerType::Manual->value, 'settings' => []],
            ['id' => $existingId, 'handle' => 'manual_2', 'type' => TriggerType::Manual->value, 'settings' => []],
        ],
        'steps' => [],
    ]);

    expect($updated->triggers->pluck('handle')->all())->toBe(['manual_2', 'manual']);
});
