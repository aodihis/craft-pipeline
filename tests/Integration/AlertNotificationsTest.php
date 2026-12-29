<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Events\PipelinePaused;
use aodihis\craftpipeline\Events\RunFailed;
use aodihis\craftpipeline\Mail\PipelineMessage;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\CircuitBreaker;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Tests\Support\FailingStep;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    app(Steps::class)->register(FailingStep::class);
    Mail::fake();
});

afterEach(function (): void {
    $defaults = new Settings();
    $settings = Settings::current();
    $settings->alertEmails = $defaults->alertEmails;
    $settings->notifyOnRunFailure = $defaults->notifyOnRunFailure;
    $settings->maxFailures = $defaults->maxFailures;
});

it('dispatches RunFailed and PipelinePaused events on live failures and breaker trips, but not on dry runs', function (): void {
    Settings::current()->maxFailures = 2;

    $failedEvents = [];
    $pausedEvents = [];

    Event::listen(RunFailed::class, static function (RunFailed $event) use (&$failedEvents): void {
        $failedEvents[] = $event;
    });

    Event::listen(PipelinePaused::class, static function (PipelinePaused $event) use (&$pausedEvents): void {
        $pausedEvents[] = $event;
    });

    $pipeline = Pipeline::query()->create([
        'name' => 'Alerted Flow',
        'enabled' => true,
        'steps' => [['handle' => 'boom', 'type' => 'failing', 'settings' => []]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $runner = app(Runner::class);

    $runner->dryRun($trigger);

    expect($failedEvents)->toHaveCount(0)->and($pausedEvents)->toHaveCount(0);

    $runner->run($trigger);
    $runner->run($trigger);

    expect($failedEvents)
        ->toHaveCount(2)
        ->and($failedEvents[0]->pipeline->id)
        ->toBe($pipeline->id)
        ->and($pausedEvents)
        ->toHaveCount(1)
        ->and($pausedEvents[0]->automatic)
        ->toBeTrue()
        ->and($pausedEvents[0]->reason)
        ->toContain('2 consecutive failures');
});

it('emails configured alert recipients on automatic pauses and optionally on every failed live run', function (): void {
    Settings::current()->maxFailures = 2;
    Settings::current()->alertEmails = 'ops@example.com, dev@example.com';
    Settings::current()->notifyOnRunFailure = false;

    $pipeline = Pipeline::query()->create([
        'name' => 'Checkout Sync',
        'enabled' => true,
        'steps' => [['handle' => 'boom', 'type' => 'failing', 'settings' => []]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $runner = app(Runner::class);

    app(CircuitBreaker::class)->pause($pipeline, 'Manual maintenance');
    Mail::assertNothingSent();

    app(CircuitBreaker::class)->resume($pipeline);

    $runner->run($trigger);
    Mail::assertNothingSent();

    $runner->run($trigger);

    Mail::assertSent(PipelineMessage::class, 1);

    Mail::assertSent(
        PipelineMessage::class,
        static fn(PipelineMessage $mail): bool => (
            $mail->hasTo('ops@example.com')
            && $mail->hasTo('dev@example.com')
            && str_contains($mail->mailSubject, 'Auto-paused: Checkout Sync')
            && str_contains($mail->body, '2 consecutive failures')
        ),
    );

    Mail::fake();
    Settings::current()->notifyOnRunFailure = true;
    app(CircuitBreaker::class)->resume($pipeline);

    $runner->run($trigger);

    Mail::assertSent(
        PipelineMessage::class,
        static fn(PipelineMessage $mail): bool => (
            $mail->hasTo('ops@example.com')
            && str_contains($mail->mailSubject, 'failed: Checkout Sync')
            && str_contains($mail->body, 'Step failed.')
        ),
    );
});

it('resolves alert emails from environment variables', function (): void {
    putenv('PIPE_ALERT_LIST=oncall@example.com');

    try {
        Settings::current()->alertEmails = '$PIPE_ALERT_LIST';
        Settings::current()->maxFailures = 1;

        $pipeline = Pipeline::query()->create([
            'name' => 'Env Alert Flow',
            'enabled' => true,
            'steps' => [['handle' => 'boom', 'type' => 'failing', 'settings' => []]],
        ]);

        $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
        app(Runner::class)->run($trigger);

        Mail::assertSent(PipelineMessage::class, static fn(PipelineMessage $mail): bool => $mail->hasTo(
            'oncall@example.com',
        ));
    } finally {
        putenv('PIPE_ALERT_LIST');
    }
});
