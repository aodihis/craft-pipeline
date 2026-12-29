<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\CircuitBreaker;
use aodihis\craftpipeline\Services\TriggerDispatcher;
use aodihis\craftpipeline\Steps\LoopStartStep;
use CraftCms\Cms\Cms;
use CraftCms\Cms\Support\Facades\Plugins;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

it('validates settings rules and rejects invalid bounds', function (
    array $overrides,
    bool $valid,
    array $errorKeys,
): void {
    $settings = new Settings($overrides);

    expect($settings->validate())->toBe($valid);

    foreach ($errorKeys as $key) {
        expect($settings->errors()->has($key))->toBeTrue();
    }
})->with([
    'defaults' => [[], true, []],
    'zero disables caps and pruning' => [
        [
            'runsPerHour' => 0,
            'tokensPerDay' => 0,
            'maxFailures' => 0,
            'entryCooldownSeconds' => 0,
            'pruneDays' => 0,
        ],
        true,
        [],
    ],
    'zero loop iterations rejected' => [['defaultLoopMaxIterations' => 0], false, ['defaultLoopMaxIterations']],
    'zero http timeout rejected' => [['httpTimeoutSeconds' => 0], false, ['httpTimeoutSeconds']],
    'negative run cap rejected' => [['runsPerHour' => -1], false, ['runsPerHour']],
    'custom queue name accepted' => [['queueName' => 'pipeline'], true, []],
    'blank queue name accepted' => [['queueName' => ''], true, []],
    'too long queue name rejected' => [['queueName' => str_repeat('a', times: 256)], false, ['queueName']],
    'valid comma alert emails accepted' => [['alertEmails' => 'ops@example.com, dev@example.com'], true, []],
    'env alert emails accepted' => [['alertEmails' => '$PIPELINE_ALERTS'], true, []],
    'invalid alert email rejected' => [['alertEmails' => 'ops@example.com, not-an-email'], false, ['alertEmails']],
    'job timeout within bounds accepted' => [['jobTimeoutSeconds' => 600], true, []],
    'job timeout below minimum rejected' => [['jobTimeoutSeconds' => 5], false, ['jobTimeoutSeconds']],
    'job timeout above maximum rejected' => [['jobTimeoutSeconds' => 3601], false, ['jobTimeoutSeconds']],
]);

it('saves plugin settings and applies them to guards and loop steps', function (): void {
    $plugin = Plugin::getInstance();

    expect(Plugins::savePluginSettings($plugin, [
        'runsPerHour' => 1,
        'tokensPerDay' => 500,
        'maxFailures' => 2,
        'entryCooldownSeconds' => 0,
        'defaultLoopMaxIterations' => 2,
        'httpTimeoutSeconds' => 5,
        'pruneDays' => 7,
        'enableMcp' => true,
    ]))->toBeTrue();

    expect(Settings::current()->runsPerHour)
        ->toBe(1)
        ->and(Settings::current()->defaultLoopMaxIterations)
        ->toBe(2)
        ->and(Settings::current()->pruneDays)
        ->toBe(7)
        ->and(Settings::current()->enableMcp)
        ->toBeTrue();

    $pipeline = Pipeline::query()->create(['name' => 'Capped', 'enabled' => true, 'steps' => []]);
    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Succeeded,
            'startedAt' => now(),
        ]);

    expect(app(CircuitBreaker::class)->withinCaps($pipeline))->toBeFalse();

    $context = new RunContext(trigger: TriggerType::Manual);

    expect(static fn() => app(LoopStartStep::class)->run($context, ['items' => '[1, 2, 3]']))
        ->toThrow(InvalidArgumentException::class, 'maximum of 2 iterations');
});

it('prunes runs older than the retention window and registers the daily pruning schedule', function (): void {
    $pipeline = Pipeline::query()->create(['name' => 'PruneTest', 'enabled' => true, 'steps' => []]);
    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $old = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Succeeded,
            'startedAt' => now()->subDays(40),
        ]);

    DB::table('pipe_runs')
        ->where('id', $old->id)
        ->update(['dateCreated' => now()->subDays(40)]);

    $recent = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Succeeded,
            'startedAt' => now()->subDays(5),
        ]);

    $events = collect(app(Schedule::class)->events())
        ->filter(
            static fn(mixed $event): bool => (
                $event instanceof CallbackEvent
                && $event->description === 'pipeline:prune-runs'
            ),
        );

    expect($events)->toHaveCount(1);

    $event = $events->first();

    expect($event->expression)->toBe('0 0 * * *');

    $plugin = Plugin::getInstance();

    expect(Plugins::savePluginSettings($plugin, ['pruneDays' => 0]))->toBeTrue();

    $event->run(app());

    expect(Run::query()->find($old->id))->not->toBeNull();

    expect(Plugins::savePluginSettings($plugin, ['pruneDays' => 30]))->toBeTrue();

    $event->run(app());

    expect(Run::query()->find($old->id))->toBeNull()->and(Run::query()->find($recent->id))->not->toBeNull();
});

it('dispatches pipeline jobs to Craft default queue or configured queueName including env vars', function (): void {
    Queue::fake();

    $plugin = Plugin::getInstance();
    $pipeline = Pipeline::query()->create(['name' => 'Queued', 'enabled' => true, 'steps' => []]);
    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $dispatcher = app(TriggerDispatcher::class);

    $dispatcher->dispatch($trigger);

    Queue::assertPushedOn(Cms::config()->queue->name, RunPipeline::class);

    Queue::fake();

    expect(Plugins::savePluginSettings($plugin, [
        'queueName' => '  pipeline-jobs  ',
        'jobTimeoutSeconds' => 900,
    ]))->toBeTrue();

    $dispatcher->dispatch($trigger);

    Queue::assertPushedOn(
        'pipeline-jobs',
        RunPipeline::class,
        static fn(RunPipeline $job): bool => $job->timeout === 900,
    );

    Queue::fake();
    putenv('PIPELINE_TEST_QUEUE=env-pipeline');

    try {
        expect(Plugins::savePluginSettings($plugin, ['queueName' => '$PIPELINE_TEST_QUEUE']))->toBeTrue();

        $dispatcher->dispatch($trigger);

        Queue::assertPushedOn('env-pipeline', RunPipeline::class);
    } finally {
        putenv('PIPELINE_TEST_QUEUE');
    }
});
