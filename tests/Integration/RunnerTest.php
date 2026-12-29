<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Events\StepExecuted;
use aodihis\craftpipeline\Events\StepExecuting;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Tests\Support\FailingStep;
use aodihis\craftpipeline\Tests\Support\HookedStep;
use aodihis\craftpipeline\Tests\Support\RecordingStep;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $steps = app(Steps::class);
    $steps->register(RecordingStep::class);
    $steps->register(FailingStep::class);
    $steps->register(HookedStep::class);
    app()->instance(HookedStep::class, new HookedStep());
});

/**
 * Creates a pipeline with the given step definitions and returns its manual trigger.
 *
 * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
 */
function trigger_with(array $steps): Trigger
{
    $pipeline = Pipeline::query()->create(['name' => 'Test', 'enabled' => true, 'steps' => $steps]);

    return $pipeline->triggers()->create(['type' => TriggerType::Manual]);
}

it('runs every step in order and records them', function (): void {
    $trigger = trigger_with([
        ['handle' => 'one', 'type' => 'recording', 'settings' => ['x' => 1]],
        ['handle' => 'two', 'type' => 'recording', 'settings' => ['y' => 2]],
    ]);

    $run = app(Runner::class)->run($trigger, 42);

    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($run->entryId)
        ->toBe(42)
        ->and($run->finishedAt)
        ->not
        ->toBeNull()
        ->and($records->pluck('handle')->all())
        ->toBe(['one', 'two'])
        ->and($records[0]->output)
        ->toBe(['x' => 1])
        ->and($records[1]->input)
        ->toBe(['y' => 2]);
});

it('succeeds with no steps', function (): void {
    $run = app(Runner::class)->run(trigger_with([]));

    expect($run->status)->toBe(RunStatus::Succeeded)->and($run->entryId)->toBeNull();
});

it('fails the run and stops at the first failing step', function (): void {
    $trigger = trigger_with([
        ['handle' => 'bad', 'type' => 'failing', 'settings' => []],
        ['handle' => 'never', 'type' => 'recording', 'settings' => []],
    ]);

    $run = app(Runner::class)->run($trigger);

    $records = $run->steps()->get();

    expect($run->status)
        ->toBe(RunStatus::Failed)
        ->and($run->error)
        ->toBe('Step failed.')
        ->and($records)
        ->toHaveCount(1)
        ->and($records[0]->error)
        ->toBe('Step failed.');
});

it('fails the run for an unregistered step type', function (): void {
    $run = app(Runner::class)->run(trigger_with([['handle' => 'x', 'type' => 'ghost', 'settings' => []]]));

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe('No step is registered for type "ghost".');
});

it('runs a pipeline from the queued job', function (): void {
    $trigger = trigger_with([['handle' => 'one', 'type' => 'recording', 'settings' => []]]);

    $job = new RunPipeline($trigger->id, 5);
    $job->handle(app(Runner::class));

    $runs = $trigger->pipeline->runs();

    expect($runs->count())
        ->toBe(1)
        ->and($runs->first()->entryId)
        ->toBe(5)
        ->and($runs->first()->triggerId)
        ->toBe($trigger->id);
});

