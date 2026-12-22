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
            ['id' => 12, 'type' => TriggerType::Schedule, 'settings' => ['frequency' => 'daily']],
            ['id' => null, 'type' => TriggerType::Manual, 'settings' => []],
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
]);
