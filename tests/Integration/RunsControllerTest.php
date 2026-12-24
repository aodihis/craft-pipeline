<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\RetryRunController;
use aodihis\craftpipeline\Http\Controllers\RunController;
use aodihis\craftpipeline\Http\Controllers\RunsController;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\RunRetrier;
use aodihis\craftpipeline\Services\Runs;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Resolves the rendered HTML from a CpScreenResponse contentHtml callable.
 */
function render_screen_html(CpScreenResponse $response): string
{
    $content = $response->contentHtml;

    return is_callable($content) ? (string) $content() : (string) $content;
}

/**
 * Extracts the filters HTML and admin table props from a CpScreenResponse::ui() runs index screen.
 *
 * @return array{filtersHtml: string, table: array<string, mixed>}
 */
function extract_runs_ui(CpScreenResponse $response): array
{
    $props = new ReflectionClass($response)
        ->getProperty('inertiaProps')
        ->getValue($response);

    return [
        'filtersHtml' => $props['ui']->nodes[0]->props['html'],
        'table' => $props['ui']->nodes[1]->props,
    ];
}

/**
 * Queries the runs index controller with the given query parameters.
 *
 * @param array<string, string> $query
 * @return array{filtersHtml: string, table: array<string, mixed>}
 */
function query_runs_index(array $query = []): array
{
    $response = app(RunsController::class)(
        Request::create('/admin/pipeline/runs', 'GET', $query),
        app(Runs::class),
        app(Pipelines::class),
    );

    return extract_runs_ui($response);
}

it('renders the runs index as a Craft admin table with columns, status filter and pagination', function (): void {
    $alpha = Pipeline::query()->create(['name' => 'Alpha', 'enabled' => true, 'steps' => []]);
    $alphaTrigger = $alpha->triggers()->create(['type' => TriggerType::Manual]);

    $beta = Pipeline::query()->create(['name' => 'Beta', 'enabled' => true, 'steps' => []]);
    $betaTrigger = $beta->triggers()->create(['type' => TriggerType::Schedule]);

    $alpha
        ->runs()
        ->create([
            'triggerId' => $alphaTrigger->id,
            'dryRun' => true,
            'status' => RunStatus::Succeeded,
            'startedAt' => now()->subDays(5),
            'finishedAt' => now()->subDays(5)->addSeconds(5),
        ]);

    $recentFailure = $beta->runs()->create([
        'triggerId' => $betaTrigger->id,
        'status' => RunStatus::Failed,
        'error' => 'Timeout',
        'startedAt' => now()->subHour(),
        'finishedAt' => now()->subHour()->addSeconds(2),
    ]);

    $response = app(RunsController::class)(
        Request::create('/admin/pipeline/runs', 'GET'),
        app(Runs::class),
        app(Pipelines::class),
    );

    $table = extract_runs_ui($response)['table'];

    expect($response->title)
        ->toBe('Runs')
        ->and($response->selectedSubnavItem)
        ->toBe('runs')
        ->and($table['rows'])
        ->toHaveCount(2)
        ->and($table['rows'][0])
        ->toMatchArray([
            'id' => $recentFailure->id,
            'run' => ['label' => '#' . $recentFailure->id, 'url' => Url::cpUrl('pipeline/runs/' . $recentFailure->id)],
            'trigger' => 'Schedule',
            'duration' => '2.00 s',
        ])
        ->and($table['rows'][1]['pipeline']['html'])
        ->toContain('Dry run')
        ->and($table['rows'][1]['duration'])
        ->toBe('5.00 s')
        ->and($table['searchable'])
        ->toBeTrue()
        ->and($table['statusFilterOptions'])
        ->toHaveCount(5)
        ->and($table['pagination']['total'])
        ->toBe(2);
});