it('resumes a failed run from the failed step and seeds prior step outputs', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Resumable',
        'enabled' => true,
        'steps' => [
            ['handle' => 'first', 'type' => 'transform', 'settings' => ['value' => 'hello']],
            ['handle' => 'second', 'type' => 'failing', 'settings' => []],
            [
                'handle' => 'third',
                'type' => 'transform',
                'settings' => ['value' => '{{ first.data }}-{{ second.data }}'],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $failedRun = app(Runner::class)->run($trigger);

    expect($failedRun->status)->toBe(RunStatus::Failed);

    $pipeline->update([
        'steps' => [
            ['handle' => 'first', 'type' => 'transform', 'settings' => ['value' => '{{ must_not_re_execute }}']],
            ['handle' => 'second', 'type' => 'transform', 'settings' => ['value' => 'world']],
            [
                'handle' => 'third',
                'type' => 'transform',
                'settings' => ['value' => '{{ first.data }}-{{ second.data }}'],
            ],
        ],
    ]);

    $trigger->refresh();
    $resumed = app(Runner::class)->run($trigger, null, null, $failedRun);
    $steps = $resumed->steps()->orderBy('position')->orderBy('id')->get();

    expect($resumed->status)
        ->toBe(RunStatus::Succeeded)
        ->and($steps->pluck('handle')->all())
        ->toBe(['first', 'second', 'third'])
        ->and($steps->pluck('status')->all())
        ->toBe(['skipped', 'succeeded', 'succeeded'])
        ->and($steps[0]->output)
        ->toBe(['data' => 'hello'])
        ->and($steps[2]->output)
        ->toBe(['data' => 'hello-world']);
});

it('backs up to loopStart when resuming a step that failed inside a loop', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'LoopResume',
        'enabled' => true,
        'steps' => [
            ['handle' => 'before', 'type' => 'transform', 'settings' => ['value' => 'seed']],
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '["a", "b"]']],
            ['handle' => 'body', 'type' => 'failing', 'settings' => []],
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $failedRun = app(Runner::class)->run($trigger);

    expect($failedRun->status)->toBe(RunStatus::Failed);

    $pipeline->update([
        'steps' => [
            ['handle' => 'before', 'type' => 'transform', 'settings' => ['value' => '{{ must_not_re_execute }}']],
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '["a", "b"]']],
            [
                'handle' => 'body',
                'type' => 'transform',
                'settings' => ['value' => '{{ before.data }}-{{ loop.item }}'],
            ],
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ],
    ]);

    $trigger->refresh();
    $resumed = app(Runner::class)->run($trigger, null, null, $failedRun);
    $steps = $resumed->steps()->orderBy('position')->orderBy('id')->get();

    expect($resumed->status)
        ->toBe(RunStatus::Succeeded)
        ->and($steps[0]->handle)
        ->toBe('before')
        ->and($steps[0]->status)
        ->toBe('skipped')
        ->and($steps->where('handle', 'body')->pluck('output')->all())
        ->toBe([['data' => 'seed-a'], ['data' => 'seed-b']]);
});

it('fails the resumed run when the original failed step no longer exists', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'RemovedStep',
        'enabled' => true,
        'steps' => [
            ['handle' => 'gone', 'type' => 'failing', 'settings' => []],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $failedRun = app(Runner::class)->run($trigger);

    $pipeline->update(['steps' => [['handle' => 'other', 'type' => 'recording', 'settings' => []]]]);
    $trigger->refresh();

    $resumed = app(Runner::class)->run($trigger, null, null, $failedRun);

    expect($resumed->status)
        ->toBe(RunStatus::Failed)
        ->and($resumed->error)
        ->toBe('Failed step no longer exists in the pipeline.');
});

it('marks a queued retry failed in RunPipeline when resumeFromRunId is missing', function (): void {
    $trigger = trigger_with([['handle' => 'one', 'type' => 'recording', 'settings' => []]]);

    $queued = $trigger
        ->pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Queued,
        ]);

    $job = new RunPipeline($trigger->id, null, $queued->id, 999_999);
    $job->handle(app(Runner::class));

    $queued->refresh();

    expect($queued->status)
        ->toBe(RunStatus::Failed)
        ->and($queued->error)
        ->toBe('Original run to resume from was not found.');
});

it('dispatches StepExecuting and StepExecuted events and applies listener mutations', function (): void {
    $seen = [];

    Event::listen(StepExecuting::class, static function (StepExecuting $event) use (&$seen): void {
        $seen[] = ['before', $event->runStep->handle, $event->step::type(), $event->runStep->run->id];
        $event->settings['added'] = 'from-before';
    });

    Event::listen(StepExecuted::class, static function (StepExecuted $event) use (&$seen): void {
        $seen[] = ['after', $event->runStep->handle, $event->settings, $event->output];
        $event->output['tagged'] = 'from-after';
    });

    $trigger = trigger_with([
        ['handle' => 'first', 'type' => 'recording', 'settings' => ['value' => 'orig']],
        ['handle' => 'second', 'type' => 'transform', 'settings' => ['value' => '{{ first.data.tagged }}']],
    ]);

    $run = app(Runner::class)->run($trigger);
    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[0]->input)
        ->toBe(['value' => 'orig', 'added' => 'from-before'])
        ->and($records[0]->output)
        ->toBe(['value' => 'orig', 'added' => 'from-before', 'tagged' => 'from-after'])
        ->and($records[1]->output['data'])
        ->toBe('from-after')
        ->and($seen[0])
        ->toBe(['before', 'first', 'recording', $run->id])
        ->and($seen[1])
        ->toBe([
            'after',
            'first',
            ['value' => 'orig', 'added' => 'from-before'],
            ['value' => 'orig', 'added' => 'from-before'],
        ]);
});

