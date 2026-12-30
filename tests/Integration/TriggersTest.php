<?php

declare(strict_types=1);

use aodihis\craftpipeline\Console\Commands\ListPipelinesCommand;
use aodihis\craftpipeline\Contracts\Trigger as TriggerContract;
use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Exceptions\UnknownTrigger;
use aodihis\craftpipeline\Http\Controllers\EditController;
use aodihis\craftpipeline\Http\Controllers\IndexController;
use aodihis\craftpipeline\Http\Controllers\RunController;
use aodihis\craftpipeline\Http\Controllers\RunsController;
use aodihis\craftpipeline\Http\Controllers\RunStatusController;
use aodihis\craftpipeline\Http\Controllers\SavePipelineController;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Mcp\NodeSchemas;
use aodihis\craftpipeline\Mcp\PipelineCapabilities;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\PipelinePortability;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\RunRetrier;
use aodihis\craftpipeline\Services\Runs;
use aodihis\craftpipeline\Services\TriggerDispatcher;
use aodihis\craftpipeline\Services\Triggers;
use aodihis\craftpipeline\Tests\Support\OrderCompletedTrigger;
use aodihis\craftpipeline\Triggers\CustomTrigger;
use CraftCms\Cms\Element\Enums\PropagationMethod;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\FieldLayoutTab;
use CraftCms\Cms\FieldLayout\LayoutElements\Entries\EntryTitleField;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Mcp\Server\Exception\ToolCallException;

it('registers custom triggers, builds metadata, and resolves labels and default handles', function (): void {
    $minimal = new class extends CustomTrigger {
        public static function type(): string
        {
            return 'webhookReceived';
        }

        public static function label(): string
        {
            return 'Webhook received';
        }
    };

    $rawContract = new class implements TriggerContract {
        public static function type(): string
        {
            return 'rawPing';
        }

        public static function label(): string
        {
            return 'Raw ping';
        }

        public function matches(array $settings, array $payload): bool
        {
            return true;
        }
    };

    $triggers = new Triggers();
    $triggers->register(OrderCompletedTrigger::class, $minimal::class, $rawContract::class);

    expect($triggers->has('manual'))
        ->toBeTrue()
        ->and($triggers->has('orderCompleted'))
        ->toBeTrue()
        ->and($triggers->has('missing'))
        ->toBeFalse()
        ->and($triggers->isCustom('manual'))
        ->toBeFalse()
        ->and($triggers->isCustom('orderCompleted'))
        ->toBeTrue()
        ->and($triggers->make('orderCompleted'))
        ->toBeInstanceOf(OrderCompletedTrigger::class)
        ->and($triggers->types())
        ->toContain('manual', 'orderCompleted', 'webhookReceived', 'rawPing')
        ->and($triggers->label(TriggerType::EntrySaved))
        ->toBe('Entry saved')
        ->and($triggers->label('entrySaved'))
        ->toBe('Entry saved')
        ->and($triggers->label('orderCompleted'))
        ->toBe('Order completed')
        ->and($triggers->label('legacyTrigger'))
        ->toBe('legacyTrigger')
        ->and($triggers->defaultHandle(TriggerType::Manual))
        ->toBe('manual')
        ->and($triggers->defaultHandle('entryCreated'))
        ->toBe('entry_created')
        ->and($triggers->defaultHandle('orderCompleted'))
        ->toBe('order_completed')
        ->and($triggers->defaultHandle('rawPing'))
        ->toBe('raw_ping')
        ->and($triggers->defaultHandle('unregisteredEvent'))
        ->toBe('unregistered_event');

    expect($triggers->customDefinitions())->toBe([
        [
            'type' => 'orderCompleted',
            'label' => 'Order completed',
            'icon' => 'cart',
            'about' => 'Fires when a storefront order is completed',
            'defaultHandle' => 'order_completed',
            'fields' => OrderCompletedTrigger::fields(),
            'outputs' => ['orderId', 'total', 'currency', 'summary'],
        ],
        [
            'type' => 'webhookReceived',
            'label' => 'Webhook received',
            'icon' => 'bolt',
            'about' => '',
            'defaultHandle' => 'webhook_received',
            'fields' => [],
            'outputs' => [],
        ],
        [
            'type' => 'rawPing',
            'label' => 'Raw ping',
            'icon' => 'bolt',
            'about' => '',
            'defaultHandle' => 'raw_ping',
            'fields' => [],
            'outputs' => [],
        ],
    ]);
});

