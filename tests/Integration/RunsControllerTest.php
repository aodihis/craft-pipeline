<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\RetryRunController;
use aodihis\craftpipeline\Http\Controllers\RunController;
use aodihis\craftpipeline\Http\Controllers\RunsController;
use aodihis\craftpipeline\Http\Controllers\RunStatusController;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\RunRetrier;
use aodihis\craftpipeline\Services\Runs;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function CraftCms\Cms\craftAuth;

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

it('renders the runs index as a Craft admin table with columns and pagination', function (): void {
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
        ->toBeFalse()
        ->and($table['statusFilterOptions'])
        ->toBeEmpty()
        ->and($table['pagination']['total'])
        ->toBe(2);
});

it('filters runs by pipeline, status and date range', function (): void {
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

    $guestHtml = render_screen_html(app(RunController::class)(app(Runs::class), app(RunRetrier::class), $run->id));

    expect($guestHtml)->not->toContain('Retry all')->not->toContain('Retry from failed step');

    Edition::set(Edition::Pro);

    $admin = new User();
    $admin->username = 'runs-admin';
    $admin->email = 'runs-admin@example.com';
    $admin->admin = true;
    $admin->active = true;
    Elements::saveElement($admin, runValidation: false);
    craftAuth()->login($admin);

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
        ->not->toContain('size="small"')
        ->not->toContain('class="pipe-progress-banner"')
        ->not->toMatch('/<pipe-run-poller[^>]*\bactive\b/')->toMatch(
            '/<details\s+class="pipe-step-details"\s*>/',
        )->toMatch('/<details\s+class="pipe-step-details"\s+open\s*>/')->toContain(
            '&quot;source&quot;: &quot;e2e&quot;',
        )->toContain('Line 2 for {{ trigger.type }}')->toContain(Url::cpUrl(
            'pipeline/runs/' . $run->id . '/retry',
        ))->toContain(Url::cpUrl('pipeline/runs/' . $run->id . '/status'));

    expect(static fn() => app(RunController::class)(app(Runs::class), app(RunRetrier::class), id: 999_999))
        ->toThrow(NotFoundHttpException::class);
});

it('renders live progress indicators for queued, linear running, and loop running runs', function (): void {
    $linear = Pipeline::query()->create([
        'name' => 'Linear',
        'enabled' => true,
        'steps' => [
            ['handle' => 'one', 'type' => 'transform', 'settings' => ['template' => 'a']],
            ['handle' => 'two', 'type' => 'transform', 'settings' => ['template' => 'b']],
        ],
    ]);

    $trigger = $linear->triggers()->create(['type' => TriggerType::Manual]);

    $queued = $linear->runs()->create(['triggerId' => $trigger->id, 'status' => RunStatus::Queued]);
    $queuedHtml = render_screen_html(app(RunController::class)(app(Runs::class), app(RunRetrier::class), $queued->id));

    expect($queuedHtml)
        ->toContain('Queued — waiting for the queue worker to start…')
        ->toContain('Waiting for steps to run…')
        ->toMatch('/<pipe-run-poller[^>]*\bactive\b/');

    $running = $linear
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Running,
            'startedAt' => now(),
        ]);

    $running->steps()->create(['handle' => 'one', 'position' => 0, 'status' => RunStatus::Succeeded->value]);
    $running->steps()->create(['handle' => 'two', 'position' => 1, 'status' => RunStatus::Running->value]);

    $runningHtml = render_screen_html(app(RunController::class)(
        app(Runs::class),
        app(RunRetrier::class),
        $running->id,
    ));

    expect($runningHtml)->toContain('Running step 2 of 2 — two')->toContain('50%')->toContain('aria-valuenow="50"');

    $loopPipeline = Pipeline::query()->create([
        'name' => 'Looped',
        'enabled' => true,
        'steps' => [
            ['handle' => 'start', 'type' => 'loopStart', 'settings' => ['items' => '1..3']],
            ['handle' => 'work', 'type' => 'transform', 'settings' => ['template' => 'ok']],
            ['handle' => 'end', 'type' => 'loopEnd', 'settings' => []],
        ],
    ]);

    $loopTrigger = $loopPipeline->triggers()->create(['type' => TriggerType::Manual]);

    $loopRun = $loopPipeline
        ->runs()
        ->create([
            'triggerId' => $loopTrigger->id,
            'status' => RunStatus::Running,
            'startedAt' => now(),
        ]);

    $loopRun->steps()->create(['handle' => 'start', 'position' => 0, 'status' => RunStatus::Succeeded->value]);
    $loopRun->steps()->create(['handle' => 'work', 'position' => 1, 'status' => RunStatus::Running->value]);

    $loopHtml = render_screen_html(app(RunController::class)(app(Runs::class), app(RunRetrier::class), $loopRun->id));

    expect($loopHtml)->toContain('1 step completed — running work')->toContain('is-indeterminate');
});

