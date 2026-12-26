<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Scheduler;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Tests\Support\RecordingStep;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    app(Steps::class)->register(RecordingStep::class);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('sets, preserves and clears nextRunAt when saving triggers', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-21 10:15:00'));

    try {
        $pipelines = app(Pipelines::class);

        $saved = $pipelines->save(null, [
            'name' => 'Hourly sync',
            'enabled' => true,
            'triggers' => [['type' => 'schedule', 'settings' => ['frequency' => 'hourly']]],
            'steps' => [],
        ]);

        $trigger = $saved->triggers->first();

        expect($trigger->nextRunAt?->format('Y-m-d H:i:s'))->toBe('2026-12-21 11:00:00');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-21 11:05:00'));

        $renamed = $pipelines->save($saved, [
            'name' => 'Hourly sync renamed',
            'enabled' => true,
            'triggers' => [['id' => $trigger->id, 'type' => 'schedule', 'settings' => ['frequency' => 'hourly']]],
            'steps' => [],
        ]);

        expect($renamed->triggers->first()->nextRunAt?->format('Y-m-d H:i:s'))->toBe('2026-12-21 11:00:00');

        $changed = $pipelines->save($renamed, [
            'name' => 'Daily sync',
            'enabled' => true,
            'triggers' => [
                ['id' => $trigger->id, 'type' => 'schedule', 'settings' => ['frequency' => 'daily', 'time' => '14:00']],
            ],
            'steps' => [],
        ]);

        expect($changed->triggers->first()->nextRunAt?->format('Y-m-d H:i:s'))->toBe('2026-12-21 14:00:00');

        $manual = $pipelines->save($changed, [
            'name' => 'Manual sync',
            'enabled' => true,
            'triggers' => [['id' => $trigger->id, 'type' => 'manual', 'settings' => []]],
            'steps' => [],
        ]);

        expect($manual->triggers->first()->nextRunAt)->toBeNull();
    } finally {
        CarbonImmutable::setTestNow();
    }
});

it('claims due schedules, records scheduledFor, and advances past missed ticks', function (): void {
    Queue::fake();

    $pipeline = Pipeline::query()->create([
        'name' => 'Hourly report',
        'enabled' => true,
        'steps' => [['handle' => 'rec', 'type' => 'recording', 'settings' => []]],
    ]);

    $dueAt = CarbonImmutable::parse('2026-12-21 10:00:00', 'UTC');

    $trigger = $pipeline
        ->triggers()
        ->create([
            'type' => TriggerType::Schedule,
            'settings' => ['frequency' => 'hourly'],
            'nextRunAt' => $dueAt,
        ]);

    $now = CarbonImmutable::parse('2026-12-21 13:15:00', 'UTC');
    CarbonImmutable::setTestNow($now);
    $count = app(Scheduler::class)->dispatchDue();

    $trigger->refresh();
    $run = $pipeline->runs()->first();

    expect($count)
        ->toBe(1)
        ->and($trigger->nextRunAt?->utc()->format('Y-m-d H:i:s'))
        ->toBe('2026-12-21 14:00:00')
        ->and($run)
        ->not
        ->toBeNull()
        ->and($run->status)
        ->toBe(RunStatus::Queued)
        ->and($run->triggerId)
        ->toBe($trigger->id)
        ->and($run->scheduledFor?->utc()->format('Y-m-d H:i:s'))
        ->toBe('2026-12-21 10:00:00');

    Queue::assertPushed(RunPipeline::class, 1);

    CarbonImmutable::setTestNow($now->addMinute());
    expect(app(Scheduler::class)->dispatchDue())->toBe(0);
});

it('clears nextRunAt after a one-time schedule fires', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'One-off',
        'enabled' => true,
        'steps' => [['handle' => 'rec', 'type' => 'recording', 'settings' => ['tag' => 'once']]],
    ]);

    $dueAt = CarbonImmutable::parse('2026-12-21 10:00:00');

    $trigger = $pipeline
        ->triggers()
        ->create([
            'type' => TriggerType::Schedule,
            'settings' => ['frequency' => 'once', 'runAt' => '2026-12-21T10:00'],
            'nextRunAt' => $dueAt,
        ]);

    CarbonImmutable::setTestNow($dueAt);
    $count = app(Scheduler::class)->dispatchDue();

    $trigger->refresh();
    $run = $pipeline->runs()->first();

    expect($count)->toBe(1)->and($trigger->nextRunAt)->toBeNull()->and($run->status)->toBe(RunStatus::Succeeded);

    CarbonImmutable::setTestNow($dueAt->addHour());
    expect(app(Scheduler::class)->dispatchDue())->toBe(0);
});

