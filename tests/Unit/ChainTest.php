<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\Chain;

it('starts a chain at depth one with the initial pair visited', function (): void {
    $chain = Chain::start(pipelineId: 10, entryId: 42, id: 'chain-1');

    expect($chain->id)
        ->toBe('chain-1')
        ->and($chain->depth)
        ->toBe(1)
        ->and($chain->hasVisited(10, 42))
        ->toBeTrue()
        ->and($chain->hasVisited(10, 99))
        ->toBeFalse()
        ->and($chain->hasVisited(11, 42))
        ->toBeFalse();
});

it('advances depth and keeps prior visited pairs', function (): void {
    $first = Chain::start(pipelineId: 1, entryId: 5, id: 'chain-2');
    $second = $first->next(pipelineId: 2, entryId: null);

    expect($second->id)
        ->toBe('chain-2')
        ->and($second->depth)
        ->toBe(2)
        ->and($second->hasVisited(1, 5))
        ->toBeTrue()
        ->and($second->hasVisited(2, null))
        ->toBeTrue()
        ->and($first->depth)
        ->toBe(1);
});
