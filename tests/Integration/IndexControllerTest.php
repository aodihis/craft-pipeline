<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\IndexController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Pipelines;

it('renders the index page with the pipelines', function (): void {
    Pipeline::query()->create([
        'name' => 'Alpha',
        'enabled' => true,
        'trigger' => TriggerType::EntrySaved,
        'steps' => [],
    ]);

    $response = app(IndexController::class)(app(Pipelines::class));

    $page = new ReflectionClass($response)
        ->getProperty('props')
        ->getValue($response);

    expect($page['title'])
        ->toBe('Pipeline')
        ->and($page['pipelines'])
        ->toHaveCount(1)
        ->and($page['pipelines'][0])
        ->toMatchArray([
            'name' => 'Alpha',
            'enabled' => true,
            'trigger' => 'entrySaved',
        ]);
});

it('registers the control panel route', function (): void {
    expect(Route::has('pipeline.index'))->toBeTrue();
});

it('installs the pipeline tables', function (): void {
    expect(Schema::hasTable('pipeline_pipelines'))
        ->toBeTrue()
        ->and(Schema::hasTable('pipeline_runs'))
        ->toBeTrue()
        ->and(Schema::hasTable('pipeline_run_steps'))
        ->toBeTrue();
});
