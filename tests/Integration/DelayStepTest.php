<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\RunProgress;
use aodihis\craftpipeline\Data\TargetLock;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\AlertNotifier;
use aodihis\craftpipeline\Services\LoopGuard;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\RunRetrier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('suspends a run as Waiting, dispatches a delayed resume job, and resumes the same run cleanly', function (): void {
    Queue::fake();
    config()->set('queue.default', 'database');

    $now = CarbonImmutable::parse('2026-12-30T12:00:00+00:00')->setTimezone(date_default_timezone_get());
    CarbonImmutable::setTestNow($now);
    $expectedResumeAt = $now->addMinutes(2)->toIso8601String();

    $pipeline = Pipeline::query()->create([
        'name' => 'Delayed workflow',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'before',
                'type' => 'transform',
                'settings' => ['value' => 'hello {{ manual.data.who }}'],
            ],
            [
                'handle' => 'pause_step',
                'type' => 'delay',
                'settings' => ['amount' => '2', 'unit' => 'minutes'],
            ],
            [
                'handle' => 'after',
                'type' => 'transform',
                'settings' => ['value' => '{{ before.data }} -> {{ manual.data.who }} @ {{ pause_step.data.seconds }}'],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);
    TargetLock::claimActive((int) $pipeline->id, 'user:55');

    $initialRun = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Queued,
            'chainId' => 'delay-chain-1',
            'depth' => 1,
        ])
        ->withTriggerPayload(['who' => 'Ada', 'userId' => 55]);

    $waitingRun = app(Runner::class)->run($trigger, run: $initialRun);
    $waitingRun->load(['pipeline', 'steps' => static fn($query) => $query->orderBy('position')]);
    $originalStartedAt = $waitingRun->startedAt?->toIso8601String();

    expect($waitingRun->status)
        ->toBe(RunStatus::Waiting)
        ->and($waitingRun->finishedAt)
        ->toBeNull()
        ->and(Cache::has("pipe:active:{$pipeline->id}:user:55"))
        ->toBeFalse()
        ->and(app(RunRetrier::class)->retryBlockedReason($waitingRun))
        ->toContain('still in progress')
        ->and(RunProgress::forRun($waitingRun))
        ->toBe([
            'label' => "Waiting until {$expectedResumeAt}…",
            'percent' => 33,
        ])
        ->and($waitingRun->steps)
        ->toHaveCount(2)
        ->and($waitingRun->steps[1]->status)
        ->toBe('waiting')
        ->and($waitingRun->steps[1]->output)
        ->toBe([
            'seconds' => 120,
            'resumeAt' => $expectedResumeAt,
            'delayed' => true,
        ]);

    $resumedJob = null;

    Queue::assertPushed(RunPipeline::class, static function (RunPipeline $job) use ($waitingRun, &$resumedJob): bool {
        $resumedJob = $job;

        return (
            $job->runId === $waitingRun->id
            && $job->delay === 120
            && $job->resumeAfterHandle === 'pause_step'
            && $job->triggerData === ['who' => 'Ada', 'userId' => 55]
        );
    });

    CarbonImmutable::setTestNow($now->addMinutes(2));

    expect($resumedJob)->toBeInstanceOf(RunPipeline::class);
    $resumedJob->handle(app(Runner::class));

    $resumedJob->handle(app(Runner::class));

    $waitingRun->refresh();
    $steps = $waitingRun->steps()->orderBy('position')->orderBy('id')->get();

    expect($waitingRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($waitingRun->startedAt?->toIso8601String())
        ->toBe($originalStartedAt)
        ->and($waitingRun->finishedAt)
        ->not
        ->toBeNull()
        ->and($steps)
        ->toHaveCount(3)
        ->and($steps[0]->position)
        ->toBe(0)
        ->and($steps[1]->position)
        ->toBe(1)
        ->and($steps[1]->status)
        ->toBe('succeeded')
        ->and($steps[1]->output['resumedAt'])
        ->toBe($expectedResumeAt)
        ->and($steps[2]->position)
        ->toBe(2)
        ->and($steps[2]->output)
        ->toBe(['data' => 'hello Ada -> Ada @ 120']);
});

