<?php

declare(strict_types=1);

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Exceptions\UnknownStep;
use aodihis\craftpipeline\Http\Controllers\EditController;
use aodihis\craftpipeline\Http\Controllers\SavePipelineController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Steps\CustomStep;
use aodihis\craftpipeline\Tests\Support\FailingStep;
use aodihis\craftpipeline\Tests\Support\NotifySlackStep;
use aodihis\craftpipeline\Tests\Support\RecordingStep;
use Illuminate\Http\Request;

it('makes a registered step', function (): void {
    $steps = new Steps();
    $steps->register(RecordingStep::class);

    expect($steps->make('recording'))->toBeInstanceOf(RecordingStep::class);
    expect($steps->types())->toBe(['recording']);
});

it('throws for an unknown type', function (): void {
    new Steps()->make('missing');
})->throws(UnknownStep::class, 'No step is registered for type "missing".');

it('rejects non-concrete classes or steps with blank types', function (): void {
    $steps = new Steps();

    expect(static fn() => $steps->register(stdClass::class))
        ->toThrow(InvalidArgumentException::class, 'concrete class');

    expect(static fn() => $steps->register(CustomStep::class))
        ->toThrow(InvalidArgumentException::class, 'concrete class');

    $blankType = new class implements Step {
        public static function type(): string
        {
            return '   ';
        }

        public static function label(): string
        {
            return 'Blank';
        }

        public function run(RunContext $context, array $settings): array
        {
            return [];
        }
    };

    expect(static fn() => $steps->register($blankType::class))
        ->toThrow(InvalidArgumentException::class, 'non-empty type');
});

it('describes custom steps for the editor and excludes built-in steps', function (): void {
    $steps = new Steps();
    $steps->registerBuiltIn(FailingStep::class);
    $steps->register(NotifySlackStep::class, RecordingStep::class);

    $minimal = new class extends CustomStep {
        public static function type(): string
        {
            return 'minimalCustom';
        }

        public static function label(): string
        {
            return 'Minimal Custom';
        }

        public function run(RunContext $context, array $settings): array
        {
            return [];
        }
    };

    $steps->register($minimal::class);

    expect($steps->customDefinitions())->toBe([
        [
            'type' => 'notifySlack',
            'label' => 'Notify Slack',
            'icon' => 'comment',
            'group' => 'Connect',
            'about' => 'Post a message to a Slack channel',
            'fields' => [
                ['key' => 'channel', 'label' => 'Channel', 'help' => 'Channel name, e.g. #general.'],
                ['key' => 'message', 'label' => 'Message', 'editor' => 'template'],
                ['key' => 'threadTs', 'label' => 'Thread TS', 'optional' => true, 'plain' => true],
            ],
            'outputs' => ['messageTs', 'ok'],
        ],
        [
            'type' => 'recording',
            'label' => 'Recording',
            'icon' => 'puzzle-piece',
            'group' => 'Custom',
            'about' => '',
            'fields' => [],
            'outputs' => [],
        ],
        [
            'type' => 'minimalCustom',
            'label' => 'Minimal Custom',
            'icon' => 'puzzle-piece',
            'group' => 'Custom',
            'about' => '',
            'fields' => [],
            'outputs' => [],
        ],
    ]);
});

