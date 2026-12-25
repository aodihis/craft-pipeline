<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\Chain;

it('starts at depth one and advances immutably while preserving chain id', function (): void {
    $first = Chain::start(id: 'chain-1');
    $second = $first->next();

    expect($first->id)
        ->toBe('chain-1')
        ->and($first->depth)
        ->toBe(1)
        ->and($second->id)
        ->toBe('chain-1')
        ->and($second->depth)
        ->toBe(2);
});
