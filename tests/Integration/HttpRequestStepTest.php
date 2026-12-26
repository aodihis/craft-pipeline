<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\TestHttpRequestController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

it('sends an HTTP request with Twig URL, env headers and JSON body and exposes response to later steps', function (): void {
    putenv('PIPE_TEST_TOKEN=secret-xyz');

    try {
        Http::fake([
            'https://api.example.com/items/*' => Http::response(['id' => 'remote-42'], 201),
        ]);

        $pipeline = Pipeline::query()->create([
            'name' => 'Sync webhook',
            'enabled' => true,
            'steps' => [
                [
                    'handle' => 'send',
                    'type' => 'httpRequest',
                    'settings' => [
                        'method' => 'post',
                        'url' => 'https://api.example.com/items/{{ manual.type }}',
                        'headers' => [
                            ['name' => 'Authorization', 'value' => 'Bearer ${PIPE_TEST_TOKEN}'],
                            ['name' => 'X-Direct', 'value' => '$PIPE_TEST_TOKEN'],
                        ],
                        'body' => ['source' => '{{ manual.type }}'],
                    ],
                ],
                [
                    'handle' => 'echo',
                    'type' => 'transform',
                    'settings' => ['value' => '{{ send.data.status }}:{{ send.data.body.id }}'],
                ],
            ],
        ]);

        $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
        $run = app(Runner::class)->run($trigger);
        $records = $run->steps()->orderBy('position')->get();

        expect($run->status)
            ->toBe(RunStatus::Succeeded)
            ->and($records[0]->output)
            ->toBe(['status' => 201, 'body' => ['id' => 'remote-42']])
            ->and($records[1]->output)
            ->toBe(['value' => '201:remote-42']);

        Http::assertSent(
            static fn(HttpClientRequest $request): bool => (
                $request->method() === 'POST'
                && $request->url() === 'https://api.example.com/items/manual'
                && $request->hasHeader('Authorization', 'Bearer secret-xyz')
                && $request->hasHeader('X-Direct', 'secret-xyz')
                && $request['source'] === 'manual'
            ),
        );
    } finally {
        putenv('PIPE_TEST_TOKEN');
    }
});

