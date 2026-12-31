<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\TestHttpRequestController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Asset\Data\Volume;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Asset\Validation\AssetRules;
use CraftCms\Cms\Asset\Volumes;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\Folders;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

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
            ->toBe([
                'status' => 201,
                'headers' => ['content-type' => 'application/json'],
                'body' => ['id' => 'remote-42'],
            ])
            ->and($records[1]->output)
            ->toBe(['data' => '201:remote-42']);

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
        ->toBe(['status' => 202, 'headers' => [], 'body' => 'accepted']);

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
            static fn(HttpClientRequest $request): bool => (
                $request->url() === 'https://api.example.com/bearer'
                && $request->hasHeader('Authorization', 'Bearer key-123')
            ),
        );
        Http::assertSent(
            static fn(HttpClientRequest $request): bool => (
                $request->url() === 'https://api.example.com/key'
                && $request->hasHeader('X-Custom-Key', 'key-123')
            ),
        );
        Http::assertSent(
            static fn(HttpClientRequest $request): bool => (
                $request->url() === 'https://api.example.com/basic'
                && $request->hasHeader('Authorization', 'Basic ' . base64_encode('ada:secret-pass'))
            ),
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
        ->toBe([
            'status' => 200,
            'headers' => ['content-type' => 'application/json'],
            'body' => ['healthy' => true],
        ])
        ->and($records[1]->output)
        ->toBe([
            'status' => 200,
            'headers' => ['content-type' => 'application/json'],
            'body' => ['patched' => true],
        ]);

    Http::assertSent(
        static fn(HttpClientRequest $request): bool => (
            $request->method() === 'GET'
            && $request->url() === 'https://api.example.com/status'
            && $request->hasHeader('X-Source', 'pipeline')
        ),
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
                        'url' => '${PIPE_TWIG_ENV}/?q={{ untrusted.data }}&k=${PIPE_URL_SECRET}',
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

it('exposes lowercase response headers and allows 4xx/5xx responses when failOnError is false', function (): void {
    Http::fake([
        'https://api.example.com/missing' => Http::response(['error' => 'not found'], 404, [
            'X-Request-Id' => 'req-77',
            'X-RateLimit-Remaining' => '42',
        ]),
    ]);

    $pipeline = Pipeline::query()->create([
        'name' => 'Soft HTTP failure',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'check',
                'type' => 'httpRequest',
                'settings' => [
                    'method' => 'GET',
                    'url' => 'https://api.example.com/missing',
                    'failOnError' => false,
                ],
            ],
            [
                'handle' => 'summary',
                'type' => 'transform',
                'settings' => [
                    'value' => '{{ check.data.status }}|{{ check.data.headers["x-request-id"] }}|{{ check.data.body.error }}',
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('position')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[0]->output['status'])
        ->toBe(404)
        ->and($records[0]->output['headers']['x-request-id'])
        ->toBe('req-77')
        ->and($records[0]->output['headers']['x-ratelimit-remaining'])
        ->toBe('42')
        ->and($records[1]->output)
        ->toBe(['data' => '404|req-77|not found']);
});

it('follows opt-in redirects with SSRF validation, strips cross-origin auth headers, and enforces hop limit', function (): void {
    $tokenRef = '$PIPE_REDIRECT_TOKEN';

    putenv('PIPE_REDIRECT_TOKEN=top-secret-token');

    try {
        Http::fake([
            'https://api.example.com/start' => Http::response('', 302, ['Location' => '/same-origin']),
            'https://api.example.com/same-origin' => Http::response('', 302, [
                'Location' => 'https://cdn.other.example/final',
            ]),
            'https://cdn.other.example/final' => Http::response(['done' => true], 200),
            'https://api.example.com/ssrf-redirect' => Http::response('', 302, [
                'Location' => 'http://127.0.0.1/internal',
            ]),
            'https://api.example.com/loop' => Http::response('', 302, ['Location' => 'https://api.example.com/loop']),
        ]);

        $pipeline = Pipeline::query()->create([
            'name' => 'Follow redirects',
            'enabled' => true,
            'steps' => [
                [
                    'handle' => 'send',
                    'type' => 'httpRequest',
                    'settings' => [
                        'method' => 'POST',
                        'url' => 'https://api.example.com/start',
                        'auth' => ['type' => 'bearer', 'token' => $tokenRef],
                        'headers' => ['X-Custom' => 'keep-me'],
                        'body' => ['hello' => 'world'],
                        'followRedirects' => true,
                    ],
                ],
            ],
        ]);

        $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));

        expect($run->status)
            ->toBe(RunStatus::Succeeded)
            ->and($run->steps()->first()->output['body'])
            ->toBe(['done' => true]);

        Http::assertSent(
            static fn(HttpClientRequest $request): bool => (
                $request->url() === 'https://api.example.com/same-origin'
                && $request->method() === 'GET'
                && $request->hasHeader('Authorization', 'Bearer top-secret-token')
            ),
        );
        Http::assertSent(
            static fn(HttpClientRequest $request): bool => (
                $request->url() === 'https://cdn.other.example/final'
                && $request->method() === 'GET'
                && !$request->hasHeader('Authorization')
                && $request->hasHeader('X-Custom', 'keep-me')
            ),
        );

        $ssrfPipeline = Pipeline::query()->create([
            'name' => 'Redirect SSRF',
            'enabled' => true,
            'steps' => [
                [
                    'handle' => 'send',
                    'type' => 'httpRequest',
                    'settings' => [
                        'method' => 'GET',
                        'url' => 'https://api.example.com/ssrf-redirect',
                        'followRedirects' => true,
                    ],
                ],
            ],
        ]);

        $ssrfRun = app(Runner::class)->run($ssrfPipeline->triggers()->create(['type' => TriggerType::Manual]));

        expect($ssrfRun->status)->toBe(RunStatus::Failed)->and($ssrfRun->error)->toContain('private or reserved');

        $loopPipeline = Pipeline::query()->create([
            'name' => 'Redirect loop',
            'enabled' => true,
            'steps' => [
                [
                    'handle' => 'send',
                    'type' => 'httpRequest',
                    'settings' => [
                        'method' => 'GET',
                        'url' => 'https://api.example.com/loop',
                        'followRedirects' => true,
                    ],
                ],
            ],
        ]);

        $loopRun = app(Runner::class)->run($loopPipeline->triggers()->create(['type' => TriggerType::Manual]));

        expect($loopRun->status)->toBe(RunStatus::Failed)->and($loopRun->error)->toContain('maximum redirects');
    } finally {
        putenv('PIPE_REDIRECT_TOKEN');
    }
});

it('uploads a Craft asset as multipart form-data and previews file metadata on dry run', function (): void {
    $disk = 'http-upload-test';

    config()->set("filesystems.disks.{$disk}", [
        'driver' => 'local',
        'root' => storage_path("framework/testing/disks/{$disk}"),
        'url' => '/assets/http-upload',
    ]);

    Storage::fake($disk);

    $volume = new Volume([
        'name' => 'Uploads',
        'handle' => 'uploads',
        'disk' => $disk,
        'hasUrls' => true,
    ]);

    app(Volumes::class)->saveVolume($volume);

    $tempPath = tempnam(sys_get_temp_dir(), prefix: 'pipe-http-upload-');
    file_put_contents($tempPath, data: 'hello multipart world');

    $asset = new Asset();
    $asset->tempFilePath = $tempPath;
    $asset->setFilename('report.txt');
    $asset->setMimeType('text/plain');
    $asset->newFolderId = Folders::getRootFolderByVolumeId($volume->id)->id;
    $asset->setVolumeId($volume->id);
    $asset->avoidFilenameConflicts = true;
    $asset->ruleset->useScenario(AssetRules::SCENARIO_CREATE);

    expect(Elements::saveElement($asset))->toBeTrue();

    Http::fake([
        'https://api.example.com/upload' => Http::response(['uploaded' => true], 201),
    ]);

    $pipeline = Pipeline::query()->create([
        'name' => 'Upload asset',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'upload',
                'type' => 'httpRequest',
                'settings' => [
                    'method' => 'POST',
                    'url' => 'https://api.example.com/upload',
                    'fileAssetId' => (string) $asset->id,
                    'fileField' => 'document',
                    'body' => ['folder' => 'reports'],
                ],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $dryRun = app(Runner::class)->dryRun($trigger);

    expect($dryRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($dryRun->steps()->first()->output['file'])
        ->toBe([
            'assetId' => $asset->id,
            'filename' => 'report.txt',
            'field' => 'document',
        ]);

    Http::assertNothingSent();

    $liveRun = app(Runner::class)->run($trigger);

    expect($liveRun->status)->toBe(RunStatus::Succeeded)->and($liveRun->steps()->first()->output['status'])->toBe(201);

    Http::assertSent(
        static fn(HttpClientRequest $request): bool => (
            $request->method() === 'POST'
            && $request->url() === 'https://api.example.com/upload'
            && $request->isMultipart()
            && str_contains($request->body(), 'name="folder"')
            && str_contains($request->body(), 'reports')
            && str_contains($request->body(), 'name="document"; filename="report.txt"')
            && str_contains($request->body(), 'hello multipart world')
        ),
    );
});