it('filters runs by pipeline, status, date range and search', function (): void {
    $alpha = Pipeline::query()->create(['name' => 'Alpha', 'enabled' => true, 'steps' => []]);
    $alphaTrigger = $alpha->triggers()->create(['type' => TriggerType::Manual]);

    $beta = Pipeline::query()->create(['name' => 'Beta', 'enabled' => true, 'steps' => []]);
    $betaTrigger = $beta->triggers()->create(['type' => TriggerType::Schedule]);

    $oldSuccess = $alpha
        ->runs()
        ->create([
            'triggerId' => $alphaTrigger->id,
            'status' => RunStatus::Succeeded,
            'startedAt' => now()->subDays(5),
        ]);

    $oldSuccess->forceFill(['dateCreated' => now()->subDays(5)])->save();

    $recentFailure = $beta->runs()->create([
        'triggerId' => $betaTrigger->id,
        'status' => RunStatus::Failed,
        'error' => 'Timeout',
        'startedAt' => now()->subHour(),
    ]);

    $byPipeline = query_runs_index(['pipeline' => (string) $alpha->id]);

    expect($byPipeline['table']['rows'])
        ->toHaveCount(1)
        ->and($byPipeline['table']['rows'][0]['id'])
        ->toBe($oldSuccess->id)
        ->and($byPipeline['filtersHtml'])
        ->toContain('Reset');

    $byStatus = query_runs_index(['status' => 'failed']);

    expect($byStatus['table']['rows'])
        ->toHaveCount(1)
        ->and($byStatus['table']['rows'][0]['id'])
        ->toBe($recentFailure->id);

    $byDate = query_runs_index([
        'from' => now()->subDay()->format('Y-m-d'),
        'to' => now()->format('Y-m-d'),
    ]);

    expect($byDate['table']['rows'])->toHaveCount(1)->and($byDate['table']['rows'][0]['id'])->toBe($recentFailure->id);

    $bySearch = query_runs_index(['search' => 'Timeout']);

    expect($bySearch['table']['rows'])
        ->toHaveCount(1)
        ->and($bySearch['table']['rows'][0]['id'])
        ->toBe($recentFailure->id);

    $byIdSearch = query_runs_index(['search' => '#' . $oldSuccess->id]);

    expect($byIdSearch['table']['rows'])
        ->toHaveCount(1)
        ->and($byIdSearch['table']['rows'][0]['id'])
        ->toBe($oldSuccess->id);

    $empty = query_runs_index(['status' => 'queued']);

    expect($empty['table']['rows'])
        ->toBeEmpty()
        ->and($empty['table']['emptyMessage'])
        ->toBe('No runs match the current filters.');
});

it('renders the individual run detail page with step data and retry controls, and 404s when missing', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Deploy',
        'enabled' => true,
        'steps' => [
            ['handle' => 'prep', 'type' => 'transform', 'settings' => ['template' => 'ok']],
            ['handle' => 'send', 'type' => 'httpRequest', 'settings' => ['url' => 'https://example.test']],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $run = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'entryId' => 77,
            'status' => RunStatus::Failed,
            'error' => 'HTTP 500',
            'startedAt' => now()->subSeconds(3),
            'finishedAt' => now(),
        ]);

    $run->steps()->create([
        'handle' => 'prep',
        'position' => 0,
        'status' => RunStatus::Succeeded->value,
        'input' => [
            'pipelineE2eBody' => "Line 1\nLine 2 for {{ trigger.type }}",
            'pipelineE2eMeta' => '{"source":"e2e","ok":true}',
        ],
        'output' => ['value' => 'ok'],
        'durationMs' => 12,
        'tokens' => 40,
    ]);

    $run->steps()->create([
        'handle' => 'send',
        'position' => 1,
        'status' => RunStatus::Failed->value,
        'input' => ['url' => 'https://example.test'],
        'error' => 'HTTP 500',
        'durationMs' => 300,
    ]);

    $response = app(RunController::class)(app(Runs::class), app(RunRetrier::class), $run->id);
    $html = render_screen_html($response);

    expect($response->title)
        ->toBe('Run #' . $run->id)
        ->and($response->selectedSubnavItem)
        ->toBe('runs')
        ->and($html)
        ->toContain('Deploy')
        ->toContain('Manual')
        ->toContain('77')
        ->toContain('HTTP 500')
        ->toContain('prep')
        ->toContain('send')
        ->toContain('40 tokens')
        ->toContain('Retry all')
        ->toContain('Retry from failed step')
        ->toContain('<details class="pline-step-details" >')
        ->toContain('<details class="pline-step-details"  open >')
        ->toContain('&quot;source&quot;: &quot;e2e&quot;')
        ->toContain('Line 2 for {{ trigger.type }}')
        ->toContain(Url::cpUrl('pipeline/runs/' . $run->id . '/retry'));

    expect(static fn() => app(RunController::class)(app(Runs::class), app(RunRetrier::class), id: 999_999))
        ->toThrow(HttpException::class);
});