it('supports multiple delay steps and safe step positions after an earlier loop', function (): void {
    Queue::fake();
    config()->set('queue.default', 'database');

    $pipeline = Pipeline::query()->create([
        'name' => 'Loop then multi delay',
        'enabled' => true,
        'steps' => [
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '[1, 2]']],
            ['handle' => 'echo_item', 'type' => 'transform', 'settings' => ['value' => 'item-{{ loop.item }}']],
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
            ['handle' => 'delay_one', 'type' => 'delay', 'settings' => ['amount' => 5, 'unit' => 'seconds']],
            [
                'handle' => 'middle',
                'type' => 'transform',
                'settings' => ['value' => 'mid-{{ loop_end.data.iterations }}'],
            ],
            ['handle' => 'delay_two', 'type' => 'delay', 'settings' => ['amount' => 10, 'unit' => 'seconds']],
            ['handle' => 'finish', 'type' => 'transform', 'settings' => ['value' => '{{ middle.data }}:done']],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);

    expect($run->status)->toBe(RunStatus::Waiting);

    $jobs = Queue::pushed(RunPipeline::class);
    expect($jobs)->toHaveCount(1);
    $jobs[0]->handle(app(Runner::class));

    $run->refresh();
    expect($run->status)->toBe(RunStatus::Waiting);

    $jobs = Queue::pushed(RunPipeline::class);
    expect($jobs)->toHaveCount(2);
    $jobs[1]->handle(app(Runner::class));

    $run->refresh();
    $steps = $run->steps()->orderBy('position')->orderBy('id')->get();
    $positions = $steps->pluck('position')->all();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($positions)
        ->toBe(range(0, count($positions) - 1))
        ->and($steps->last()->handle)
        ->toBe('finish')
        ->and($steps->last()->output)
        ->toBe(['data' => 'mid-2:done']);
});

