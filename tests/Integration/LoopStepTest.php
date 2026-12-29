<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Tests\Support\FailingStep;
use aodihis\craftpipeline\Tests\Support\RecordingStep;

beforeEach(function (): void {
    $steps = app(Steps::class);
    $steps->register(RecordingStep::class);
    $steps->register(FailingStep::class);
});

/**
 * Creates a pipeline with the given step definitions and returns its manual trigger.
 *
 * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
 */
function loop_trigger(array $steps): Trigger
{
    $pipeline = Pipeline::query()->create(['name' => 'Loop test', 'enabled' => true, 'steps' => $steps]);

    return $pipeline->triggers()->create(['type' => TriggerType::Manual]);
}

it('loops over a Twig numeric range, exposes loop variables, records steps in order and clears loop after end', function (): void {
    $trigger = loop_trigger([
        ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '1..3']],
        [
            'handle' => 'format',
            'type' => 'transform',
            'settings' => [
                'value' => '{{ loop.index }}:{{ loop.item }}/{{ loop.count }}:{{ loop.first ? "F" : "-" }}{{ loop.last ? "L" : "-" }}',
            ],
        ],
        ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        [
            'handle' => 'after',
            'type' => 'transform',
            'settings' => [
                'value' => '{{ loop is defined ? "leaked" : "clean" }}:{{ loop_end.data.iterations }}:{{ loop_end.data.skipped }}',
            ],
        ],
    ]);

    $run = app(Runner::class)->run($trigger);
    $records = $run->steps()->orderBy('position')->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records->pluck('handle')->all())
        ->toBe(['loop_start', 'format', 'format', 'format', 'loop_end', 'after'])
        ->and($records->pluck('position')->all())
        ->toBe([0, 1, 2, 3, 4, 5])
        ->and($records[0]->output)
        ->toBe(['items' => [1, 2, 3], 'count' => 3])
        ->and($records[1]->output)
        ->toBe(['data' => '0:1/3:F-'])
        ->and($records[2]->output)
        ->toBe(['data' => '1:2/3:--'])
        ->and($records[3]->output)
        ->toBe(['data' => '2:3/3:-L'])
        ->and($records[4]->output)
        ->toBe(['iterations' => 3, 'skipped' => 0])
        ->and($records[5]->output)
        ->toBe(['data' => 'clean:3:0']);
});

it('loops over an earlier step list output and handles empty lists with zero iterations', function (): void {
    $trigger = loop_trigger([
        [
            'handle' => 'seed',
            'type' => 'recording',
            'settings' => ['rows' => [['name' => 'Alpha'], ['name' => 'Beta']]],
        ],
        ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => 'seed.data.rows']],
        ['handle' => 'greet', 'type' => 'transform', 'settings' => ['value' => 'Hi {{ loop.item.name }}']],
        ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ['handle' => 'empty_start', 'type' => 'loopStart', 'settings' => ['items' => '[]']],
        ['handle' => 'never', 'type' => 'transform', 'settings' => ['value' => 'nope']],
        ['handle' => 'empty_end', 'type' => 'loopEnd', 'settings' => []],
    ]);

    $run = app(Runner::class)->run($trigger);
    $records = $run->steps()->orderBy('position')->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records->pluck('handle')->all())
        ->toBe(['seed', 'loop_start', 'greet', 'greet', 'loop_end', 'empty_start', 'empty_end'])
        ->and($records[2]->output)
        ->toBe(['data' => 'Hi Alpha'])
        ->and($records[3]->output)
        ->toBe(['data' => 'Hi Beta'])
        ->and($records[6]->output)
        ->toBe(['iterations' => 0, 'skipped' => 0]);
});

it('skips only the current iteration when continueIf fails inside a loop', function (): void {
    $trigger = loop_trigger([
        ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '1..4']],
        ['handle' => 'even_only', 'type' => 'continueIf', 'settings' => ['expression' => 'loop.item % 2 == 0']],
        ['handle' => 'record', 'type' => 'transform', 'settings' => ['value' => 'even:{{ loop.item }}']],
        ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        [
            'handle' => 'summary',
            'type' => 'transform',
            'settings' => ['value' => 'done:{{ loop_end.data.iterations }}/{{ loop_end.data.skipped }}'],
        ],
    ]);

    $run = app(Runner::class)->run($trigger);
    $records = $run->steps()->orderBy('position')->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records->pluck('handle')->all())
        ->toBe([
            'loop_start',
            'even_only',
            'even_only',
            'record',
            'even_only',
            'even_only',
            'record',
            'loop_end',
            'summary',
        ])
        ->and($records[3]->output)
        ->toBe(['data' => 'even:2'])
        ->and($records[6]->output)
        ->toBe(['data' => 'even:4'])
        ->and($records[7]->output)
        ->toBe(['iterations' => 2, 'skipped' => 2])
        ->and($records[8]->output)
        ->toBe(['data' => 'done:2/2']);
});

