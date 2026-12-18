<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Pipelines;

/**
 * Creates a pipeline row.
 *
 * @param array<string, mixed> $attributes
 */
function make_pipeline(array $attributes = []): Pipeline
{
    return Pipeline::query()->create(
        $attributes
        + [
            'name' => 'Pipeline',
            'enabled' => true,
            'trigger' => TriggerType::Manual,
            'steps' => [],
        ],
    );
}

it('lists all pipelines ordered by name', function (): void {
    make_pipeline(['name' => 'Beta']);
    make_pipeline(['name' => 'Alpha']);

    expect(app(Pipelines::class)->all()->pluck('name')->all())->toBe(['Alpha', 'Beta']);
});

it('finds only enabled pipelines for a trigger', function (): void {
    make_pipeline(['name' => 'On']);
    make_pipeline(['name' => 'Off', 'enabled' => false]);
    make_pipeline(['name' => 'Other', 'trigger' => TriggerType::EntrySaved]);

    expect(app(Pipelines::class)->enabledFor(TriggerType::Manual)->pluck('name')->all())->toBe(['On']);
});

it('casts columns and sets a uid', function (): void {
    $pipeline = make_pipeline(['steps' => [['handle' => 'a', 'type' => 'recording', 'settings' => []]]]);
    $pipeline->refresh();

    expect($pipeline->trigger)
        ->toBe(TriggerType::Manual)
        ->and($pipeline->enabled)
        ->toBeTrue()
        ->and($pipeline->steps)
        ->toHaveCount(1)
        ->and($pipeline->uid)
        ->not->toBeEmpty();
});
