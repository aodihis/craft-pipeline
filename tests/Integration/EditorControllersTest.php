<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\DeletePipelineController;
use aodihis\craftpipeline\Http\Controllers\SavePipelineController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('creates and updates a pipeline while syncing triggers and preserving kept trigger IDs', function (): void {
    $createRequest = Request::create('/pipeline', 'POST', [
        'name' => 'Publish notify',
        'enabled' => true,
        'triggers' => [
            ['type' => 'entrySaved', 'settings' => ['sections' => [1]]],
            ['type' => 'manual', 'settings' => []],
        ],
        'steps' => [
            ['handle' => 'check', 'type' => 'continueIf', 'settings' => ['expression' => 'true']],
        ],
    ]);

    $createResponse = app(SavePipelineController::class)($createRequest, app(Pipelines::class));
    $created = Pipeline::query()->with('triggers')->firstOrFail();
    $keptTriggerId = $created->triggers->first()->id;

    expect($createResponse->getTargetUrl())
        ->toBe(Url::cpUrl('pipeline/' . $created->id))
        ->and($created->name)
        ->toBe('Publish notify')
        ->and($created->triggers)
        ->toHaveCount(2)
        ->and($created->steps[0]['handle'])
        ->toBe('check');

    $updateRequest = Request::create('/pipeline/' . $created->id, 'PUT', [
        'name' => 'Publish notify v2',
        'enabled' => false,
        'triggers' => [
            ['id' => $keptTriggerId, 'type' => 'entryCreated', 'settings' => ['sections' => [2]]],
            ['type' => 'schedule', 'settings' => ['frequency' => 'hourly']],
        ],
        'steps' => [
            ['handle' => 'step_1', 'type' => 'transform', 'settings' => ['value' => 'ok']],
        ],
    ]);

    $updateResponse = app(SavePipelineController::class)($updateRequest, app(Pipelines::class), $created->id);
    $created->refresh()->load('triggers');

    expect($updateResponse->getTargetUrl())
        ->toBe(Url::cpUrl('pipeline/' . $created->id))
        ->and($created->name)
        ->toBe('Publish notify v2')
        ->and($created->enabled)
        ->toBeFalse()
        ->and($created->triggers)
        ->toHaveCount(2)
        ->and($created->triggers[0]->id)
        ->toBe($keptTriggerId)
        ->and($created->triggers[0]->type)
        ->toBe(TriggerType::EntryCreated)
        ->and($created->triggers[1]->type)
        ->toBe(TriggerType::Schedule);
});

it('rejects invalid handles, duplicate handles, missing names and empty triggers on save', function (
    array $payload,
    string $errorKey,
): void {
    $request = Request::create('/pipeline', 'POST', $payload);

    expect(static fn() => app(SavePipelineController::class)($request, app(Pipelines::class)))
        ->toThrow(ValidationException::class);

    try {
        app(SavePipelineController::class)($request, app(Pipelines::class));
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($errorKey);
    }
})->with([
    'missing name' => [
        ['name' => '', 'triggers' => [['type' => 'manual']], 'steps' => []],
        'name',
    ],
    'no triggers' => [
        ['name' => 'A', 'triggers' => [], 'steps' => []],
        'triggers',
    ],
    'handle starts with digit' => [
        [
            'name' => 'A',
            'triggers' => [['type' => 'manual']],
            'steps' => [['handle' => '1bad', 'type' => 'transform', 'settings' => []]],
        ],
        'steps.0.handle',
    ],
    'duplicate handles' => [
        [
            'name' => 'A',
            'triggers' => [['type' => 'manual']],
            'steps' => [
                ['handle' => 'dup', 'type' => 'transform', 'settings' => []],
                ['handle' => 'dup', 'type' => 'transform', 'settings' => []],
            ],
        ],
        'steps.0.handle',
    ],
    'unpaired loop start' => [
        [
            'name' => 'A',
            'triggers' => [['type' => 'manual']],
            'steps' => [
                ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '1..3']],
            ],
        ],
        'steps',
    ],
    'unregistered step type' => [
        [
            'name' => 'A',
            'triggers' => [['type' => 'manual']],
            'steps' => [
                ['handle' => 'ghost', 'type' => 'notRegistered', 'settings' => []],
            ],
        ],
        'steps.0.type',
    ],
]);

it('deletes a pipeline and returns 404 when saving or deleting a missing pipeline', function (): void {
    $pipeline = Pipeline::query()->create(['name' => 'Temp', 'enabled' => true, 'steps' => []]);
    $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $response = app(DeletePipelineController::class)(app(Pipelines::class), $pipeline->id);

    expect($response->getTargetUrl())
        ->toBe(Url::cpUrl('pipeline'))
        ->and(Pipeline::query()->find($pipeline->id))
        ->toBeNull();

    $jsonPipeline = Pipeline::query()->create(['name' => 'TableTemp', 'enabled' => true, 'steps' => []]);
    $jsonPipeline->triggers()->create(['type' => TriggerType::Manual]);

    $this->app->instance('request', Request::create('/pipeline/' . $jsonPipeline->id, 'DELETE', server: [
        'HTTP_ACCEPT' => 'application/json',
    ]));

    $jsonResponse = app(DeletePipelineController::class)(app(Pipelines::class), $jsonPipeline->id);

    expect($jsonResponse->getStatusCode())
        ->toBe(200)
        ->and(json_decode((string) $jsonResponse->getContent(), associative: true))
        ->toMatchArray(['message' => 'Pipeline deleted.'])
        ->and(Pipeline::query()->find($jsonPipeline->id))
        ->toBeNull();

    expect(static fn() => app(DeletePipelineController::class)(app(Pipelines::class), id: 999_999))
        ->toThrow(HttpException::class);

    $updateRequest = Request::create('/pipeline/999999', 'PUT', [
        'name' => 'Ghost',
        'triggers' => [['type' => 'manual']],
        'steps' => [],
    ]);

    expect(static fn() => app(SavePipelineController::class)($updateRequest, app(Pipelines::class), id: 999_999))
        ->toThrow(HttpException::class);
});

it('enforces invariants in Pipelines::save when called directly', function (array $data, string $message): void {
    expect(static fn() => app(Pipelines::class)->save(null, $data))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'blank name' => [['name' => '   ', 'triggers' => [['type' => 'manual']], 'steps' => []], 'name is required'],
    'no triggers' => [['name' => 'A', 'triggers' => [], 'steps' => []], 'At least one trigger'],
    'unknown trigger' => [['name' => 'A', 'triggers' => [['type' => 'bogus']], 'steps' => []], 'Unknown trigger type'],
    'bad handle' => [
        ['name' => 'A', 'triggers' => [['type' => 'manual']], 'steps' => [['handle' => '1st', 'type' => 'transform']]],
        'Invalid step handle',
    ],
    'duplicate handle' => [
        [
            'name' => 'A',
            'triggers' => [['type' => 'manual']],
            'steps' => [
                ['handle' => 'same', 'type' => 'transform'],
                ['handle' => 'same', 'type' => 'transform'],
            ],
        ],
        'Duplicate step handle',
    ],
]);
