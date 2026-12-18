<?php

declare(strict_types=1);

use aodihis\craftpipeline\Exceptions\UnknownStep;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Tests\Support\FailingStep;
use aodihis\craftpipeline\Tests\Support\RecordingStep;

it('makes a registered step', function (): void {
    $steps = new Steps();
    $steps->register(RecordingStep::class);

    expect($steps->make('recording'))->toBeInstanceOf(RecordingStep::class);
});

it('lists labels keyed by type', function (): void {
    $steps = new Steps();
    $steps->register(RecordingStep::class);
    $steps->register(FailingStep::class);

    expect($steps->labels())->toBe(['recording' => 'Recording', 'failing' => 'Failing']);
});

it('throws for an unknown type', function (): void {
    new Steps()->make('missing');
})->throws(UnknownStep::class, 'No step is registered for type "missing".');