it('fails the whole run when a step inside a loop fails', function (): void {
    $trigger = loop_trigger([
        ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '1..3']],
        ['handle' => 'boom', 'type' => 'failing', 'settings' => []],
        ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ['handle' => 'after', 'type' => 'recording', 'settings' => []],
    ]);

    $run = app(Runner::class)->run($trigger);
    $records = $run->steps()->orderBy('position')->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Failed)
        ->and($run->error)
        ->toBe('Step failed.')
        ->and($records->pluck('handle')->all())
        ->toBe(['loop_start', 'boom']);
});

it('rejects invalid loop items, maxIterations caps and unclosed loops', function (
    array $steps,
    string $expectedError,
): void {
    $run = app(Runner::class)->run(loop_trigger($steps));

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe($expectedError);
})->with([
    'exceeds custom maxIterations' => [
        [
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '1..5', 'maxIterations' => 3]],
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ],
        'Loop items (5) exceed the maximum of 3 iterations.',
    ],
    'invalid maxIterations' => [
        [
            [
                'handle' => 'loop_start',
                'type' => 'loopStart',
                'settings' => ['items' => '1..2', 'maxIterations' => '0'],
            ],
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ],
        'Max iterations must be a positive integer.',
    ],
    'empty expression' => [
        [
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '   ']],
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ],
        'Loop items expression cannot be empty.',
    ],
    'non-list expression' => [
        [
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '"hello"']],
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ],
        'Loop items expression must evaluate to a list.',
    ],
    'unclosed loop in storage' => [
        [
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '1..2']],
        ],
        'Loop start must have a matching loop end.',
    ],
    'orphan loop end in storage' => [
        [
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ],
        'Loop end must follow a loop start.',
    ],
    'nested loop in storage' => [
        [
            ['handle' => 'outer_start', 'type' => 'loopStart', 'settings' => ['items' => '1..2']],
            ['handle' => 'inner_start', 'type' => 'loopStart', 'settings' => ['items' => '1..2']],
            ['handle' => 'inner_end', 'type' => 'loopEnd', 'settings' => []],
            ['handle' => 'outer_end', 'type' => 'loopEnd', 'settings' => []],
        ],
        'Nested loops are not supported.',
    ],
]);

it('falls back to plugin defaultLoopMaxIterations when maxIterations is omitted and supports dry runs', function (): void {
    $settings = Settings::current();
    $previous = $settings->defaultLoopMaxIterations;
    $settings->defaultLoopMaxIterations = 2;

    try {
        $exceedsDefault = loop_trigger([
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '1..3', 'maxIterations' => '']],
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ]);

        $failedRun = app(Runner::class)->run($exceedsDefault);

        expect($failedRun->status)
            ->toBe(RunStatus::Failed)
            ->and($failedRun->error)
            ->toBe('Loop items (3) exceed the maximum of 2 iterations.');

        $dryTrigger = loop_trigger([
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '1..2']],
            ['handle' => 'item', 'type' => 'transform', 'settings' => ['value' => 'dry:{{ loop.item }}']],
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ]);

        $dryRun = app(Runner::class)->dryRun($dryTrigger);
        $records = $dryRun->steps()->orderBy('position')->orderBy('id')->get();

        expect($dryRun->status)
            ->toBe(RunStatus::Succeeded)
            ->and($dryRun->dryRun)
            ->toBeTrue()
            ->and($records[1]->output)
            ->toBe(['data' => 'dry:1'])
            ->and($records[2]->output)
            ->toBe(['data' => 'dry:2'])
            ->and($records[3]->output)
            ->toBe(['iterations' => 2, 'skipped' => 0]);
    } finally {
        $settings->defaultLoopMaxIterations = $previous;
    }
});

it('caps step maxIterations at the hard ceiling and EntryWriteScope handles array entries without crashing', function (): void {
    $trigger = loop_trigger([
        [
            'handle' => 'loop_start',
            'type' => 'loopStart',
            'settings' => ['items' => '1..2', 'maxIterations' => 100_000],
        ],
        ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
    ]);

    $run = app(Runner::class)->run($trigger);

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toContain('cannot exceed');

    $writes = \aodihis\craftpipeline\Data\EntryWriteScope::forSteps([
        ['handle' => 'upd', 'type' => 'updateEntry', 'settings' => ['entries' => [1, 2], 'publish' => true]],
    ], [new \aodihis\craftpipeline\Data\EntryTriggerScope(0, TriggerType::EntrySaved, [], [], [])]);

    expect($writes)->toHaveCount(1);
});
