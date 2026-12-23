<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\TriggerType;

it('starts with no outputs and running', function (): void {
    $context = new RunContext(TriggerType::Manual);

    expect($context->outputs())->toBe([])->and($context->entryId)->toBeNull()->and($context->isStopped())->toBeFalse();
});

it('keeps the output of each step by handle and exposes template variables', function (): void {
    $at = new DateTimeImmutable('2026-12-21T10:00:00+00:00');
    $context = new RunContext(TriggerType::EntrySaved, 7, null, $at);

    $context->setOutput('first', ['a' => 1]);
    $context->setOutput('second', ['b' => 2]);

    expect($context->outputs())
        ->toBe(['first' => ['a' => 1], 'second' => ['b' => 2]])
        ->and($context->trigger)
        ->toBe(TriggerType::EntrySaved)
        ->and($context->entryId)
        ->toBe(7)
        ->and($context->templateVariables())
        ->toBe([
            'entry' => null,
            'trigger' => ['type' => 'entrySaved', 'time' => $at],
            'steps' => ['first' => ['a' => 1], 'second' => ['b' => 2]],
        ]);
});

it('tracks when a step stops and resumes the run', function (): void {
    $context = new RunContext(TriggerType::Manual);

    $context->stop();
    expect($context->isStopped())->toBeTrue();

    $context->stop(false);
    expect($context->isStopped())->toBeFalse();
});

it('exposes loop state in template variables only while inside a loop', function (): void {
    $context = new RunContext(TriggerType::Manual);

    expect($context->templateVariables())->not->toHaveKey('loop');

    $context->loop = ['item' => 'a', 'index' => 0, 'count' => 2, 'first' => true, 'last' => false];

    expect($context->templateVariables()['loop'])->toBe([
        'item' => 'a',
        'index' => 0,
        'count' => 2,
        'first' => true,
        'last' => false,
    ]);

    $context->loop = null;
    expect($context->templateVariables())->not->toHaveKey('loop');
});

it('tracks and resets per-step token usage', function (): void {
    $context = new RunContext(TriggerType::Manual);

    expect($context->takeTokens())->toBeNull();

    $context->recordTokens(120);
    $context->recordTokens(-10);
    $context->recordTokens(30);

    expect($context->takeTokens())->toBe(150)->and($context->takeTokens())->toBeNull();
});
