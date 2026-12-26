<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Runner;

it('continues when expression is truthy and stops cleanly without tripping the breaker when falsy', function (): void {
    $passing = Pipeline::query()->create([
        'name' => 'Pass gate',
        'enabled' => true,
        'steps' => [
            ['handle' => 'check', 'type' => 'continueIf', 'settings' => ['expression' => "manual.type == 'manual'"]],
            ['handle' => 'after', 'type' => 'transform', 'settings' => ['value' => 'continued']],
        ],
    ]);

    $passRun = app(Runner::class)->run($passing->triggers()->create(['type' => TriggerType::Manual]));
    $passRecords = $passRun->steps()->orderBy('id')->get();

    expect($passRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($passRecords->pluck('handle')->all())
        ->toBe(['check', 'after'])
        ->and($passRecords[0]->output)
        ->toBe(['passed' => true])
        ->and($passRecords[1]->output)
        ->toBe(['value' => 'continued']);

    $settings = Settings::current();
    $originalMaxFailures = $settings->maxFailures;
    $settings->maxFailures = 1;

    try {
        $stopping = Pipeline::query()->create([
            'name' => 'Stop gate',
            'enabled' => true,
            'steps' => [
                ['handle' => 'check', 'type' => 'continueIf', 'settings' => ['expression' => '1 == 2']],
                ['handle' => 'never', 'type' => 'transform', 'settings' => ['value' => 'unreachable']],
            ],
        ]);

        $stopRun = app(Runner::class)->run($stopping->triggers()->create(['type' => TriggerType::Manual]));
        $stopRecords = $stopRun->steps()->orderBy('id')->get();

        expect($stopRun->status)
            ->toBe(RunStatus::Succeeded)
            ->and($stopRecords)
            ->toHaveCount(1)
            ->and($stopRecords[0]->output)
            ->toBe(['passed' => false])
            ->and($stopping->fresh()->pausedAt)
            ->toBeNull();
    } finally {
        $settings->maxFailures = $originalMaxFailures;
    }
});

it('evaluates full Twig templates with if/else statements and respects them during dry runs', function (): void {
    $passing = Pipeline::query()->create([
        'name' => 'Complex Twig pass',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'check',
                'type' => 'continueIf',
                'settings' => ['expression' => '{% if 2 > 1 %}true{% else %}false{% endif %}'],
            ],
            ['handle' => 'out', 'type' => 'transform', 'settings' => ['value' => 'reached']],
        ],
    ]);

    $passingRun = app(Runner::class)->run($passing->triggers()->create(['type' => TriggerType::Manual]));

    $stopping = Pipeline::query()->create([
        'name' => 'Complex Twig stop',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'check',
                'type' => 'continueIf',
                'settings' => ['expression' => '{% if 1 > 2 %}true{% else %}false{% endif %}'],
            ],
            ['handle' => 'out', 'type' => 'transform', 'settings' => ['value' => 'unreachable']],
        ],
    ]);

    $stoppingDryRun = app(Runner::class)->dryRun($stopping->triggers()->create(['type' => TriggerType::Manual]));

    expect($passingRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($passingRun->steps()->where('handle', 'out')->first()?->output)
        ->toBe(['value' => 'reached'])
        ->and($stoppingDryRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($stoppingDryRun->steps()->where('handle', 'out')->exists())
        ->toBeFalse();
});

it('fails when expression is empty or missing', function (array $settings): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Empty condition',
        'enabled' => true,
        'steps' => [['handle' => 'check', 'type' => 'continueIf', 'settings' => $settings]],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe('Expression cannot be empty.');
})->with([
    'whitespace expression' => [['expression' => '   ']],
    'missing expression' => [[]],
]);
