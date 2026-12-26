<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\AiOptions;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Ai\Settings as AiSettings;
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
                    'instructions' => 'Tone for {{ manual.type }}',
                    'prompt' => 'Summarize: {{ prep.data.value }}',
                    'provider' => 'openai',
                    'model' => 'gpt-test',
                ],
            ],
            ['handle' => 'echo', 'type' => 'transform', 'settings' => ['value' => '{{ summarize.data.text }}']],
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
                'settings' => ['value' => '{{ classify.data.category }}:{{ classify.data.score }}'],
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
    'number below float min' => [['score' => ['type' => 'number', 'min' => 0.5]], ['score' => 0.4]],
    'number above float max' => [['score' => ['type' => 'number', 'max' => 9.5]], ['score' => 9.6]],
    'number above max' => [['score' => ['type' => 'integer', 'max' => 10]], ['score' => 11]],
    'array below min items' => [['tags' => ['type' => 'array', 'items' => 'string', 'min' => 2]], ['tags' => ['one']]],
    'array above max items' => [
        ['tags' => ['type' => 'array', 'items' => 'string', 'max' => 1]],
        ['tags' => ['one', 'two']],
    ],
    'array item wrong type' => [['ids' => ['type' => 'array', 'items' => 'integer']], ['ids' => [1, 'two']]],
]);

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
    'blank rendered prompt' => [['prompt' => '{{ missing.data.text }}'], 'Agent prompt cannot be empty.'],
    'non-array schema' => [
        ['prompt' => 'Hi', 'schema' => 'text'],
        'Agent schema must be an array of field definitions.',
    ],
    'unnamed schema field' => [
        ['prompt' => 'Hi', 'schema' => ['' => ['type' => 'string']]],
        'Each agent schema field must be a named definition.',
    ],
    'non-string schema field name' => [
        ['prompt' => 'Hi', 'schema' => [['type' => 'string']]],
        'Each agent schema field must be a named definition.',
    ],
    'non-array schema field definition' => [
        ['prompt' => 'Hi', 'schema' => ['title' => 'string']],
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

it('ignores float bounds on string and integer fields and defaults non-scalar array item types to string', function (): void {
    StructuredAnonymousAgent::fake([
        new StructuredTextResponse(
            ['slug' => 'exceeds-five', 'count' => 1, 'tags' => ['a', 'b']],
            '{"slug":"exceeds-five","count":1,"tags":["a","b"]}',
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
                        'count' => ['type' => 'integer', 'min' => 1.5, 'max' => 10],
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
        ->toBe([
            'text' => '{"slug":"exceeds-five","count":1,"tags":["a","b"]}',
            'slug' => 'exceeds-five',
            'count' => 1,
            'tags' => ['a', 'b'],
        ]);
});

it('parses free-form JSON output including fenced JSON and exposes both text and json to later steps', function (): void {
    AnonymousAgent::fake([
        new TextResponse(
            "```json\n{\"title\":\"Hello\",\"tags\":[\"craft\"]}\n```",
            new TextUsage(20, 15),
            new Meta('openai', 'gpt-test'),
        ),
    ])->preventStrayPrompts();

    $pipeline = Pipeline::query()->create([
        'name' => 'Free-form JSON',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'extract',
                'type' => 'agent',
                'settings' => [
                    'prompt' => 'Extract data',
                    'outputFormat' => 'json',
                ],
            ],
            [
                'handle' => 'use',
                'type' => 'transform',
                'settings' => ['value' => '{{ extract.data.json.title }}:{{ extract.data.json.tags[0] }}'],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('id')->get();

    AnonymousAgent::assertPrompted(static fn(AgentPrompt $prompt): bool => str_contains(
        (string) $prompt->agent->instructions(),
        'Respond with valid JSON only.',
    ));

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[0]->output)
        ->toBe([
            'text' => "```json\n{\"title\":\"Hello\",\"tags\":[\"craft\"]}\n```",
            'json' => ['title' => 'Hello', 'tags' => ['craft']],
        ])
        ->and($records[1]->output)
        ->toBe(['value' => 'Hello:craft']);
});

it('fails when free-form JSON mode receives invalid JSON while still recording tokens', function (): void {
    AnonymousAgent::fake([
        new TextResponse('not json at all', new TextUsage(12, 8), new Meta()),
    ])->preventStrayPrompts();

    $pipeline = Pipeline::query()->create([
        'name' => 'Bad JSON',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'extract',
                'type' => 'agent',
                'settings' => [
                    'prompt' => 'Extract data',
                    'outputFormat' => 'json',
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $step = $run->steps()->first();

    expect($run->status)
        ->toBe(RunStatus::Failed)
        ->and($run->error)
        ->toStartWith('Agent did not return valid JSON:')
        ->and($step->tokens)
        ->toBe(20);
});

it('uses Craft AI default text provider and model when step settings omit them and exposes options for the editor', function (): void {
    $aiSettings = app(AiSettings::class);

    $aiSettings->defaults = [
        'text' => [
            'provider' => 'anthropic',
            'model' => 'claude-test',
        ],
    ];

    AnonymousAgent::fake([
        new TextResponse('From Craft default', new TextUsage(10, 5), new Meta('anthropic', 'claude-test')),
    ])->preventStrayPrompts();

    $pipeline = Pipeline::query()->create([
        'name' => 'Craft AI default',
        'enabled' => true,
        'steps' => [
            ['handle' => 'ask', 'type' => 'agent', 'settings' => ['prompt' => 'Hello']],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));

    AnonymousAgent::assertPrompted(static fn(AgentPrompt $prompt): bool => $prompt->model === 'claude-test');

    $editorAi = app(AiOptions::class)->forEditor();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($editorAi['defaultProvider'])
        ->toBe('anthropic')
        ->and($editorAi['defaultModel'])
        ->toBe('claude-test')
        ->and($editorAi['providers'])
        ->toBeArray()
        ->not->toBeEmpty();
});

it('supports standard nested JSON Schema objects and exposes nested fields to later steps', function (): void {
    StructuredAnonymousAgent::fake([
        new StructuredTextResponse(
            [
                'summary' => 'Great launch',
                'author' => ['name' => 'Ada', 'role' => 'Editor'],
                'items' => [['label' => 'Speed', 'score' => 9]],
            ],
            '{"summary":"Great launch"}',
            new TextUsage(40, 20),
            new Meta('openai', 'gpt-test'),
        ),
    ])->preventStrayPrompts();

    $pipeline = Pipeline::query()->create([
        'name' => 'Nested JSON Schema',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'analyze',
                'type' => 'agent',
                'settings' => [
                    'prompt' => 'Analyze this entry',
                    'outputFormat' => 'json',
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'summary' => ['type' => 'string'],
                            'author' => [
                                'type' => 'object',
                                'properties' => [
                                    'name' => ['type' => 'string'],
                                    'role' => ['type' => 'string'],
                                ],
                                'required' => ['name'],
                            ],
                            'items' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'label' => ['type' => 'string'],
                                        'score' => ['type' => 'integer'],
                                    ],
                                    'required' => ['label', 'score'],
                                ],
                            ],
                        ],
                        'required' => ['summary', 'author'],
                    ],
                ],
            ],
            [
                'handle' => 'use',
                'type' => 'transform',
                'settings' => [
                    'value' => '{{ analyze.data.author.name }}:{{ analyze.data.items[0].label }}',
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[0]->output)
        ->toBe([
            'text' => '{"summary":"Great launch"}',
            'summary' => 'Great launch',
            'author' => ['name' => 'Ada', 'role' => 'Editor'],
            'items' => [['label' => 'Speed', 'score' => 9]],
        ])
        ->and($records[1]->output)
        ->toBe(['value' => 'Ada:Speed']);
});

it('enforces JSON Schema $ref constraints, handles field named properties, and enforces enum on array items', function (): void {
    StructuredAnonymousAgent::fake([
        new StructuredTextResponse(['tag' => 'invalid-tag'], '{"tag":"invalid-tag"}', new TextUsage(10, 5), new Meta()),
    ])->preventStrayPrompts();

    $refPipeline = Pipeline::query()->create([
        'name' => 'Ref schema',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'agent',
                'type' => 'agent',
                'settings' => [
                    'prompt' => 'Classify',
                    'schema' => [
                        'type' => 'object',
                        '$defs' => [
                            'allowedTag' => [
                                'type' => 'string',
                                'enum' => ['news', 'guide'],
                                'maxLength' => 5,
                            ],
                        ],
                        'properties' => [
                            'tag' => ['$ref' => '#/$defs/allowedTag'],
                        ],
                        'required' => ['tag'],
                    ],
                ],
            ],
        ],
    ]);

    $refRun = app(Runner::class)->run($refPipeline->triggers()->create(['type' => TriggerType::Manual]));

    expect($refRun->status)
        ->toBe(RunStatus::Failed)
        ->and($refRun->error)
        ->toStartWith('Agent output failed schema validation:');

    StructuredAnonymousAgent::fake([
        new StructuredTextResponse(
            ['properties' => 'valid', 'flag' => true, 'tags' => ['news']],
            '{"properties":"valid","flag":true,"tags":["news"]}',
            new TextUsage(10, 5),
            new Meta(),
        ),
        new StructuredTextResponse(
            ['properties' => 'valid', 'flag' => true, 'tags' => ['bad-item']],
            '{"properties":"valid","flag":true,"tags":["bad-item"]}',
            new TextUsage(10, 5),
            new Meta(),
        ),
    ])->preventStrayPrompts();

    $simplePipeline = Pipeline::query()->create([
        'name' => 'Simple map with properties field',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'agent',
                'type' => 'agent',
                'settings' => [
                    'prompt' => 'Return fields',
                    'schema' => [
                        'properties' => ['type' => 'string', 'maxLength' => 20],
                        'flag' => ['type' => 'boolean', 'min' => 1, 'max' => 2],
                        'tags' => ['type' => 'array', 'items' => 'string', 'enum' => ['news', 'guide']],
                    ],
                ],
            ],
        ],
    ]);

    $trigger = $simplePipeline->triggers()->create(['type' => TriggerType::Manual]);
    $okRun = app(Runner::class)->run($trigger);
    $badEnumRun = app(Runner::class)->run($trigger);

    expect($okRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($okRun->steps()->first()->output['properties'])
        ->toBe('valid')
        ->and($badEnumRun->status)
        ->toBe(RunStatus::Failed);
});
