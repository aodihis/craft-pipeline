<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\TriggerDispatcher;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StructuredTextResponse;
use Laravel\Ai\Responses\TextResponse;
use Laravel\Ai\StructuredAnonymousAgent;

it('prompts an anonymous agent with rendered Twig, no tools, and records tokens without re-rendering output', function (): void {
    AnonymousAgent::fake([
        new TextResponse('Summary with {{ 1 + 1 }}', new TextUsage(40, 25), new Meta('openai', 'gpt-test')),
    ])->preventStrayPrompts();

    $pipeline = Pipeline::query()->create([
        'name' => 'Summarize',
        'enabled' => true,
        'steps' => [
            ['handle' => 'prep', 'type' => 'transform', 'settings' => ['value' => 'Draft title']],
            [
                'handle' => 'summarize',
                'type' => 'agent',
                'settings' => [
                    'instructions' => 'Tone for {{ trigger.type }}',
                    'prompt' => 'Summarize: {{ steps.prep.value }}',
                    'provider' => 'openai',
                    'model' => 'gpt-test',
                ],
            ],
            ['handle' => 'echo', 'type' => 'transform', 'settings' => ['value' => '{{ steps.summarize.text }}']],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('id')->get();

    AnonymousAgent::assertPrompted(
        static fn(AgentPrompt $prompt): bool => (
            $prompt->prompt === 'Summarize: Draft title'
            && $prompt->agent->instructions() === 'Tone for manual'
            && $prompt->agent->tools() === []
            && $prompt->model === 'gpt-test'
        ),
    );

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[0]->tokens)
        ->toBeNull()
        ->and($records[1]->tokens)
        ->toBe(65)
        ->and($records[1]->output)
        ->toBe(['text' => 'Summary with {{ 1 + 1 }}'])
        ->and($records[2]->output)
        ->toBe(['value' => 'Summary with {{ 1 + 1 }}']);
});

it('validates structured output against the declared schema and strips undeclared fields', function (): void {
    StructuredAnonymousAgent::fake([
        new StructuredTextResponse(
            [
                'category' => 'news',
                'score' => 9,
                'confidence' => 0.85,
                'featured' => true,
                'tags' => ['craft', 'ai'],
                'extra' => 'ignored',
            ],
            '{"category":"news"}',
            new TextUsage(100, 50),
            new Meta('openai', 'gpt-test'),
        ),
    ])->preventStrayPrompts();

    $pipeline = Pipeline::query()->create([
        'name' => 'Classify',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'classify',
                'type' => 'agent',
                'settings' => [
                    'prompt' => 'Classify this',
                    'schema' => [
                        'category' => [
                            'type' => 'string',
                            'description' => 'Primary category',
                            'enum' => ['news', 'guide'],
                            'minLength' => 2,
                            'maxLength' => 10,
                        ],
                        'score' => ['type' => 'integer', 'min' => 1, 'max' => 10],
                        'confidence' => ['type' => 'number', 'min' => 0, 'max' => 1],
                        'featured' => ['type' => 'boolean'],
                        'tags' => ['type' => 'array', 'items' => 'string', 'min' => 1, 'max' => 3],
                        'note' => ['type' => 'string', 'required' => false],
                    ],
                ],
            ],
            [
                'handle' => 'format',
                'type' => 'transform',
                'settings' => ['value' => '{{ steps.classify.category }}:{{ steps.classify.score }}'],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('id')->get();

    StructuredAnonymousAgent::assertPrompted(static fn(AgentPrompt $prompt): bool => $prompt->agent->tools() === []);

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[0]->tokens)
        ->toBe(150)
        ->and($records[0]->output)
        ->toBe([
            'text' => '{"category":"news"}',
            'category' => 'news',
            'score' => 9,
            'confidence' => 0.85,
            'featured' => true,
            'tags' => ['craft', 'ai'],
        ])
        ->and($records[1]->output)
        ->toBe(['value' => 'news:9']);
});

it('rejects structured output that violates schema constraints while still recording consumed tokens', function (
    array $schema,
    array $payload,
): void {
    $json = json_encode($payload);

    StructuredAnonymousAgent::fake([
        new StructuredTextResponse($payload, is_string($json) ? $json : '{}', new TextUsage(30, 20), new Meta()),
    ])->preventStrayPrompts();

    $pipeline = Pipeline::query()->create([
        'name' => 'Schema check',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'agent',
                'type' => 'agent',
                'settings' => ['prompt' => 'Return structured data', 'schema' => $schema],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $step = $run->steps()->first();

    expect($run->status)
        ->toBe(RunStatus::Failed)
        ->and($run->error)
        ->toStartWith('Agent output failed schema validation:')
        ->and($step->tokens)
        ->toBe(50);
})->with([
    'missing required field' => [['category' => ['type' => 'string']], []],
    'wrong type' => [['count' => ['type' => 'integer']], ['count' => '5']],
    'disallowed enum value' => [
        ['category' => ['type' => 'string', 'enum' => ['news', 'guide']]],
        ['category' => 'spam'],
    ],
    'string below minLength' => [['slug' => ['type' => 'string', 'minLength' => 3]], ['slug' => 'ab']],
    'string over maxLength' => [['slug' => ['type' => 'string', 'maxLength' => 5]], ['slug' => 'too-long']],
    'number below min' => [['score' => ['type' => 'number', 'min' => 1]], ['score' => 0]],
    'number above max' => [['score' => ['type' => 'integer', 'max' => 10]], ['score' => 11]],
    'array below min items' => [['tags' => ['type' => 'array', 'items' => 'string', 'min' => 2]], ['tags' => ['one']]],
    'array above max items' => [
        ['tags' => ['type' => 'array', 'items' => 'string', 'max' => 1]],
        ['tags' => ['one', 'two']],
    ],
    'array item wrong type' => [['ids' => ['type' => 'array', 'items' => 'integer']], ['ids' => [1, 'two']]],
]);

it('trips the circuit breaker token cap after agent steps consume the daily budget', function (): void {
    AnonymousAgent::fake([
        new TextResponse('Done', new TextUsage(300, 200), new Meta()),
    ])->preventStrayPrompts();

    $pipeline = Pipeline::query()->create([
        'name' => 'Budgeted',
        'enabled' => true,
        'steps' => [['handle' => 'agent', 'type' => 'agent', 'settings' => ['prompt' => 'Hello']]],
        'limits' => ['tokensPerDay' => 500, 'debounceSeconds' => 0],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::EntrySaved]);
    $dispatcher = app(TriggerDispatcher::class);

    expect($dispatcher->dispatch($trigger, 1))->not->toBeNull();
    expect($dispatcher->dispatch($trigger, 2))->toBeNull();

    $pipeline->refresh();

    expect($pipeline->pausedAt)->not->toBeNull()->and($pipeline->pausedReason)->toBe('Token cap reached (500/day).');
});

it('fails before calling the model when prompt or schema settings are invalid', function (
    array $settings,
    string $expectedError,
): void {
    AnonymousAgent::fake()->preventStrayPrompts();
    StructuredAnonymousAgent::fake()->preventStrayPrompts();

    $pipeline = Pipeline::query()->create([
        'name' => 'Invalid agent',
        'enabled' => true,
        'steps' => [['handle' => 'agent', 'type' => 'agent', 'settings' => $settings]],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));

    AnonymousAgent::assertNeverPrompted();
    StructuredAnonymousAgent::assertNeverPrompted();

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe($expectedError);
})->with([
    'empty prompt' => [['prompt' => '   '], 'Agent prompt cannot be empty.'],
    'blank rendered prompt' => [['prompt' => '{{ steps.missing.text }}'], 'Agent prompt cannot be empty.'],
    'non-array schema' => [
        ['prompt' => 'Hi', 'schema' => 'text'],
        'Agent schema must be an array of field definitions.',
    ],
    'unnamed schema field' => [
        ['prompt' => 'Hi', 'schema' => ['' => ['type' => 'string']]],
        'Each agent schema field must be a named definition.',
    ],
    'unsupported schema type' => [
        ['prompt' => 'Hi', 'schema' => ['meta' => ['type' => 'object']]],
        'Unsupported schema type for field "meta".',
    ],
    'non-string schema type' => [
        ['prompt' => 'Hi', 'schema' => ['meta' => ['type' => ['string']]]],
        'Unsupported schema type for field "meta".',
    ],
]);

it('ignores float string bounds and defaults non-scalar array item types to string', function (): void {
    StructuredAnonymousAgent::fake([
        new StructuredTextResponse(
            ['slug' => 'ok', 'tags' => ['a', 'b']],
            '{"slug":"ok","tags":["a","b"]}',
            new TextUsage(10, 5),
            new Meta(),
        ),
    ])->preventStrayPrompts();

    $pipeline = Pipeline::query()->create([
        'name' => 'Safe bounds',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'agent',
                'type' => 'agent',
                'settings' => [
                    'prompt' => 'Test',
                    'schema' => [
                        'slug' => ['type' => 'string', 'maxLength' => 5.5],
                        'tags' => ['type' => 'array', 'items' => 'array'],
                    ],
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($run->steps()->first()->output)
        ->toBe(['text' => '{"slug":"ok","tags":["a","b"]}', 'slug' => 'ok', 'tags' => ['a', 'b']]);
});
