<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\PausePipelineController;
use aodihis\craftpipeline\Http\Controllers\ResumePipelineController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\CircuitBreaker;
use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('pauses a pipeline via JSON and blocks it from enabled triggers', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Sync',
        'enabled' => true,
        'steps' => [],
    ]);

    $pipeline->triggers()->create(['type' => TriggerType::EntrySaved]);

    $request = Request::create('/pipeline/' . $pipeline->id . '/pause', 'POST');
    $request->headers->set('Accept', 'application/json');

    $pipelines = app(Pipelines::class);
    $response = app(PausePipelineController::class)($request, $pipelines, app(CircuitBreaker::class), $pipeline->id);

    expect($response)->toBeInstanceOf(JsonResponse::class);
    $payload = $response->getData(true);
    $fresh = $pipeline->fresh();

    expect($response->getStatusCode())
        ->toBe(200)
        ->and($fresh->pausedAt)
        ->not
        ->toBeNull()
        ->and($fresh->pausedReason)
        ->toBe('Paused manually.')
        ->and($payload)
        ->toBe([
            'pausedAt' => $fresh->pausedAt->toIso8601String(),
            'pausedReason' => 'Paused manually.',
        ])
        ->and($pipelines->enabledFor(TriggerType::EntrySaved))
        ->toBeEmpty();
});

it('redirects to the index on form POST pause and keeps an existing pause reason', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Breaker tripped',
        'enabled' => true,
        'steps' => [],
        'pausedAt' => now()->subMinute(),
        'pausedReason' => 'Run cap reached (60/hour).',
    ]);

    $request = Request::create('/pipeline/' . $pipeline->id . '/pause', 'POST');

    $response = app(PausePipelineController::class)(
        $request,
        app(Pipelines::class),
        app(CircuitBreaker::class),
        $pipeline->id,
    );

    expect($response)
        ->toBeInstanceOf(RedirectResponse::class)
        ->and($response->getTargetUrl())
        ->toBe(Url::cpUrl('pipeline'))
        ->and($pipeline->fresh()->pausedReason)
        ->toBe('Run cap reached (60/hour).');
});

it('resumes a paused pipeline via JSON and restores it to enabled triggers', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Paused sync',
        'enabled' => true,
        'steps' => [],
        'pausedAt' => now()->subHour(),
        'pausedReason' => 'Paused after 5 consecutive failures.',
    ]);

    $pipeline->triggers()->create(['type' => TriggerType::EntrySaved]);

    $request = Request::create('/pipeline/' . $pipeline->id . '/resume', 'POST');
    $request->headers->set('Accept', 'application/json');

    $pipelines = app(Pipelines::class);
    $response = app(ResumePipelineController::class)($request, $pipelines, app(CircuitBreaker::class), $pipeline->id);

    expect($response)->toBeInstanceOf(JsonResponse::class);
    $fresh = $pipeline->fresh();

    expect($response->getStatusCode())
        ->toBe(200)
        ->and($fresh->pausedAt)
        ->toBeNull()
        ->and($fresh->pausedReason)
        ->toBeNull()
        ->and($response->getData(true))
        ->toBe([
            'pausedAt' => null,
            'pausedReason' => null,
        ])
        ->and($pipelines->enabledFor(TriggerType::EntrySaved))
        ->toHaveCount(1);
});

it('redirects to the index on form POST resume', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Paused form',
        'enabled' => true,
        'steps' => [],
        'pausedAt' => now(),
        'pausedReason' => 'Paused manually.',
    ]);

    $request = Request::create('/pipeline/' . $pipeline->id . '/resume', 'POST');

    $response = app(ResumePipelineController::class)(
        $request,
        app(Pipelines::class),
        app(CircuitBreaker::class),
        $pipeline->id,
    );

    expect($response)
        ->toBeInstanceOf(RedirectResponse::class)
        ->and($response->getTargetUrl())
        ->toBe(Url::cpUrl('pipeline'))
        ->and($pipeline->fresh()->pausedAt)
        ->toBeNull();
});

it('returns 404 when pausing or resuming a missing pipeline', function (): void {
    $pipelines = app(Pipelines::class);
    $breaker = app(CircuitBreaker::class);

    expect(static fn() => app(PausePipelineController::class)(
        Request::create('/pipeline/999999/pause', 'POST'),
        $pipelines,
        $breaker,
        id: 999_999,
    ))
        ->toThrow(NotFoundHttpException::class);

    expect(static fn() => app(ResumePipelineController::class)(
        Request::create('/pipeline/999999/resume', 'POST'),
        $pipelines,
        $breaker,
        id: 999_999,
    ))
        ->toThrow(NotFoundHttpException::class);
});