it('ignores future, disabled, and paused scheduled pipelines', function (): void {
    Queue::fake();

    $now = CarbonImmutable::parse('2026-12-21 10:00:00', 'UTC');

    $future = Pipeline::query()->create(['name' => 'Future', 'enabled' => true, 'steps' => []]);
    $future
        ->triggers()
        ->create([
            'type' => TriggerType::Schedule,
            'settings' => ['frequency' => 'hourly'],
            'nextRunAt' => $now->addMinute(),
        ]);

    $disabled = Pipeline::query()->create(['name' => 'Disabled', 'enabled' => false, 'steps' => []]);
    $disabled
        ->triggers()
        ->create([
            'type' => TriggerType::Schedule,
            'settings' => ['frequency' => 'hourly'],
            'nextRunAt' => $now->subMinute(),
        ]);

    $paused = Pipeline::query()->create([
        'name' => 'Paused',
        'enabled' => true,
        'pausedAt' => $now->subHour(),
        'steps' => [],
    ]);

    $paused
        ->triggers()
        ->create([
            'type' => TriggerType::Schedule,
            'settings' => ['frequency' => 'hourly'],
            'nextRunAt' => $now->subMinute(),
        ]);

    CarbonImmutable::setTestNow($now);
    expect(app(Scheduler::class)->dispatchDue())->toBe(0);
    Queue::assertNothingPushed();
});

it('skips an overlapping scheduled run while still advancing nextRunAt', function (): void {
    Queue::fake();

    $pipeline = Pipeline::query()->create(['name' => 'Slow job', 'enabled' => true, 'steps' => []]);
    $dueAt = CarbonImmutable::parse('2026-12-21 10:00:00', 'UTC');

    $trigger = $pipeline
        ->triggers()
        ->create([
            'type' => TriggerType::Schedule,
            'settings' => ['frequency' => 'hourly'],
            'nextRunAt' => $dueAt,
        ]);

    $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Running,
            'startedAt' => $dueAt->subMinutes(5),
        ]);

    CarbonImmutable::setTestNow($dueAt);
    $count = app(Scheduler::class)->dispatchDue();

    $trigger->refresh();

    expect($count)
        ->toBe(0)
        ->and($trigger->nextRunAt?->utc()->format('Y-m-d H:i:s'))
        ->toBe('2026-12-21 11:00:00')
        ->and($pipeline->runs()->count())
        ->toBe(1);

    Queue::assertNothingPushed();
});

it('enforces uniqueness on triggerId and scheduledFor as a database backstop', function (): void {
    $pipeline = Pipeline::query()->create(['name' => 'Unique tick', 'enabled' => true, 'steps' => []]);
    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Schedule]);
    $dueAt = CarbonImmutable::parse('2026-12-21 10:00:00', 'UTC');

    $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'scheduledFor' => $dueAt,
            'status' => RunStatus::Queued,
        ]);

    expect(static fn(): Run => $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'scheduledFor' => $dueAt,
            'status' => RunStatus::Queued,
        ]))->toThrow(UniqueConstraintViolationException::class);
});

it('registers the every-minute dispatch task on the Laravel scheduler', function (): void {
    Queue::fake();

    $now = CarbonImmutable::parse('2026-12-21 10:00:00', 'UTC');
    CarbonImmutable::setTestNow($now);

    try {
        $pipeline = Pipeline::query()->create(['name' => 'Scheduled via kernel', 'enabled' => true, 'steps' => []]);
        $pipeline
            ->triggers()
            ->create([
                'type' => TriggerType::Schedule,
                'settings' => ['frequency' => 'hourly'],
                'nextRunAt' => $now,
            ]);

        $events = collect(app(Schedule::class)->events())
            ->filter(
                static fn(mixed $event): bool => (
                    $event instanceof CallbackEvent
                    && $event->description === 'pipeline:dispatch-due-schedules'
                ),
            );

        expect($events)->toHaveCount(1);

        $event = $events->first();

        expect($event->expression)->toBe('* * * * *');

        $event->run(app());

        Queue::assertPushed(RunPipeline::class, 1);
    } finally {
        CarbonImmutable::setTestNow();
    }
});
