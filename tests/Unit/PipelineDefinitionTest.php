<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\PipelineDefinition;
use aodihis\craftpipeline\Enums\TriggerType;

it('normalizes trimmed name, default enabled flag, trigger IDs and null settings', function (): void {
    $definition = PipelineDefinition::fromArray([
        'name' => '  Nightly sync  ',
        'triggers' => [
            ['id' => 12, 'type' => 'schedule', 'settings' => ['frequency' => 'daily']],
            ['id' => null, 'type' => 'manual', 'settings' => null],
        ],
        'steps' => [
            ['handle' => 'step_one', 'type' => 'transform', 'settings' => null],
        ],
    ]);

    expect($definition->name)
        ->toBe('Nightly sync')
        ->and($definition->enabled)
        ->toBeTrue()
        ->and($definition->triggers)
        ->toBe([
            [
                'id' => 12,
                'handle' => 'schedule',
                'type' => TriggerType::Schedule,
                'settings' => ['frequency' => 'daily'],
            ],
            ['id' => null, 'handle' => 'manual', 'type' => TriggerType::Manual, 'settings' => []],
        ])
        ->and($definition->steps)
        ->toBe([
            ['handle' => 'step_one', 'type' => 'transform', 'settings' => []],
        ]);
});

it('rejects invalid pipeline definitions', function (array $input, string $message): void {
    expect(static fn() => PipelineDefinition::fromArray($input))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'blank name' => [
        ['name' => '   ', 'triggers' => [['type' => 'manual']], 'steps' => []],
        'Pipeline name is required.',
    ],
    'no triggers' => [
        ['name' => 'Empty', 'triggers' => [], 'steps' => []],
        'At least one trigger is required.',
    ],
    'unknown trigger' => [
        ['name' => 'Bad trigger', 'triggers' => [['type' => 'webhook']], 'steps' => []],
        'Unknown trigger type: webhook.',
    ],
    'invalid handle' => [
        [
            'name' => 'Bad handle',
            'triggers' => [['type' => 'manual']],
            'steps' => [['handle' => '9step', 'type' => 'transform']],
        ],
        'Invalid step handle: 9step.',
    ],
    'duplicate handle' => [
        [
            'name' => 'Dup handle',
            'triggers' => [['type' => 'manual']],
            'steps' => [
                ['handle' => 'fetch', 'type' => 'httpRequest'],
                ['handle' => 'fetch', 'type' => 'transform'],
            ],
        ],
        'Duplicate step handle: fetch.',
    ],
    'duplicate trigger and step handle' => [
        [
            'name' => 'Node collision',
            'triggers' => [['handle' => 'on_save', 'type' => 'entrySaved']],
            'steps' => [['handle' => 'on_save', 'type' => 'transform']],
        ],
        'Duplicate step handle: on_save.',
    ],
    'reserved trigger handle' => [
        [
            'name' => 'Reserved handle',
            'triggers' => [['handle' => 'loop', 'type' => 'manual']],
            'steps' => [],
        ],
        'Reserved trigger handle: loop.',
    ],
    'unclosed loop start' => [
        [
            'name' => 'Unclosed loop',
            'triggers' => [['type' => 'manual']],
            'steps' => [
                ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '1..3']],
                ['handle' => 'work', 'type' => 'transform', 'settings' => ['value' => '{{ loop.item }}']],
            ],
        ],
        'Loop start must have a matching loop end.',
    ],
    'unmatched loop end' => [
        [
            'name' => 'Orphan loop end',
            'triggers' => [['type' => 'manual']],
            'steps' => [
                ['handle' => 'loop_end', 'type' => 'loopEnd'],
            ],
        ],
        'Loop end must follow a loop start.',
    ],
    'nested loops' => [
        [
            'name' => 'Nested loop',
            'triggers' => [['type' => 'manual']],
            'steps' => [
                ['handle' => 'outer_start', 'type' => 'loopStart', 'settings' => ['items' => '1..2']],
                ['handle' => 'inner_start', 'type' => 'loopStart', 'settings' => ['items' => '1..2']],
                ['handle' => 'inner_end', 'type' => 'loopEnd'],
                ['handle' => 'outer_end', 'type' => 'loopEnd'],
            ],
        ],
        'Nested loops are not supported.',
    ],
]);

it('accepts sequential non-nested loop pairs', function (): void {
    $definition = PipelineDefinition::fromArray([
        'name' => 'Two loops',
        'triggers' => [['type' => 'manual']],
        'steps' => [
            ['handle' => 'first_start', 'type' => 'loopStart', 'settings' => ['items' => '1..2']],
            ['handle' => 'first_end', 'type' => 'loopEnd'],
            ['handle' => 'second_start', 'type' => 'loopStart', 'settings' => ['items' => '3..4']],
            ['handle' => 'second_end', 'type' => 'loopEnd'],
        ],
    ]);

    expect($definition->steps)->toHaveCount(4);
});

it('accepts allowed custom trigger types and derives safe default handles', function (): void {
    $definition = PipelineDefinition::fromArray([
        'name' => 'Order flow',
        'triggers' => [
            ['type' => 'orderCompleted', 'settings' => ['currency' => 'USD']],
            ['type' => 'orderCompleted', 'settings' => ['currency' => 'EUR']],
        ],
        'steps' => [],
    ], allowedTriggerTypes: ['orderCompleted']);

    expect($definition->triggers)->toBe([
        [
            'id' => null,
            'handle' => 'order_completed',
            'type' => 'orderCompleted',
            'settings' => ['currency' => 'USD'],
        ],
        [
            'id' => null,
            'handle' => 'order_completed_2',
            'type' => 'orderCompleted',
            'settings' => ['currency' => 'EUR'],
        ],
    ]);

    expect(aodihis\craftpipeline\Data\NodeDefinition::handleFor('acme.order-paid'))
        ->toBe('acme_order_paid')
        ->and(aodihis\craftpipeline\Data\NodeDefinition::handleFor('123hook'))
        ->toBe('trigger_123hook')
        ->and(aodihis\craftpipeline\Data\NodeDefinition::handleFor('loop'))
        ->toBe('loop_trigger');
});