it('serves run status updates with 304 ETag caching and reflects step transitions', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Live Flow',
        'enabled' => true,
        'steps' => [
            ['handle' => 'first', 'type' => 'transform', 'settings' => ['template' => 'ok']],
            ['handle' => 'second', 'type' => 'transform', 'settings' => ['template' => 'done']],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $run = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Running,
            'startedAt' => now(),
        ]);

    $step = $run->steps()->create([
        'handle' => 'first',
        'position' => 0,
        'status' => RunStatus::Running->value,
    ]);

    $initial = app(RunStatusController::class)(
        Request::create('/admin/pipeline/runs/' . $run->id . '/status', 'GET'),
        app(Runs::class),
        app(RunRetrier::class),
        $run->id,
    );

    expect($initial)->toBeInstanceOf(JsonResponse::class)->and($initial->getStatusCode())->toBe(200);

    $etag = (string) $initial->headers->get('ETag');
    $initialPayload = json_decode((string) $initial->getContent(), associative: true);

    expect($etag)
        ->not
        ->toBeEmpty()
        ->and($initialPayload['status'])
        ->toBe('running')
        ->and($initialPayload['inProgress'])
        ->toBeTrue()
        ->and($initialPayload['html'])
        ->toContain('Running step 1 of 2 — first');

    $unchanged = app(RunStatusController::class)(
        Request::create('/admin/pipeline/runs/' . $run->id . '/status', 'GET', server: [
            'HTTP_IF_NONE_MATCH' => 'W/' . $etag,
        ]),
        app(Runs::class),
        app(RunRetrier::class),
        $run->id,
    );

    expect($unchanged->getStatusCode())->toBe(304)->and($unchanged->getContent())->toBe('');

    $step->update(['status' => RunStatus::Succeeded->value, 'durationMs' => 18, 'output' => ['value' => 'ok']]);
    $run->update(['status' => RunStatus::Succeeded, 'finishedAt' => now()]);

    $finished = app(RunStatusController::class)(
        Request::create('/admin/pipeline/runs/' . $run->id . '/status', 'GET', server: ['HTTP_IF_NONE_MATCH' => $etag]),
        app(Runs::class),
        app(RunRetrier::class),
        $run->id,
    );

    expect($finished)->toBeInstanceOf(JsonResponse::class)->and($finished->getStatusCode())->toBe(200);

    $finishedPayload = json_decode((string) $finished->getContent(), associative: true);

    expect($finished->headers->get('ETag'))
        ->not->toBe($etag)->and($finishedPayload['status'])->toBe('succeeded')->and(
            $finishedPayload['inProgress'],
        )->toBeFalse()->and($finishedPayload['html'])->toContain('Succeeded')
        ->not->toContain('pipe-progress-banner');

    expect(static fn() => app(RunStatusController::class)(
        Request::create('/admin/pipeline/runs/999999/status', 'GET'),
        app(Runs::class),
        app(RunRetrier::class),
        id: 999_999,
    ))
        ->toThrow(NotFoundHttpException::class);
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

    expect($runningResp)
        ->toBeInstanceOf(RedirectResponse::class)
        ->and($runningResp->getTargetUrl())
        ->toBe(Url::cpUrl('pipeline/runs/' . $running->id));

    Queue::assertNothingPushed();

    expect(static fn() => app(RetryRunController::class)(
        $jsonRequest(),
        app(Runs::class),
        app(RunRetrier::class),
        id: 999_999,
    ))
        ->toThrow(NotFoundHttpException::class);
});

it('blocks retrying dry runs and respects circuit breaker caps on retry', function (): void {
    Queue::fake();

    $pipeline = Pipeline::query()->create([
        'name' => 'Dry retry check',
        'enabled' => true,
        'steps' => [['handle' => 'one', 'type' => 'transform', 'settings' => ['value' => 'ok']]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $dryRun = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'dryRun' => true,
            'status' => RunStatus::Failed,
        ]);

    $retrier = app(RunRetrier::class);

    expect($retrier->retryBlockedReason($dryRun))->toBe('Dry runs cannot be retried.');

    expect(static fn() => $retrier->retryAll($dryRun))
        ->toThrow(InvalidArgumentException::class, 'Dry runs cannot be retried.');

    $liveRun = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'dryRun' => false,
            'status' => RunStatus::Failed,
        ]);

    \aodihis\craftpipeline\Models\Settings::current()->runsPerHour = 1;

    try {
        expect(static fn() => $retrier->retryAll($liveRun))->toThrow(InvalidArgumentException::class);
    } finally {
        \aodihis\craftpipeline\Models\Settings::current()->runsPerHour = 60;
    }
});

it('ignores invalid or rolled-over calendar dates in RunFilters and preserves per_page in filters form', function (): void {
    $invalid = \aodihis\craftpipeline\Data\RunFilters::fromRequest(Request::create('/admin/pipeline/runs', 'GET', [
        'from' => 'not-a-date',
        'to' => '2026-02-31',
    ]));

    expect($invalid->from)->toBeNull()->and($invalid->to)->toBeNull()->and($invalid->hasAny())->toBeFalse();

    $response = app(RunsController::class)(Request::create('/admin/pipeline/runs', 'GET', [
        'per_page' => '50',
    ]), app(Runs::class), app(Pipelines::class));

    $props = new ReflectionClass($response)
        ->getProperty('inertiaProps')
        ->getValue($response);

    $filterHtml = (string) $props['ui']->nodes[0]->props['html'];

    expect($filterHtml)->toContain('name="per_page"')->toContain('value="50"');
});
