<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\TriggerType;

it('starts with no outputs', function (): void {
    $context = new RunContext(TriggerType::Manual);

    expect($context->outputs())->toBe([])->and($context->entryId)->toBeNull();
});

it('keeps the output of each step by handle', function (): void {
    $context = new RunContext(TriggerType::EntrySaved, 7);

    $context->setOutput('first', ['a' => 1]);
    $context->setOutput('second', ['b' => 2]);

    expect($context->outputs())
        ->toBe(['first' => ['a' => 1], 'second' => ['b' => 2]])
        ->and($context->trigger)
        ->toBe(TriggerType::EntrySaved)
        ->and($context->entryId)
        ->toBe(7);
});