it('resumes immediately with a note on the sync queue driver without overwriting status back to Waiting', function (): void {
    config()->set('queue.default', 'sync');

    $pipeline = Pipeline::query()->create([
        'name' => 'Sync delay',
        'enabled' => true,
        'steps' => [
            ['handle' => 'wait_briefly', 'type' => 'delay', 'settings' => ['amount' => 30, 'unit' => 'seconds']],
            ['handle' => 'after', 'type' => 'transform', 'settings' => ['value' => 'continued']],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);
    $steps = $run->steps()->orderBy('position')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($steps)
        ->toHaveCount(2)
        ->and($steps[0]->status)
        ->toBe('succeeded')
        ->and($steps[0]->output['note'])
        ->toBe('Queue driver is sync; resumed immediately without waiting.')
        ->and($steps[1]->output)
        ->toBe(['data' => 'continued']);
});

it(
    'does not block new overlapping runs while an earlier run is Waiting and marks waiting runs failed on pipeline disable or job failure',
    function (): void {
        Queue::fake();
        config()->set('queue.default', 'database');

        $pipeline = Pipeline::query()->create([
            'name' => 'Overlap and cancel test',
            'enabled' => true,
            'steps' => [
                ['handle' => 'wait', 'type' => 'delay', 'settings' => ['amount' => 60, 'unit' => 'seconds']],
                ['handle' => 'after', 'type' => 'transform', 'settings' => ['value' => 'ok']],
            ],
        ]);

        $trigger = $pipeline
            ->triggers()
            ->create([
                'handle' => 'schedule',
                'type' => TriggerType::Schedule,
                'settings' => ['frequency' => 'hourly'],
            ]);

        $waitingRun = app(Runner::class)->run($trigger);

        expect($waitingRun->status)
            ->toBe(RunStatus::Waiting)
            ->and(RunStatus::Waiting->label())
            ->toBe('Waiting')
            ->and(RunStatus::Waiting->badgeFill())
            ->toBe('sky')
            ->and(RunStatus::Waiting->isInProgress())
            ->toBeTrue()
            ->and(app(LoopGuard::class)->allow($trigger))
            ->toBeTrue();

        $pipeline->update(['enabled' => false]);
        $jobs = Queue::pushed(RunPipeline::class);
        $jobs[0]->handle(app(Runner::class));

        $waitingRun->refresh();

        expect($waitingRun->status)->toBe(RunStatus::Failed)->and($waitingRun->error)->toContain('disabled');

        $pipeline->update(['enabled' => true]);
        $secondRun = app(Runner::class)->run($trigger);
        app(AlertNotifier::class)->markJobFailed($secondRun->id, 'Worker crashed');
        $secondRun->refresh();

        expect($secondRun->status)->toBe(RunStatus::Failed)->and($secondRun->error)->toBe('Worker crashed');

        $thirdRun = app(Runner::class)->run($trigger);
        $pipeline->update(['steps' => [['handle' => 'after', 'type' => 'transform', 'settings' => ['value' => 'ok']]]]);
        $latestJobs = Queue::pushed(RunPipeline::class);
        $latestJobs->last()->handle(app(Runner::class));
        $thirdRun->refresh();

        expect($thirdRun->status)
            ->toBe(RunStatus::Failed)
            ->and($thirdRun->error)
            ->toContain('Delay step no longer exists');
    },
);

it('supports until timestamps and previews dry run without suspending', function (): void {
    Queue::fake();

    $now = CarbonImmutable::parse('2026-12-30T10:00:00+00:00');
    CarbonImmutable::setTestNow($now);

    $pipeline = Pipeline::query()->create([
        'name' => 'Dry run delay',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'wait_until',
                'type' => 'delay',
                'settings' => ['until' => '{{ manual.data.when }}'],
            ],
            [
                'handle' => 'after',
                'type' => 'transform',
                'settings' => ['value' => 'previewed {{ wait_until.data.seconds }}'],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);
    $dryRun = app(Runner::class)->dryRun($trigger, triggerPayload: ['when' => '2026-12-30T10:05:00+00:00']);
    $steps = $dryRun->steps()->orderBy('position')->get();

    expect($dryRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($steps)
        ->toHaveCount(2)
        ->and($steps[0]->output)
        ->toBe([
            'dryRun' => true,
            'seconds' => 300,
            'resumeAt' => '2026-12-30T10:05:00+00:00',
            'delayed' => false,
        ])
        ->and($steps[1]->output)
        ->toBe(['data' => 'previewed 300']);

    Queue::assertNothingPushed();
});

it('enforces delay bounds, maxDelaySeconds setting, and forbids delay inside loops', function (): void {
    $now = CarbonImmutable::parse('2026-12-30T10:00:00+00:00');
    CarbonImmutable::setTestNow($now);

    $invalidCases = [
        [['amount' => 0, 'unit' => 'seconds'], 'Delay amount must be a positive integer'],
        [['amount' => 1, 'unit' => 'weeks'], 'Unsupported delay unit'],
        [['amount' => 8, 'unit' => 'days'], 'exceeds maximum allowed duration'],
        [['until' => '2026-12-30T09:59:00+00:00'], 'Delay timestamp must be in the future'],
        [['until' => '2027-02-01T00:00:00+00:00'], 'exceeds maximum allowed duration'],
        [['until' => 'not-a-date'], 'Invalid delay timestamp'],
    ];

    foreach ($invalidCases as [$settings, $expectedError]) {
        $badPipeline = Pipeline::query()->create([
            'name' => 'Bad delay ' . $expectedError,
            'enabled' => true,
            'steps' => [['handle' => 'wait', 'type' => 'delay', 'settings' => $settings]],
        ]);

        $badTrigger = $badPipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);
        $failed = app(Runner::class)->dryRun($badTrigger);

        expect($failed->status)->toBe(RunStatus::Failed)->and($failed->error)->toContain($expectedError);
    }

    $settings = Settings::current();
    $originalMax = $settings->maxDelaySeconds;
    $settings->maxDelaySeconds = 60;

    try {
        $capPipeline = Pipeline::query()->create([
            'name' => 'Custom max delay',
            'enabled' => true,
            'steps' => [['handle' => 'wait', 'type' => 'delay', 'settings' => ['amount' => 2, 'unit' => 'minutes']]],
        ]);

        $capTrigger = $capPipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);
        $capped = app(Runner::class)->dryRun($capTrigger);

        expect($capped->status)->toBe(RunStatus::Failed)->and($capped->error)->toContain('60 seconds');
    } finally {
        $settings->maxDelaySeconds = $originalMax;
    }

    expect(static fn() => app(Pipelines::class)->save(null, [
        'name' => 'Delay inside loop',
        'enabled' => true,
        'triggers' => [['type' => 'manual']],
        'steps' => [
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '[1, 2]']],
            ['handle' => 'wait', 'type' => 'delay', 'settings' => ['amount' => 5, 'unit' => 'seconds']],
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ],
    ]))
        ->toThrow(InvalidArgumentException::class, 'Delay steps are not supported inside loops.');
});
