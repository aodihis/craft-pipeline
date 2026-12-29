<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\RunPipelineController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\TriggerDispatcher;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('queues a live manual run and returns JSON when requested', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Manual sync',
        'enabled' => true,
        'steps' => [['handle' => 'build', 'type' => 'transform', 'settings' => ['value' => 'ok']]],
    ]);

    $pipeline->triggers()->create(['type' => TriggerType::EntrySaved]);
    $manual = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $request = Request::create('/pipeline/' . $pipeline->id . '/run', 'POST', ['entryId' => 42]);
    $request->headers->set('Accept', 'application/json');

    $response = app(RunPipelineController::class)(
        $request,
        app(Pipelines::class),
        app(TriggerDispatcher::class),
        $pipeline->id,
    );

    expect($response)->toBeInstanceOf(JsonResponse::class);
    $payload = $response->getData(true);
    $run = $pipeline->runs()->first();

    expect($response->getStatusCode())
        ->toBe(200)
        ->and($run)
        ->not
        ->toBeNull()
        ->and($run->triggerId)
        ->toBe($manual->id)
        ->and($run->entryId)
        ->toBe(42)
        ->and($run->dryRun)
        ->toBeFalse()
        ->and($payload)
        ->toBe([
            'id' => $run->id,
            'status' => RunStatus::Queued->value,
            'dryRun' => false,
        ]);
});

it('redirects back to the pipeline index on a form POST', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Index manual',
        'enabled' => true,
        'steps' => [],
    ]);

    $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $request = Request::create('/pipeline/' . $pipeline->id . '/run', 'POST');

    $response = app(RunPipelineController::class)(
        $request,
        app(Pipelines::class),
        app(TriggerDispatcher::class),
        $pipeline->id,
    );

    expect($response)
        ->toBeInstanceOf(RedirectResponse::class)
        ->and($response->getTargetUrl())
        ->toBe(Url::cpUrl('pipeline'))
        ->and($pipeline->runs()->where('dryRun', false)->count())
        ->toBe(1);
});

it('rejects pipelines without a manual trigger, disabled pipelines, paused pipelines, and missing pipelines', function (): void {
    $noManual = Pipeline::query()->create(['name' => 'No manual', 'enabled' => true, 'steps' => []]);
    $noManual->triggers()->create(['type' => TriggerType::EntrySaved]);

    $disabled = Pipeline::query()->create(['name' => 'Disabled', 'enabled' => false, 'steps' => []]);
    $disabled->triggers()->create(['type' => TriggerType::Manual]);

    $paused = Pipeline::query()->create([
        'name' => 'Paused',
        'enabled' => true,
        'steps' => [],
        'pausedAt' => now(),
        'pausedReason' => 'Cap reached',
    ]);

    $paused->triggers()->create(['type' => TriggerType::Manual]);

    $active = Pipeline::query()->create(['name' => 'Active', 'enabled' => true, 'steps' => []]);
    $activeTrigger = $active->triggers()->create(['type' => TriggerType::Manual]);
    $active
        ->runs()
        ->create([
            'triggerId' => $activeTrigger->id,
            'dryRun' => false,
            'status' => RunStatus::Running,
            'entryId' => 55,
        ]);

    $controller = app(RunPipelineController::class);
    $pipelines = app(Pipelines::class);
    $dispatcher = app(TriggerDispatcher::class);

    $jsonRequest = static function (int $id, array $data = []): Request {
        $req = Request::create('/pipeline/' . $id . '/run', 'POST', $data);
        $req->headers->set('Accept', 'application/json');

        return $req;
    };

    $r1 = $controller($jsonRequest($noManual->id), $pipelines, $dispatcher, $noManual->id);
    $r2 = $controller($jsonRequest($disabled->id), $pipelines, $dispatcher, $disabled->id);
    $r3 = $controller($jsonRequest($paused->id), $pipelines, $dispatcher, $paused->id);
    $r4 = $controller($jsonRequest($active->id, ['entryId' => 55]), $pipelines, $dispatcher, $active->id);

    $r5 = $controller(
        Request::create('/pipeline/' . $noManual->id . '/run', 'POST'),
        $pipelines,
        $dispatcher,
        $noManual->id,
    );

    expect($r1->getStatusCode())
        ->toBe(422)
        ->and($r1->getData(true)['error'])
        ->toBe('Pipeline has no manual trigger.')
        ->and($r2->getStatusCode())
        ->toBe(422)
        ->and($r2->getData(true)['error'])
        ->toBe('Pipeline is disabled.')
        ->and($r3->getStatusCode())
        ->toBe(422)
        ->and($r3->getData(true)['error'])
        ->toBe('Cap reached')
        ->and($r4->getStatusCode())
        ->toBe(422)
        ->and($r4->getData(true)['error'])
        ->toBe('Pipeline run was skipped by loop guards.')
        ->and($r5)
        ->toBeInstanceOf(RedirectResponse::class)
        ->and($r5->getTargetUrl())
        ->toBe(Url::cpUrl('pipeline'));

    $missingId = 999_999;

    expect(static fn() => $controller($jsonRequest($missingId), $pipelines, $dispatcher, $missingId))
        ->toThrow(NotFoundHttpException::class);
});

it('reports the pause reason when a manual run trips the circuit breaker', function (): void {
    $settings = Settings::current();
    $originalRunsPerHour = $settings->runsPerHour;
    $settings->runsPerHour = 1;

    try {
        $pipeline = Pipeline::query()->create([
            'name' => 'Capped',
            'enabled' => true,
            'steps' => [],
        ]);

        $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

        $pipeline
            ->runs()
            ->create([
                'triggerId' => $trigger->id,
                'dryRun' => false,
                'status' => RunStatus::Succeeded,
                'startedAt' => now(),
            ]);

        $request = Request::create('/pipeline/' . $pipeline->id . '/run', 'POST');
        $request->headers->set('Accept', 'application/json');

        $response = app(RunPipelineController::class)(
            $request,
            app(Pipelines::class),
            app(TriggerDispatcher::class),
            $pipeline->id,
        );

        expect($response->getStatusCode())
            ->toBe(422)
            ->and($response->getData(true)['error'])
            ->toBe('Run cap reached (1/hour).');
    } finally {
        $settings->runsPerHour = $originalRunsPerHour;
    }
});

it('selects a specific manual trigger and forwards siteId when provided', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Multi manual',
        'enabled' => true,
        'steps' => [],
    ]);

    $pipeline->triggers()->create(['handle' => 'manual_one', 'type' => TriggerType::Manual]);
    $second = $pipeline->triggers()->create(['handle' => 'manual_two', 'type' => TriggerType::Manual]);

    $request = Request::create('/pipeline/' . $pipeline->id . '/run', 'POST', [
        'triggerHandle' => 'manual_two',
        'entryId' => 19,
        'siteId' => 2,
    ]);

    $request->headers->set('Accept', 'application/json');

    $response = app(RunPipelineController::class)(
        $request,
        app(Pipelines::class),
        app(TriggerDispatcher::class),
        $pipeline->id,
    );

    $run = $pipeline->runs()->firstOrFail();

    expect($response->getStatusCode())
        ->toBe(200)
        ->and($run->triggerId)
        ->toBe($second->id)
        ->and($run->entryId)
        ->toBe(19)
        ->and($run->siteId)
        ->toBe(2);
});
