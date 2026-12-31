<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\TriggerType;

it('keeps the output of each node by handle and exposes template variables directly at handle', function (): void {
    $at = new DateTimeImmutable('2026-12-21T10:00:00+00:00');
    $context = new RunContext(TriggerType::EntrySaved, 7, null, $at)->withTriggerHandle('blog_saved');

    $context->setOutput('first', ['data' => 'hello'], 'transform');
    $context->setOutput('parsed', ['data' => ['a' => 1]], 'transform');
    $context->setOutput('empty_json', ['data' => null], 'transform');
    $context->setOutput('skipped_transform', ['skipped' => true], 'transform');
    $context->setOutput('second', ['b' => 2], 'httpRequest');

    expect($context->outputs())
        ->toBe([
            'first' => ['data' => 'hello'],
            'parsed' => ['data' => ['a' => 1]],
            'empty_json' => ['data' => null],
            'skipped_transform' => ['skipped' => true],
            'second' => ['b' => 2],
        ])
        ->and($context->trigger)
        ->toBe(TriggerType::EntrySaved)
        ->and($context->triggerHandle())
        ->toBe('blog_saved')
        ->and($context->entryId)
        ->toBe(7)
        ->and($context->templateVariables())
        ->toBe([
            'blog_saved' => ['type' => 'entrySaved', 'time' => $at, 'data' => ['entry' => null]],
            'first' => ['type' => 'transform', 'data' => 'hello'],
            'parsed' => ['type' => 'transform', 'data' => ['a' => 1]],
            'empty_json' => ['type' => 'transform', 'data' => null],
            'skipped_transform' => ['type' => 'transform', 'data' => ['skipped' => true]],
            'second' => ['type' => 'httpRequest', 'data' => ['b' => 2]],
        ])
        ->and($context->templateVariables())
        ->not->toHaveKeys(['entry', 'trigger', 'steps', 'loop']);
});

it('tracks and resets per-step token usage', function (): void {
    $context = new RunContext(TriggerType::Manual);

    expect($context->takeTokens())->toBeNull();

    $context->recordTokens(120);
    $context->recordTokens(-10);
    $context->recordTokens(30);

    expect($context->takeTokens())->toBe(150)->and($context->takeTokens())->toBeNull();
});

it('preserves stopped flag, token count, and loopResult in withEntry()', function (): void {
    $context = new RunContext(TriggerType::Manual);
    $context->stop(true);
    $context->recordTokens(42);
    $context->loopResult = ['iterations' => 3, 'skipped' => 1];

    $entry = new ReflectionClass(\CraftCms\Cms\Entry\Elements\Entry::class)->newInstanceWithoutConstructor();
    $entry->id = 99;

    $cloned = $context->withEntry($entry);

    expect($cloned->isStopped())
        ->toBeTrue()
        ->and($cloned->takeTokens())
        ->toBe(42)
        ->and($cloned->loopResult)
        ->toBe(['iterations' => 3, 'skipped' => 1]);

    $suspended = new RunContext(TriggerType::Manual);
    $suspended->suspend(120);
    $clonedSuspended = $suspended->withEntry($entry);

    expect($suspended->isSuspended())
        ->toBeTrue()
        ->and($suspended->suspendedSeconds())
        ->toBe(120)
        ->and($clonedSuspended->isSuspended())
        ->toBeTrue()
        ->and($clonedSuspended->suspendedSeconds())
        ->toBe(120);
});

it('supports custom string trigger types in triggerType(), triggerHandle() and templateVariables()', function (): void {
    $at = new DateTimeImmutable('2026-12-30T10:00:00+00:00');
    $context = new RunContext('orderCompleted', triggeredAt: $at);
    $context->triggerData = ['orderId' => 42, 'total' => 99];

    expect($context->triggerType())
        ->toBe('orderCompleted')
        ->and($context->triggerHandle())
        ->toBe('order_completed')
        ->and($context->templateVariables())
        ->toBe([
            'order_completed' => [
                'type' => 'orderCompleted',
                'time' => $at,
                'data' => [
                    'entry' => null,
                    'orderId' => 42,
                    'total' => 99,
                ],
            ],
        ]);
});