it('queues a full retry and a retry from failed step as new runs', function (): void {
    Queue::fake();

    $pipeline = Pipeline::query()->create([
        'name' => 'Retryable',
        'enabled' => true,
        'steps' => [
            ['handle' => 'one', 'type' => 'transform', 'settings' => ['template' => 'a']],
            ['handle' => 'two', 'type' => 'httpRequest', 'settings' => ['url' => 'https://example.test']],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $failed = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'entryId' => 15,
            'status' => RunStatus::Failed,
            'error' => 'Boom',
        ]);

    $failed
        ->steps()
        ->create([
            'handle' => 'one',
            'position' => 0,
            'status' => RunStatus::Succeeded->value,
            'output' => ['value' => 'a'],
        ]);

    $failed
        ->steps()
        ->create([
            'handle' => 'two',
            'position' => 1,
            'status' => RunStatus::Failed->value,
            'error' => 'Boom',
        ]);

    $allRequest = Request::create('/admin/pipeline/runs/' . $failed->id . '/retry', 'POST', ['mode' => 'all']);
    $allResponse = app(RetryRunController::class)($allRequest, app(Runs::class), app(RunRetrier::class), $failed->id);

    expect($allResponse)->toBeInstanceOf(RedirectResponse::class);

    $failedRequest = Request::create(
        '/admin/pipeline/runs/' . $failed->id . '/retry',
        'POST',
        ['mode' => 'failed'],
        server: ['HTTP_ACCEPT' => 'application/json'],
    );

    $failedResponse = app(RetryRunController::class)(
        $failedRequest,
        app(Runs::class),
        app(RunRetrier::class),
        $failed->id,
    );

    expect($failedResponse)->toBeInstanceOf(JsonResponse::class)->and($failedResponse->getStatusCode())->toBe(200);

    $payload = json_decode((string) $failedResponse->getContent(), associative: true);

    expect($payload['mode'])->toBe('failed')->and($payload['status'])->toBe('queued');

    Queue::assertPushed(RunPipeline::class, 2);
    Queue::assertPushed(
        RunPipeline::class,
        static fn(RunPipeline $job): bool => (
            $job->triggerId === $trigger->id
            && $job->entryId === 15
            && $job->resumeFromRunId === null
        ),
    );
    Queue::assertPushed(
        RunPipeline::class,
        static fn(RunPipeline $job): bool => (
            $job->triggerId === $trigger->id
            && $job->entryId === 15
            && $job->resumeFromRunId === $failed->id
        ),
    );
});

it('rejects retries when the pipeline is disabled, paused, in progress, or mode=failed is invalid', function (): void {
    Queue::fake();

    $pipeline = Pipeline::query()->create([
        'name' => 'Guarded',
        'enabled' => false,
        'steps' => [['handle' => 'one', 'type' => 'transform', 'settings' => ['template' => 'a']]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $succeeded = $pipeline->runs()->create(['triggerId' => $trigger->id, 'status' => RunStatus::Succeeded]);

    $jsonRequest = static fn(string $mode = 'all'): Request => Request::create(
        '/admin/pipeline/runs/' . $succeeded->id . '/retry',
        'POST',
        ['mode' => $mode],
        server: ['HTTP_ACCEPT' => 'application/json'],
    );

    $disabledResp = app(RetryRunController::class)(
        $jsonRequest(),
        app(Runs::class),
        app(RunRetrier::class),
        $succeeded->id,
    );

    expect($disabledResp->getStatusCode())->toBe(422);

    $pipeline->update(['enabled' => true, 'pausedAt' => now(), 'pausedReason' => 'Too many failures']);

    $pausedResp = app(RetryRunController::class)(
        $jsonRequest(),
        app(Runs::class),
        app(RunRetrier::class),
        $succeeded->id,
    );

    expect($pausedResp->getStatusCode())
        ->toBe(422)
        ->and((string) $pausedResp->getContent())
        ->toContain('Too many failures');

    $pipeline->update(['pausedAt' => null, 'pausedReason' => null]);

    $wrongModeResp = app(RetryRunController::class)(
        $jsonRequest('failed'),
        app(Runs::class),
        app(RunRetrier::class),
        $succeeded->id,
    );

    expect($wrongModeResp->getStatusCode())->toBe(422);

    $running = $pipeline->runs()->create(['triggerId' => $trigger->id, 'status' => RunStatus::Running]);

    $runningResp = app(RetryRunController::class)(
        Request::create('/admin/pipeline/runs/' . $running->id . '/retry', 'POST', ['mode' => 'all']),
        app(Runs::class),
        app(RunRetrier::class),
        $running->id,
    );

    expect($runningResp)->toBeInstanceOf(RedirectResponse::class);

    Queue::assertNothingPushed();

    expect(static fn() => app(RetryRunController::class)(
        $jsonRequest(),
        app(Runs::class),
        app(RunRetrier::class),
        id: 999_999,
    ))
        ->toThrow(HttpException::class);
});