it('rejects invalid, built-in colliding, blank, and duplicate trigger registrations', function (): void {
    $triggers = new Triggers();

    expect(static fn() => $triggers->make('missing'))
        ->toThrow(UnknownTrigger::class, 'No trigger is registered for type "missing".');

    expect(static fn() => $triggers->register(stdClass::class))
        ->toThrow(InvalidArgumentException::class, 'concrete class');

    expect(static fn() => $triggers->register(CustomTrigger::class))
        ->toThrow(InvalidArgumentException::class, 'concrete class');

    $blank = new class extends CustomTrigger {
        public static function type(): string
        {
            return '   ';
        }

        public static function label(): string
        {
            return 'Blank';
        }
    };

    expect(static fn() => $triggers->register($blank::class))
        ->toThrow(InvalidArgumentException::class, 'non-empty type');

    $builtInCollision = new class extends CustomTrigger {
        public static function type(): string
        {
            return 'entrySaved';
        }

        public static function label(): string
        {
            return 'Shadowed';
        }
    };

    expect(static fn() => $triggers->register($builtInCollision::class))
        ->toThrow(InvalidArgumentException::class, 'conflicts with a built-in trigger');

    $triggers->register(OrderCompletedTrigger::class);

    expect(static fn() => $triggers->register(OrderCompletedTrigger::class))
        ->toThrow(InvalidArgumentException::class, 'already registered');
});

it('saves, validates, edits, and hydrates models for registered custom triggers', function (): void {
    app(Triggers::class)->register(OrderCompletedTrigger::class);

    $newEdit = app(EditController::class)();

    $newProps = json_decode((string) $newEdit->toResponse(Request::create('/pipeline/new', 'GET', server: [
        'HTTP_X_INERTIA' => 'true',
    ]))->getContent(), associative: true, flags: JSON_THROW_ON_ERROR)['props'];

    expect(collect($newProps['customTriggers'])->firstWhere('type', 'orderCompleted'))->toMatchArray([
        'type' => 'orderCompleted',
        'label' => 'Order completed',
        'icon' => 'cart',
        'defaultHandle' => 'order_completed',
        'outputs' => ['orderId', 'total', 'currency', 'summary'],
    ]);

    $invalidSettings = Request::create('/pipeline', 'POST', [
        'name' => 'Bad order flow',
        'enabled' => true,
        'triggers' => [['type' => 'orderCompleted', 'settings' => ['minTotal' => -5]]],
        'steps' => [],
    ]);

    expect(static fn() => app(SavePipelineController::class)($invalidSettings, app(Pipelines::class)))
        ->toThrow(ValidationException::class, 'Minimum total cannot be negative.');

    $unregistered = Request::create('/pipeline', 'POST', [
        'name' => 'Unknown flow',
        'enabled' => true,
        'triggers' => [['type' => 'notRegistered', 'settings' => []]],
        'steps' => [],
    ]);

    expect(static fn() => app(SavePipelineController::class)($unregistered, app(Pipelines::class)))
        ->toThrow(ValidationException::class);

    $valid = Request::create('/pipeline', 'POST', [
        'name' => 'VIP orders',
        'enabled' => true,
        'triggers' => [
            ['type' => 'orderCompleted', 'settings' => ['minTotal' => 100, 'currency' => 'USD']],
            ['type' => 'manual', 'settings' => []],
        ],
        'steps' => [
            [
                'handle' => 'format_order',
                'type' => 'transform',
                'settings' => ['value' => '{{ order_completed.data.summary }}'],
            ],
        ],
    ]);

    app(SavePipelineController::class)($valid, app(Pipelines::class));

    $pipeline = Pipeline::query()->with('triggers')->firstOrFail();

    expect($pipeline->triggers)
        ->toHaveCount(2)
        ->and($pipeline->triggers[0]->type)
        ->toBe('orderCompleted')
        ->and($pipeline->triggers[0]->typeValue())
        ->toBe('orderCompleted')
        ->and($pipeline->triggers[0]->handle)
        ->toBe('order_completed')
        ->and($pipeline->triggers[1]->type)
        ->toBe(TriggerType::Manual)
        ->and($pipeline->triggers[1]->typeValue())
        ->toBe('manual');

    $editExisting = app(EditController::class)($pipeline->id);

    $existingProps = json_decode(
        (string) $editExisting->toResponse(Request::create('/pipeline/' . $pipeline->id, 'GET', server: [
            'HTTP_X_INERTIA' => 'true',
        ]))->getContent(),
        associative: true,
        flags: JSON_THROW_ON_ERROR,
    )['props'];

    expect($existingProps['pipeline']['triggers'][0]['type'])->toBe('orderCompleted');
});

