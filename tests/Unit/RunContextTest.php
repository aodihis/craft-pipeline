<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\TriggerType;

it('keeps the output of each node by handle and exposes template variables directly at handle', function (): void {
    $at = new DateTimeImmutable('2026-12-21T10:00:00+00:00');
    $context = new RunContext(TriggerType::EntrySaved, 7, null, $at)->withTriggerHandle('blog_saved');

    $context->setOutput('first', ['a' => 1], 'transform');
    $context->setOutput('second', ['b' => 2], 'httpRequest');

    expect($context->outputs())
        ->toBe(['first' => ['a' => 1], 'second' => ['b' => 2]])
        ->and($context->trigger)
        ->toBe(TriggerType::EntrySaved)
        ->and($context->triggerHandle())
        ->toBe('blog_saved')
        ->and($context->entryId)
        ->toBe(7)
        ->and($context->templateVariables())
        ->toBe([
            'blog_saved' => ['type' => 'entrySaved', 'time' => $at, 'data' => ['entry' => null]],
            'first' => ['type' => 'transform', 'data' => ['a' => 1]],
            'second' => ['type' => 'httpRequest', 'data' => ['b' => 2]],
        ])
        ->and($context->templateVariables())
        ->not->toHaveKeys(['entry', 'trigger', 'steps']);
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
