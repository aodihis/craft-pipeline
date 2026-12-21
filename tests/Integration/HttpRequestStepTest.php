<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\Steps;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('registers the httpRequest step on plugin boot', function (): void {
    expect(app(Steps::class)->labels())->toHaveKey('httpRequest', 'HTTP request');
});

it('sends an HTTP request with Twig URL, env headers and JSON body and exposes response to later steps', function (): void {
    putenv('PLINE_TEST_TOKEN=secret-xyz');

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
                        'url' => 'https://api.example.com/items/{{ trigger.type }}',
                        'headers' => [
                            ['name' => 'Authorization', 'value' => 'Bearer ${PLINE_TEST_TOKEN}'],
                            ['name' => 'X-Direct', 'value' => '$PLINE_TEST_TOKEN'],
                        ],
                        'body' => ['source' => '{{ trigger.type }}'],
                    ],
                ],
                [
                    'handle' => 'echo',
                    'type' => 'transform',
                    'settings' => ['value' => '{{ steps.send.status }}:{{ steps.send.body.id }}'],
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
            static fn(Request $request): bool => (
                $request->method() === 'POST'
                && $request->url() === 'https://api.example.com/items/manual'
                && $request->hasHeader('Authorization', 'Bearer secret-xyz')
                && $request->hasHeader('X-Direct', 'secret-xyz')
                && $request['source'] === 'manual'
            ),
        );
    } finally {
        putenv('PLINE_TEST_TOKEN');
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
                    'body' => '{"trigger":"{{ trigger.type }}"}',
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
        static fn(Request $request): bool => (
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
    putenv('PLINE_SECRET_HEADER=top-secret-value');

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
                        'headers' => ['Authorization' => 'Bearer ${PLINE_SECRET_HEADER}'],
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
        putenv('PLINE_SECRET_HEADER');
    }
});