it('fires matching enabled pipelines, hydrates payloads, and enforces loop guards', function (): void {
    app(Triggers::class)->register(OrderCompletedTrigger::class);
    $pipelines = app(Pipelines::class);
    $dispatcher = app(TriggerDispatcher::class);

    expect(static fn() => $dispatcher->fire('missingType'))
        ->toThrow(UnknownTrigger::class, 'No trigger is registered for type "missingType".');

    $highValue = $pipelines->save(null, [
        'name' => 'High value USD',
        'enabled' => true,
        'triggers' => [['type' => 'orderCompleted', 'settings' => ['minTotal' => 100, 'currency' => 'USD']]],
        'steps' => [
            [
                'handle' => 'summary',
                'type' => 'transform',
                'settings' => ['value' => '{{ order_completed.type }}:{{ order_completed.data.summary }}'],
            ],
        ],
    ]);

    $euroOnly = $pipelines->save(null, [
        'name' => 'Euro orders',
        'enabled' => true,
        'triggers' => [['type' => 'orderCompleted', 'settings' => ['currency' => 'EUR']]],
        'steps' => [],
    ]);

    $disabled = $pipelines->save(null, [
        'name' => 'Disabled orders',
        'enabled' => false,
        'triggers' => [['type' => 'orderCompleted', 'settings' => []]],
        'steps' => [],
    ]);

    Queue::fake();

    $count = $dispatcher->fire('orderCompleted', ['orderId' => 501, 'total' => 250, 'currency' => 'USD']);

    expect($count)->toBe(1);
    Queue::assertPushed(RunPipeline::class, 1);
    Queue::assertPushed(
        RunPipeline::class,
        static fn(RunPipeline $job): bool => (
            $job->triggerId === $highValue->triggers->first()->id
            && $job->triggerData === ['orderId' => 501, 'total' => 250, 'currency' => 'USD']
        ),
    );

    expect($euroOnly->runs()->count())->toBe(0)->and($disabled->runs()->count())->toBe(0);

    $previous = Chain::fromContext();
    Chain::start()->writeToContext();

    try {
        $blockedByChain = $dispatcher->fire('orderCompleted', ['orderId' => 502, 'total' => 300, 'currency' => 'USD']);
    } finally {
        Chain::restoreContext($previous);
    }

    expect($blockedByChain)->toBe(0);

    Plugins::savePluginSettings(Plugin::getInstance(), ['runsPerHour' => 1, 'entryCooldownSeconds' => 0]);

    $blockedByCap = $dispatcher->fire('orderCompleted', ['orderId' => 503, 'total' => 300, 'currency' => 'USD']);

    expect($blockedByCap)->toBe(0);
    $highValue->refresh();
    expect($highValue->pausedAt)->not->toBeNull();
});

