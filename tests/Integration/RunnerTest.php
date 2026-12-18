<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Tests\Support\FailingStep;
use aodihis\craftpipeline\Tests\Support\RecordingStep;

beforeEach(function (): void {
    $steps = app(Steps::class);
    $steps->register(RecordingStep::class);
    $steps->register(FailingStep::class);
});

/**
 * Creates a pipeline with the given step definitions.
 *
 * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
 */
function pipeline_with(array $steps): Pipeline
{
    return Pipeline::query()->create([
        'name' => 'Test',
        'enabled' => true,
        'trigger' => TriggerType::Manual,
        'steps' => $steps,
    ]);
}

it('runs every step in order and records them', function (): void {
    $pipeline = pipeline_with([
        ['handle' => 'one', 'type' => 'recording', 'settings' => ['x' => 1]],
        ['handle' => 'two', 'type' => 'recording', 'settings' => ['y' => 2]],
    ]);

    $run = app(Runner::class)->run($pipeline, 42);

    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($run->entryId)
        ->toBe(42)
        ->and($run->finishedAt)
        ->not
        ->toBeNull()
        ->and($records->pluck('handle')->all())
        ->toBe(['one', 'two'])
        ->and($records[0]->output)
        ->toBe(['x' => 1])
        ->and($records[1]->input)
        ->toBe(['y' => 2]);
});

it('succeeds with no steps', function (): void {
    $run = app(Runner::class)->run(pipeline_with([]));

    expect($run->status)->toBe(RunStatus::Succeeded)->and($run->entryId)->toBeNull();
});

it('fails the run and stops at the first failing step', function (): void {
    $pipeline = pipeline_with([
        ['handle' => 'bad', 'type' => 'failing', 'settings' => []],
        ['handle' => 'never', 'type' => 'recording', 'settings' => []],
    ]);

    $run = app(Runner::class)->run($pipeline);

    $records = $run->steps()->get();

    expect($run->status)
        ->toBe(RunStatus::Failed)
        ->and($run->error)
        ->toBe('Step failed.')
        ->and($records)
        ->toHaveCount(1)
        ->and($records[0]->error)
        ->toBe('Step failed.');
});

it('fails the run for an unregistered step type', function (): void {
    $run = app(Runner::class)->run(pipeline_with([['handle' => 'x', 'type' => 'ghost', 'settings' => []]]));

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe('No step is registered for type "ghost".');
});

it('runs a pipeline from the queued job', function (): void {
    $pipeline = pipeline_with([['handle' => 'one', 'type' => 'recording', 'settings' => []]]);

    $job = new RunPipeline($pipeline->id, 5);
    $job->handle(app(Runner::class));

    expect($pipeline->runs()->count())->toBe(1)->and($pipeline->runs()->first()->entryId)->toBe(5);
});

it('relates runs back to the pipeline', function (): void {
    $pipeline = pipeline_with([]);
    $run = app(Runner::class)->run($pipeline);

    expect($run->pipeline->is($pipeline))->toBeTrue();

    $step = $run->steps()->create(['handle' => 'h']);

    expect($step->run->is($run))->toBeTrue();
});
