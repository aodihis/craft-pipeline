<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\Chain;

it('starts at depth one and advances immutably while preserving chain id and visited pipelines', function (): void {
    $first = Chain::start(id: 'chain-1')->withPipeline(10);
    $same = $first->withPipeline(10);
    $second = $first->next()->withPipeline(20);

    expect($first->id)
        ->toBe('chain-1')
        ->and($first->depth)
        ->toBe(1)
        ->and($first->visited)
        ->toBe([10])
        ->and($same->visited)
        ->toBe([10])
        ->and($first->hasVisited(10))
        ->toBeTrue()
        ->and($first->hasVisited(20))
        ->toBeFalse()
        ->and($second->id)
        ->toBe('chain-1')
        ->and($second->depth)
        ->toBe(2)
        ->and($second->visited)
        ->toBe([10, 20]);
});

it('enforces max depth against default and hard ceiling limits', function (): void {
    $atLimit = Chain::start(id: 'chain-2', depth: Chain::MAX_DEPTH);
    $overLimit = $atLimit->next();
    $overHardCeiling = Chain::start(id: 'chain-3', depth: Chain::HARD_MAX_DEPTH + 1);

    expect($atLimit->exceedsMaxDepth())
        ->toBeFalse()
        ->and($overLimit->exceedsMaxDepth())
        ->toBeTrue()
        ->and($overHardCeiling->exceedsMaxDepth(maxDepth: 999))
        ->toBeTrue();
});