it('executes hydrated custom trigger payloads and loads optional entries', function (): void {
    app(Triggers::class)->register(OrderCompletedTrigger::class);

    $layout = new FieldLayout(['type' => Entry::class]);
    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Content',
            'elements' => [new EntryTitleField()],
        ]),
    ]);

    $entryType = new EntryType(['name' => 'Order Note Type', 'handle' => 'orderNoteType']);
    $entryType->setFieldLayout($layout);
    EntryTypes::saveEntryType($entryType);
    $site = Sites::getPrimarySite();

    $section = new Section([
        'name' => 'Order Notes',
        'handle' => 'orderNotes',
        'type' => SectionType::Channel,
        'propagationMethod' => PropagationMethod::All,
        'siteSettings' => [
            $site->id => new SectionSiteSettings([
                'siteId' => $site->id,
                'enabledByDefault' => true,
                'hasUrls' => false,
            ]),
        ],
    ]);

    $section->setEntryTypes([$entryType]);
    Sections::saveSection($section);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $entryType->id;
    $entry->siteId = $site->id;
    $entry->title = 'Customer Record';
    Elements::saveElement($entry);

    $pipeline = app(Pipelines::class)->save(null, [
        'name' => 'Fulfill order',
        'enabled' => true,
        'triggers' => [['type' => 'orderCompleted', 'settings' => ['currency' => 'USD']]],
        'steps' => [
            [
                'handle' => 'receipt',
                'type' => 'transform',
                'settings' => [
                    'value' => '{{ order_completed.data.summary }} - {{ order_completed.data.entry.title }}',
                ],
            ],
        ],
    ]);

    $fired = app(TriggerDispatcher::class)->fire(
        'orderCompleted',
        ['orderId' => 88, 'total' => 42, 'currency' => 'USD'],
        entryId: $entry->id,
        siteId: $site->id,
    );

    expect($fired)->toBe(1);

    $run = $pipeline->runs()->with('steps')->firstOrFail();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($run->steps[0]->output)
        ->toBe(['data' => 'Order #88 (USD 42) - Customer Record']);
});