it('skips step execution when a StepExecuting listener sets isValid to false', function (): void {
    $executedHandles = [];
    $hooked = app(HookedStep::class);

    Event::listen(StepExecuting::class, static function (StepExecuting $event): void {
        if ($event->runStep->handle === 'skip_me') {
            $event->isValid = false;
        }
    });

    Event::listen(StepExecuted::class, static function (StepExecuted $event) use (&$executedHandles): void {
        $executedHandles[] = $event->runStep->handle;
    });

    $trigger = trigger_with([
        ['handle' => 'skip_me', 'type' => 'hooked', 'settings' => ['a' => 1]],
        ['handle' => 'after_skip', 'type' => 'recording', 'settings' => ['b' => 2]],
    ]);

    $run = app(Runner::class)->run($trigger);
    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($hooked->log)
        ->toBe([])
        ->and($executedHandles)
        ->toBe(['after_skip'])
        ->and($records[0]->status)
        ->toBe('skipped')
        ->and($records[0]->output)
        ->toBe(['skipped' => true])
        ->and($records[1]->status)
        ->toBe(RunStatus::Succeeded->value)
        ->and($records[1]->output)
        ->toBe(['b' => 2]);
});

it('does not dispatch StepExecuted when a step throws an exception', function (): void {
    $beforeCount = 0;
    $afterCount = 0;

    Event::listen(StepExecuting::class, static function () use (&$beforeCount): void {
        $beforeCount++;
    });

    Event::listen(StepExecuted::class, static function () use (&$afterCount): void {
        $afterCount++;
    });

    $run = app(Runner::class)->run(trigger_with([['handle' => 'bad', 'type' => 'failing', 'settings' => []]]));

    expect($run->status)->toBe(RunStatus::Failed)->and($beforeCount)->toBe(1)->and($afterCount)->toBe(0);
});

it('runs BaseStep lifecycle hooks in order around step execution and allows beforeRun to cancel', function (): void {
    $hooked = app(HookedStep::class);

    Event::listen(StepExecuting::class, static function () use ($hooked): void {
        $hooked->log[] = 'event:before';
    });

    Event::listen(StepExecuted::class, static function () use ($hooked): void {
        $hooked->log[] = 'event:after';
    });

    $trigger = trigger_with([
        ['handle' => 'normal', 'type' => 'hooked', 'settings' => ['x' => 1]],
        ['handle' => 'cancelled', 'type' => 'hooked', 'settings' => ['cancelInHook' => true]],
    ]);

    $run = app(Runner::class)->run($trigger);
    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($hooked->log)
        ->toBe(['event:before', 'beforeRun', 'run', 'afterRun', 'event:after', 'event:before', 'beforeRun'])
        ->and($records[0]->output)
        ->toBe(['x' => 1, 'fromBeforeHook' => true, 'fromAfterHook' => true])
        ->and($records[1]->status)
        ->toBe('skipped')
        ->and($records[1]->output)
        ->toBe(['skipped' => true]);
});

it('configures RunPipeline with tries=1 and marks stuck runs failed via failed()', function (): void {
    $trigger = trigger_with([['handle' => 'one', 'type' => 'recording', 'settings' => []]]);

    $queued = $trigger
        ->pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Queued,
        ]);

    $job = new RunPipeline($trigger->id, null, $queued->id);

    expect($job->tries)->toBe(1);

    $job->failed(new RuntimeException('Worker timed out'));
    $queued->refresh();

    expect($queued->status)
        ->toBe(RunStatus::Failed)
        ->and($queued->error)
        ->toBe('Worker timed out')
        ->and($queued->finishedAt)
        ->not->toBeNull();
});

it('skips only steps whose runIf Twig condition evaluates to false and continues the pipeline', function (): void {
    $trigger = trigger_with([
        [
            'handle' => 'branch_a',
            'type' => 'recording',
            'settings' => ['label' => 'A', 'runIf' => "manual.type == 'entrySaved'"],
        ],
        [
            'handle' => 'branch_b',
            'type' => 'recording',
            'settings' => ['label' => 'B', 'runIf' => 'branch_a.data.skipped ?? false'],
        ],
        [
            'handle' => 'always_runs',
            'type' => 'transform',
            'settings' => ['value' => '{{ branch_b.data.label }}'],
        ],
    ]);

    $run = app(Runner::class)->run($trigger);
    $records = $run->steps()->orderBy('position')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records)
        ->toHaveCount(3)
        ->and($records[0]->status)
        ->toBe('skipped')
        ->and($records[0]->output)
        ->toBe(['skipped' => true])
        ->and($records[1]->status)
        ->toBe(RunStatus::Succeeded->value)
        ->and($records[1]->output['label'])
        ->toBe('B')
        ->and($records[2]->output['data'])
        ->toBe('B');
});