it('exposes registered custom steps in the editor and saves and runs them', function (): void {
    app(Steps::class)->register(NotifySlackStep::class);

    $editResponse = app(EditController::class)();
    $page = $editResponse->toResponse(Request::create('/pipeline/new', 'GET', server: ['HTTP_X_INERTIA' => 'true']));
    $props = json_decode((string) $page->getContent(), associative: true, flags: JSON_THROW_ON_ERROR)['props'];

    expect(collect($props['customSteps'])->firstWhere('type', 'notifySlack'))->toMatchArray([
        'type' => 'notifySlack',
        'label' => 'Notify Slack',
        'group' => 'Connect',
        'outputs' => ['messageTs', 'ok'],
    ]);

    $request = Request::create('/pipeline', 'POST', [
        'name' => 'Slack alert',
        'enabled' => true,
        'triggers' => [['type' => 'manual', 'settings' => []]],
        'steps' => [
            [
                'handle' => 'notify_slack',
                'type' => 'notifySlack',
                'settings' => ['channel' => '#ops', 'message' => 'Hello'],
            ],
        ],
    ]);

    app(SavePipelineController::class)($request, app(Pipelines::class));

    $pipeline = Pipeline::query()->with('triggers')->firstOrFail();
    $run = app(Runner::class)->run($pipeline->triggers->first());
    $run->load('steps');

    expect($run->steps)->toHaveCount(1);
    expect($run->steps[0]->output)->toBe([
        'messageTs' => '1700000000.000100',
        'ok' => true,
        'channel' => '#ops',
    ]);
});

it('exposes rich CustomStep field types in MCP schemas and enforces validateSettings on save', function (): void {
    $richStep = new class extends CustomStep {
        public static function type(): string
        {
            return 'richCustom';
        }

        public static function label(): string
        {
            return 'Rich Custom';
        }

        public static function fields(): array
        {
            return [
                [
                    'key' => 'mode',
                    'label' => 'Mode',
                    'type' => 'select',
                    'options' => [
                        ['value' => 'fast', 'label' => 'Fast'],
                        ['value' => 'safe', 'label' => 'Safe'],
                    ],
                ],
                ['key' => 'retries', 'label' => 'Retries', 'type' => 'number', 'optional' => true],
                ['key' => 'dryOnly', 'label' => 'Dry only', 'type' => 'checkbox'],
                ['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'optional' => true],
            ];
        }

        public static function validateSettings(array $settings): ?string
        {
            if (($settings['mode'] ?? '') !== 'fast' && ($settings['mode'] ?? '') !== 'safe') {
                return 'Mode must be fast or safe.';
            }

            return null;
        }

        public function run(RunContext $context, array $settings): array
        {
            return [];
        }
    };

    $steps = app(Steps::class);
    $steps->register($richStep::class);

    $definition = collect($steps->customDefinitions())->firstWhere('type', 'richCustom');
    $schema = aodihis\craftpipeline\Mcp\NodeSchemas::step('richCustom', $definition);

    expect($schema['settings']['mode'])
        ->toMatchArray([
            'type' => 'string',
            'required' => true,
            'enum' => ['fast', 'safe'],
        ])
        ->and($schema['settings']['retries'])
        ->toMatchArray([
            'type' => 'number',
            'required' => false,
        ])
        ->and($schema['settings']['dryOnly'])
        ->toMatchArray([
            'type' => 'boolean',
            'required' => false,
        ]);

    $invalidRequest = Request::create('/pipeline', 'POST', [
        'name' => 'Bad Custom',
        'enabled' => true,
        'triggers' => [['type' => 'manual', 'settings' => []]],
        'steps' => [
            ['handle' => 'rich', 'type' => 'richCustom', 'settings' => ['mode' => 'broken']],
        ],
    ]);

    expect(static fn() => app(SavePipelineController::class)($invalidRequest, app(Pipelines::class)))
        ->toThrow(Illuminate\Validation\ValidationException::class, 'Mode must be fast or safe.');

    $validRequest = Request::create('/pipeline', 'POST', [
        'name' => 'Good Custom',
        'enabled' => true,
        'triggers' => [['type' => 'manual', 'settings' => []]],
        'steps' => [
            [
                'handle' => 'rich',
                'type' => 'richCustom',
                'settings' => ['mode' => 'safe', 'retries' => 2, 'dryOnly' => true],
            ],
        ],
    ]);

    app(SavePipelineController::class)($validRequest, app(Pipelines::class));

    expect(Pipeline::query()->where('name', 'Good Custom')->exists())->toBeTrue();
});