it('uses samplePayload on dryRun when no payload is given and gracefully skips unregistered triggers', function (): void {
    app(Triggers::class)->register(OrderCompletedTrigger::class);

    $pipeline = app(Pipelines::class)->save(null, [
        'name' => 'Dry run custom',
        'enabled' => true,
        'triggers' => [['type' => 'orderCompleted', 'settings' => ['currency' => 'EUR']]],
        'steps' => [
            [
                'handle' => 'preview',
                'type' => 'transform',
                'settings' => ['value' => '{{ order_completed.data.summary }}'],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers->first();
    $trigger->setRelation('pipeline', $pipeline);

    $dryRun = app(Runner::class)->dryRun($trigger);
    $dryRun->load('steps');

    expect($dryRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($dryRun->steps[0]->output)
        ->toBe(['data' => 'Sample order #1001 (EUR 125)']);

    $customPayloadDryRun = app(Runner::class)->dryRun($trigger, triggerPayload: [
        'orderId' => 900,
        'total' => 75,
        'currency' => 'EUR',
    ]);

    $customPayloadDryRun->load('steps');

    expect($customPayloadDryRun->steps[0]->output)->toBe(['data' => 'Order #900 (EUR 75)']);

    $legacyPipeline = Pipeline::query()->create([
        'name' => 'Legacy custom',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'echo_type',
                'type' => 'transform',
                'settings' => ['value' => '{{ removed_hook.type }}'],
            ],
        ],
    ]);

    $legacyTrigger = $legacyPipeline->triggers()->create(['type' => 'removedHook']);
    $legacyTrigger->setRelation('pipeline', $legacyPipeline);

    $legacyRun = app(Runner::class)->dryRun($legacyTrigger);
    $legacyRun->load('steps');

    expect($legacyRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($legacyRun->steps[0]->output)
        ->toBe(['data' => 'removedHook']);
});

it('renders custom and unregistered trigger labels safely in CP screens and CLI', function (): void {
    app(Triggers::class)->register(OrderCompletedTrigger::class);

    $registered = app(Pipelines::class)->save(null, [
        'name' => 'Alpha Registered',
        'enabled' => true,
        'triggers' => [['type' => 'orderCompleted', 'settings' => []]],
        'steps' => [],
    ]);

    $unregistered = Pipeline::query()->create(['name' => 'Beta Unregistered', 'enabled' => true, 'steps' => []]);
    $unregisteredTrigger = $unregistered->triggers()->create(['type' => 'removedHook']);

    $regRun = $registered
        ->runs()
        ->create([
            'triggerId' => $registered->triggers->first()->id,
            'status' => RunStatus::Succeeded,
            'startedAt' => now()->subMinute(),
        ]);

    $unregRun = $unregistered
        ->runs()
        ->create([
            'triggerId' => $unregisteredTrigger->id,
            'status' => RunStatus::Succeeded,
            'startedAt' => now(),
        ]);

    $indexResponse = app(IndexController::class)(app(Pipelines::class));

    $indexTable = new ReflectionClass($indexResponse)
        ->getProperty('inertiaProps')
        ->getValue($indexResponse)['ui']->nodes[0]->props;

    expect($indexTable['rows'][0]['trigger'])
        ->toBe('Order completed')
        ->and($indexTable['rows'][1]['trigger'])
        ->toBe('removedHook');

    $runsResponse = app(RunsController::class)(
        Request::create('/admin/pipeline/runs', 'GET'),
        app(Runs::class),
        app(Pipelines::class),
    );

    $runsTable = new ReflectionClass($runsResponse)
        ->getProperty('inertiaProps')
        ->getValue($runsResponse)['ui']->nodes[1]->props;

    expect($runsTable['rows'][0]['trigger'])
        ->toBe('removedHook')
        ->and($runsTable['rows'][1]['trigger'])
        ->toBe('Order completed');

    $regDetail = app(RunController::class)(app(Runs::class), app(RunRetrier::class), $regRun->id);
    $unregDetail = app(RunController::class)(app(Runs::class), app(RunRetrier::class), $unregRun->id);

    $regHtml = is_callable($regDetail->contentHtml)
        ? (string) ($regDetail->contentHtml)()
        : (string) $regDetail->contentHtml;

    $unregHtml = is_callable($unregDetail->contentHtml)
        ? (string) ($unregDetail->contentHtml)()
        : (string) $unregDetail->contentHtml;

    expect($regHtml)->toContain('Order completed')->and($unregHtml)->toContain('removedHook');

    $statusResp = app(RunStatusController::class)(
        Request::create('/admin/pipeline/runs/' . $unregRun->id . '/status', 'GET'),
        app(Runs::class),
        app(RunRetrier::class),
        $unregRun->id,
    );

    expect(json_decode((string) $statusResp->getContent(), associative: true, flags: JSON_THROW_ON_ERROR)['html'])
        ->toContain('removedHook');

    Artisan::call(ListPipelinesCommand::class);
    $tableOutput = Artisan::output();

    expect($tableOutput)->toContain('orderCompleted')->toContain('removedHook');

    Artisan::call(ListPipelinesCommand::class, ['--json' => true]);
    $jsonOutput = json_decode(Artisan::output(), associative: true, flags: JSON_THROW_ON_ERROR);

    expect($jsonOutput[0]['triggers'][0]['type'])
        ->toBe('orderCompleted')
        ->and($jsonOutput[1]['triggers'][0]['type'])
        ->toBe('removedHook');
});

it('exports, duplicates, and imports custom triggers without rewriting custom settings as Craft refs', function (): void {
    app(Triggers::class)->register(OrderCompletedTrigger::class);
    $portability = app(PipelinePortability::class);

    $pipeline = app(Pipelines::class)->save(null, [
        'name' => 'Order export',
        'enabled' => true,
        'triggers' => [[
            'handle' => 'order_done',
            'type' => 'orderCompleted',
            'settings' => [
                'minTotal' => 50,
                'currency' => 'USD',
                'sections' => 'retail-us',
            ],
        ]],
        'steps' => [],
    ]);

    $copy = $portability->duplicate($pipeline);

    expect($copy->triggers[0]->type)
        ->toBe('orderCompleted')
        ->and($copy->triggers[0]->settings)
        ->toBe(['minTotal' => 50, 'currency' => 'USD', 'sections' => 'retail-us']);

    $exported = $portability->export($pipeline);

    expect($exported['pipeline']['triggers'][0])->toBe([
        'handle' => 'order_done',
        'type' => 'orderCompleted',
        'settings' => ['minTotal' => 50, 'currency' => 'USD', 'sections' => 'retail-us'],
    ]);

    $imported = $portability->fromJson(json_encode($exported, JSON_THROW_ON_ERROR));

    expect($imported->triggers[0]->type)
        ->toBe('orderCompleted')
        ->and($imported->triggers[0]->settings)
        ->toBe(['minTotal' => 50, 'currency' => 'USD', 'sections' => 'retail-us']);

    $unknownExport = $exported;
    $unknownExport['pipeline']['triggers'][0]['type'] = 'unregisteredTrigger';

    expect(static fn() => $portability->fromJson(json_encode($unknownExport, JSON_THROW_ON_ERROR)))
        ->toThrow(InvalidArgumentException::class, 'Unknown trigger type: unregisteredTrigger.');
});

it('exposes custom triggers in MCP schema and supports create, update, and dry-run', function (): void {
    app(Triggers::class)->register(OrderCompletedTrigger::class);

    $capabilities = app(PipelineCapabilities::class);
    $schema = $capabilities->schema();
    $triggersByType = array_column($schema['triggers'], column_key: null, index_key: 'type');

    expect($schema['customTriggers'])
        ->toHaveCount(1)
        ->and($triggersByType['orderCompleted'])
        ->toMatchArray([
            'type' => 'orderCompleted',
            'label' => 'Order completed',
            'defaultHandle' => 'order_completed',
            'outputs' => ['orderId', 'total', 'currency', 'summary'],
        ])
        ->and($triggersByType['orderCompleted']['settings']['minTotal'])
        ->toMatchArray([
            'type' => 'number',
            'required' => false,
        ])
        ->and($triggersByType['orderCompleted']['settings']['currency'])
        ->toMatchArray([
            'type' => 'string',
            'required' => false,
            'enum' => ['USD', 'EUR'],
        ])
        ->and($triggersByType['orderCompleted']['settings']['sections']['description'])
        ->not->toContain('Twig supported')->and($triggersByType['orderCompleted']['settings'])
        ->not->toHaveKey('runIf');

    $emptyCustomSchema = NodeSchemas::trigger('noFields', ['fields' => [], 'outputs' => []]);
    expect((array) $emptyCustomSchema['settings'])->toBe([]);

    expect(static fn() => $capabilities->create(name: 'Invalid trigger', triggers: [['type' => 'doesNotExist']]))
        ->toThrow(ToolCallException::class, 'Unknown trigger type: doesNotExist.');

    expect(static fn() => $capabilities->create(name: 'Invalid settings', triggers: [[
        'type' => 'orderCompleted',
        'settings' => ['currency' => 'GBP'],
    ]]))
        ->toThrow(ToolCallException::class, 'Currency must be USD or EUR.');

    $created = $capabilities->create(
        name: 'MCP Order Flow',
        triggers: [['type' => 'orderCompleted', 'settings' => ['currency' => 'EUR']]],
        steps: [[
            'handle' => 'format',
            'type' => 'transform',
            'settings' => ['value' => '{{ order_completed.data.summary }}'],
        ]],
    );

    expect($created['pipeline']['triggers'][0]['type'])->toBe('orderCompleted');

    $updated = $capabilities->update(id: $created['pipeline']['id'], name: 'MCP Order Flow Renamed');

    expect($updated['pipeline']['triggers'][0]['type'])->toBe('orderCompleted');

    $dryRun = $capabilities->dryRun(id: $created['pipeline']['id']);

    expect($dryRun['run']['triggerType'])
        ->toBe('orderCompleted')
        ->and($dryRun['run']['steps'][0]['output'])
        ->toBe(['data' => 'Sample order #1001 (EUR 125)']);
});

it('marks runs failed and restores chain context when custom trigger hydration throws', function (): void {
    $failingTrigger = new class extends CustomTrigger {
        public static function type(): string
        {
            return 'failingHydration';
        }

        public static function label(): string
        {
            return 'Failing hydration';
        }

        public function samplePayload(array $settings): array
        {
            throw new RuntimeException('Sample lookup failed.');
        }

        public function hydratePayload(array $payload, array $settings): array
        {
            throw new RuntimeException('Live hydration failed.');
        }
    };

    app(Triggers::class)->register($failingTrigger::class);

    $pipeline = app(Pipelines::class)->save(null, [
        'name' => 'Failing hydration flow',
        'enabled' => true,
        'triggers' => [['type' => 'failingHydration', 'settings' => []]],
        'steps' => [],
    ]);

    $trigger = $pipeline->triggers->first();
    $trigger->setRelation('pipeline', $pipeline);

    $dryRun = app(Runner::class)->dryRun($trigger);

    expect($dryRun->status)
        ->toBe(RunStatus::Failed)
        ->and($dryRun->error)
        ->toBe('Sample lookup failed.')
        ->and($dryRun->finishedAt)
        ->not
        ->toBeNull()
        ->and(Chain::fromContext())
        ->toBeNull();

    $liveRun = app(Runner::class)->run($trigger);

    expect($liveRun->status)
        ->toBe(RunStatus::Failed)
        ->and($liveRun->error)
        ->toBe('Live hydration failed.')
        ->and($liveRun->finishedAt)
        ->not
        ->toBeNull()
        ->and(Chain::fromContext())
        ->toBeNull();
});