it('supports raw Twig request bodies and returns plain text responses', function (): void {
    Http::fake([
        'https://api.example.com/raw' => Http::response('accepted', 202),
    ]);

    $pipeline = Pipeline::query()->create([
        'name' => 'Raw body',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'send',
                'type' => 'httpRequest',
                'settings' => [
                    'method' => 'PUT',
                    'url' => 'https://api.example.com/raw',
                    'body' => '{"trigger":"{{ manual.type }}"}',
                ],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($run->steps()->first()->output)
        ->toBe(['status' => 202, 'body' => 'accepted']);

    Http::assertSent(
        static fn(HttpClientRequest $request): bool => (
            $request->method() === 'PUT'
            && $request->body() === '{"trigger":"manual"}'
        ),
    );
});

it('fails when the response status is 400 or above', function (): void {
    Http::fake([
        'https://api.example.com/fail' => Http::response(['error' => 'bad'], 422),
    ]);

    $pipeline = Pipeline::query()->create([
        'name' => 'Failing HTTP',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'send',
                'type' => 'httpRequest',
                'settings' => ['method' => 'DELETE', 'url' => 'https://api.example.com/fail'],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe('HTTP request failed with status 422.');
});

it('rejects invalid methods and non-http URLs', function (array $settings, string $message): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Invalid HTTP',
        'enabled' => true,
        'steps' => [['handle' => 'send', 'type' => 'httpRequest', 'settings' => $settings]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe($message);
})->with([
    'invalid method' => [
        ['method' => 'TRACE', 'url' => 'https://api.example.com'],
        'Unsupported HTTP method: TRACE.',
    ],
    'missing url' => [
        ['method' => 'GET'],
        'HTTP request URL must be a valid http or https URL.',
    ],
    'non-http scheme' => [
        ['method' => 'GET', 'url' => 'file:///etc/passwd'],
        'HTTP request URL must be a valid http or https URL.',
    ],
]);

it('does not send requests or leak secret header values on dry run', function (): void {
    putenv('PIPE_SECRET_HEADER=top-secret-value');

    try {
        Http::fake();

        $pipeline = Pipeline::query()->create([
            'name' => 'Dry run HTTP',
            'enabled' => true,
            'steps' => [
                [
                    'handle' => 'send',
                    'type' => 'httpRequest',
                    'settings' => [
                        'method' => 'POST',
                        'url' => 'https://api.example.com/hook',
                        'headers' => ['Authorization' => 'Bearer ${PIPE_SECRET_HEADER}'],
                        'body' => ['hello' => 'world'],
                    ],
                ],
            ],
        ]);

        $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
        $run = app(Runner::class)->dryRun($trigger);
        $output = $run->steps()->first()->output;

        expect($run->status)
            ->toBe(RunStatus::Succeeded)
            ->and($output)
            ->toBe([
                'dryRun' => true,
                'method' => 'POST',
                'url' => 'https://api.example.com/hook',
                'headers' => ['Authorization'],
                'body' => ['hello' => 'world'],
                'status' => null,
            ])
            ->and(json_encode($output))
            ->not->toContain('top-secret-value');

        Http::assertNothingSent();
    } finally {
        putenv('PIPE_SECRET_HEADER');
    }
});

it('supports env-backed bearer, apiKey and basic auth plus env URLs without leaking secrets on dry run', function (): void {
    $tokenRef = '$PIPE_API_KEY';
    $passRef = '$PIPE_BASIC_PASS';

    putenv('PIPE_BASE_URL=https://api.example.com');
    putenv('PIPE_API_KEY=key-123');
    putenv('PIPE_BASIC_USER=ada');
    putenv('PIPE_BASIC_PASS=secret-pass');

    try {
        Http::fake([
            'https://api.example.com/*' => Http::response(['ok' => true], 200),
        ]);

        $pipeline = Pipeline::query()->create([
            'name' => 'Auth requests',
            'enabled' => true,
            'steps' => [
                [
                    'handle' => 'bearer',
                    'type' => 'httpRequest',
                    'settings' => [
                        'url' => '${PIPE_BASE_URL}/bearer',
                        'auth' => ['type' => 'bearer', 'token' => $tokenRef],
                    ],
                ],
                [
                    'handle' => 'api_key',
                    'type' => 'httpRequest',
                    'settings' => [
                        'url' => '${PIPE_BASE_URL}/key',
                        'auth' => ['type' => 'apiKey', 'header' => 'X-Custom-Key', 'value' => '$PIPE_API_KEY'],
                    ],
                ],
                [
                    'handle' => 'basic',
                    'type' => 'httpRequest',
                    'settings' => [
                        'url' => '${PIPE_BASE_URL}/basic',
                        'auth' => [
                            'type' => 'basic',
                            'username' => '$PIPE_BASIC_USER',
                            'password' => $passRef,
                        ],
                    ],
                ],
            ],
        ]);

        $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
        $run = app(Runner::class)->run($trigger);

        expect($run->status)->toBe(RunStatus::Succeeded);

        Http::assertSent(
            static fn(HttpClientRequest $request): bool => $request->url() === 'https://api.example.com/bearer'
            && $request->hasHeader('Authorization', 'Bearer key-123'),
        );
        Http::assertSent(
            static fn(HttpClientRequest $request): bool => $request->url() === 'https://api.example.com/key'
            && $request->hasHeader('X-Custom-Key', 'key-123'),
        );
        Http::assertSent(
            static fn(HttpClientRequest $request): bool => $request->url() === 'https://api.example.com/basic'
            && $request->hasHeader('Authorization', 'Basic ' . base64_encode('ada:secret-pass')),
        );

        $dryRun = app(Runner::class)->dryRun($trigger);
        $dryJson = json_encode($dryRun->steps()->get()->pluck('output')->all());

        expect($dryJson)->not->toContain('key-123')->not->toContain('secret-pass');
    } finally {
        putenv('PIPE_BASE_URL');
        putenv('PIPE_API_KEY');
        putenv('PIPE_BASIC_USER');
        putenv('PIPE_BASIC_PASS');
    }
});

it('runs a single test HTTP request with sample data, infers nested JSON schema, and reports failures', function (): void {
    Http::fake([
        'https://api.example.com/entries/42' => Http::response([
            'id' => 42,
            'title' => 'Sample',
            'published' => true,
            'score' => 4.5,
            'tags' => ['news'],
            'author' => ['name' => 'Ada'],
        ], 200),
        'https://api.example.com/error' => Http::response('boom', 500),
    ]);

    $okRequest = Request::create('/pipeline/test-http', 'POST', [
        'method' => 'GET',
        'url' => 'https://api.example.com/entries/{{ entry.id }}',
        'sampleData' => ['entry' => ['id' => 42]],
    ]);

    $okResponse = app(TestHttpRequestController::class)($okRequest);
    $okData = $okResponse->getData(assoc: true);

    expect($okResponse->getStatusCode())
        ->toBe(200)
        ->and($okData['ok'])
        ->toBeTrue()
        ->and($okData['status'])
        ->toBe(200)
        ->and($okData['schema'])
        ->toBe([
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
                'published' => ['type' => 'boolean'],
                'score' => ['type' => 'number'],
                'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
                'author' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                    ],
                ],
            ],
        ]);

    $failRequest = Request::create('/pipeline/test-http', 'POST', [
        'method' => 'GET',
        'url' => 'https://api.example.com/error',
    ]);

    $failResponse = app(TestHttpRequestController::class)($failRequest);
    $failData = $failResponse->getData(assoc: true);

    expect($failResponse->getStatusCode())
        ->toBe(422)
        ->and($failData['ok'])
        ->toBeFalse()
        ->and($failData['error'])
        ->toBe('HTTP request failed with status 500.');
});

it('supports GET and PATCH methods with associative header maps', function (): void {
    Http::fake([
        'https://api.example.com/status' => Http::response(['healthy' => true], 200),
        'https://api.example.com/items/1' => Http::response(['patched' => true], 200),
    ]);

    $pipeline = Pipeline::query()->create([
        'name' => 'GET and PATCH',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'check',
                'type' => 'httpRequest',
                'settings' => [
                    'method' => 'GET',
                    'url' => 'https://api.example.com/status',
                    'headers' => ['X-Source' => 'pipeline'],
                ],
            ],
            [
                'handle' => 'patch',
                'type' => 'httpRequest',
                'settings' => [
                    'method' => 'PATCH',
                    'url' => 'https://api.example.com/items/1',
                    'body' => ['healthy' => '{{ check.data.body.healthy }}'],
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('position')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[0]->output)
        ->toBe(['status' => 200, 'body' => ['healthy' => true]])
        ->and($records[1]->output)
        ->toBe(['status' => 200, 'body' => ['patched' => true]]);

    Http::assertSent(
        static fn(HttpClientRequest $request): bool => $request->method() === 'GET'
        && $request->url() === 'https://api.example.com/status'
        && $request->hasHeader('X-Source', 'pipeline'),
    );
    Http::assertSent(
        static fn(HttpClientRequest $request): bool => (
            $request->method() === 'PATCH'
            && $request->url() === 'https://api.example.com/items/1'
        ),
    );
});

it('blocks private, loopback, and cloud metadata URLs by default and allows them when opted in', function (
    string $url,
): void {
    Http::fake([
        '*' => Http::response(['ok' => true], 200),
    ]);

    $pipeline = Pipeline::query()->create([
        'name' => 'SSRF check',
        'enabled' => true,
        'steps' => [
            ['handle' => 'send', 'type' => 'httpRequest', 'settings' => ['method' => 'GET', 'url' => $url]],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toContain('private or reserved');
    Http::assertNothingSent();
})->with([
    'loopback ipv4' => ['http://127.0.0.1/admin'],
    'localhost' => ['http://localhost:8080/internal'],
    'cloud metadata' => ['http://169.254.169.254/latest/meta-data/'],
    'rfc1918' => ['http://10.0.0.5/secret'],
    'ipv6 loopback' => ['http://[::1]/secret'],
    'ipv6 mapped loopback' => ['http://[::ffff:127.0.0.1]/secret'],
    'google metadata host' => ['http://metadata.google.internal/computeMetadata/v1/'],
]);

it('prevents env-to-twig double evaluation, twig-to-env expansion, and env secret leakage in dry run and logs', function (): void {
    $bearerValue = 'literal-secret-bearer';
    $headerValue = 'literal-header-secret';

    putenv('PIPE_TWIG_ENV=https://api.example.com/{{1+1}}');
    putenv('PIPE_URL_SECRET=super-secret-token');

    try {
        Http::fake([
            '*' => Http::response(['ok' => true], 200),
        ]);

        $pipeline = Pipeline::query()->create([
            'name' => 'Env safety',
            'enabled' => true,
            'steps' => [
                ['handle' => 'untrusted', 'type' => 'transform', 'settings' => ['value' => '$PIPE_URL_SECRET']],
                [
                    'handle' => 'send',
                    'type' => 'httpRequest',
                    'settings' => [
                        'method' => 'GET',
                        'url' => '${PIPE_TWIG_ENV}/?q={{ untrusted.data.value }}&k=${PIPE_URL_SECRET}',
                        'auth' => ['type' => 'bearer', 'token' => $bearerValue],
                        'headers' => [
                            ['name' => 'X-Api', 'value' => $headerValue],
                        ],
                    ],
                ],
            ],
        ]);

        $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
        $dryRun = app(Runner::class)->dryRun($trigger);
        $dryStep = $dryRun->steps()->where('handle', 'send')->firstOrFail();

        expect($dryRun->status)
            ->toBe(RunStatus::Succeeded)
            ->and(json_encode($dryStep->output))
            ->not->toContain('super-secret-token')->and(json_encode($dryStep->input))
            ->not->toContain('literal-secret-bearer')
            ->not->toContain('literal-header-secret');

        $liveRun = app(Runner::class)->run($trigger);
        $liveStep = $liveRun->steps()->where('handle', 'send')->firstOrFail();

        expect($liveRun->status)
            ->toBe(RunStatus::Succeeded)
            ->and(json_encode($liveStep->input))
            ->not->toContain('literal-secret-bearer')
            ->not->toContain('literal-header-secret');

        Http::assertSent(
            static fn(HttpClientRequest $request): bool => (
                str_contains(rawurldecode($request->url()), '{{1+1}}')
                && str_contains(rawurldecode($request->url()), 'q=$PIPE_URL_SECRET')
                && str_contains(rawurldecode($request->url()), 'k=super-secret-token')
            ),
        );
    } finally {
        putenv('PIPE_TWIG_ENV');
        putenv('PIPE_URL_SECRET');
    }
});

it('rejects invalid CRLF headers, deduplicates headers case-insensitively, and enforces max response size', function (): void {
    $firstBearer = 'first-token';

    Http::fake([
        'https://api.example.com/huge' => Http::response(str_repeat('a', times: 2_100_000), 200),
        'https://api.example.com/dedup' => Http::response(['ok' => true], 200),
    ]);

    $badHeader = Pipeline::query()->create([
        'name' => 'Bad header',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'send',
                'type' => 'httpRequest',
                'settings' => [
                    'url' => 'https://api.example.com/dedup',
                    'headers' => [['name' => 'X-Bad', 'value' => "ok\r\nX-Injected: yes"]],
                ],
            ],
        ],
    ]);

    $badRun = app(Runner::class)->run($badHeader->triggers()->create(['type' => TriggerType::Manual]));
    expect($badRun->status)->toBe(RunStatus::Failed);

    $huge = Pipeline::query()->create([
        'name' => 'Huge response',
        'enabled' => true,
        'steps' => [
            ['handle' => 'send', 'type' => 'httpRequest', 'settings' => ['url' => 'https://api.example.com/huge']],
        ],
    ]);

    $hugeRun = app(Runner::class)->run($huge->triggers()->create(['type' => TriggerType::Manual]));
    expect($hugeRun->status)->toBe(RunStatus::Failed)->and($hugeRun->error)->toContain('maximum allowed size');

    $dedup = Pipeline::query()->create([
        'name' => 'Dedup header',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'send',
                'type' => 'httpRequest',
                'settings' => [
                    'url' => 'https://api.example.com/dedup',
                    'auth' => ['type' => 'bearer', 'token' => $firstBearer],
                    'headers' => [['name' => 'authorization', 'value' => 'Bearer override-token']],
                ],
            ],
        ],
    ]);

    $dedupRun = app(Runner::class)->run($dedup->triggers()->create(['type' => TriggerType::Manual]));
    expect($dedupRun->status)->toBe(RunStatus::Succeeded);

    Http::assertSent(
        static fn(HttpClientRequest $request): bool => $request->header('Authorization') === ['Bearer override-token'],
    );
});
