<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\EditController;
use aodihis\craftpipeline\Http\Controllers\IndexController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Support\Url;

it('renders the index page with the pipelines', function (): void {
    $pipeline = Pipeline::query()->create(['name' => 'Alpha', 'enabled' => true, 'steps' => []]);
    $pipeline->triggers()->create(['type' => TriggerType::EntrySaved]);
    $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $response = app(IndexController::class)(app(Pipelines::class));

    $page = new ReflectionClass($response)
        ->getProperty('props')
        ->getValue($response);

    expect($page['title'])
        ->toBe('Pipelines')
        ->and($page['pipelines'])
        ->toHaveCount(1)
        ->and($page['pipelines'][0])
        ->toMatchArray([
            'name' => 'Alpha',
            'enabled' => true,
            'trigger' => 'entrySaved, manual',
        ])
        ->and($page['newUrl'])
        ->toBe(Url::cpUrl('pipeline/new'));
});

it('registers the control panel routes', function (): void {
    foreach (['index', 'new', 'edit', 'runs', 'settings'] as $name) {
        expect(Route::has("pipeline.{$name}"))->toBeTrue();
    }
});

it('renders the editor for a new and an existing pipeline', function (): void {
    $props = static fn(?int $id): array => new ReflectionClass($response = app(EditController::class)($id))
        ->getProperty('props')
        ->getValue($response);

    $new = $props(null);

    expect($new['id'])
        ->toBeNull()
        ->and($props(3)['id'])
        ->toBe(3)
        ->and($new['sections'])
        ->toBeArray()
        ->and($new['entryTypes'])
        ->toBeArray()
        ->and($new['sites'])
        ->toBeArray()
        ->not
        ->toBeEmpty()
        ->and(array_keys($new['sites'][0]))
        ->toBe(['id', 'name', 'handle']);
});

it('adds the sections to the plugin nav', function (): void {
    $item = Plugin::getInstance()->getCpNavItem();

    expect(array_map(static fn($child) => $child->label, $item->subnav))->toBe(['Pipelines', 'Runs', 'Settings']);
});

it('installs the pipeline tables', function (): void {
    expect(Schema::hasTable('pline_pipelines'))
        ->toBeTrue()
        ->and(Schema::hasTable('pline_triggers'))
        ->toBeTrue()
        ->and(Schema::hasTable('pline_runs'))
        ->toBeTrue()
        ->and(Schema::hasTable('pline_run_steps'))
        ->toBeTrue();
});
