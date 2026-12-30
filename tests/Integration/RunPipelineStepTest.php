<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\FieldLayoutTab;
use CraftCms\Cms\FieldLayout\LayoutElements\Entries\EntryTitleField;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Support\Facades\Queue;

it('dispatches a child pipeline asynchronously by ID, UID or Twig and preserves chain depth without double-incrementing', function (): void {
    Queue::fake();

    $child = Pipeline::query()->create([
        'name' => 'Child Worker',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'echo',
                'type' => 'transform',
                'settings' => ['value' => '{{ manual_two.data.greeting }}:{{ manual_two.data.from }}'],
            ],
        ],
    ]);

    $child->triggers()->create(['handle' => 'manual_one', 'type' => TriggerType::Manual]);
    $secondTrigger = $child->triggers()->create(['handle' => 'manual_two', 'type' => TriggerType::Manual]);

    $parent = Pipeline::query()->create([
        'name' => 'Parent Caller',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'call_child',
                'type' => 'runPipeline',
                'settings' => [
                    'pipeline' => '{{ manual.data.targetUid }}',
                    'triggerHandle' => 'manual_two',
                    'siteId' => '{{ manual.data.siteId }}',
                    'input' => '{"greeting": "hello", "from": "{{ manual.data.sender }}"}',
                ],
            ],
        ],
    ]);

    $parentTrigger = $parent->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);
    $siteId = Sites::getPrimarySite()->id;

    $parentRun = $parent
        ->runs()
        ->create([
            'triggerId' => $parentTrigger->id,
            'status' => RunStatus::Queued,
            'chainId' => 'sub-chain-1',
            'depth' => 1,
        ])
        ->withTriggerPayload([
            'targetUid' => $child->uid,
            'siteId' => (string) $siteId,
            'sender' => 'parent',
        ]);

    $completedParent = app(Runner::class)->run($parentTrigger, run: $parentRun);
    $parentStep = $completedParent->steps()->firstOrFail();
    $childRunId = $parentStep->output['runId'];
    $childRun = Run::query()->findOrFail($childRunId);

    expect($completedParent->status)
        ->toBe(RunStatus::Succeeded)
        ->and($parentStep->output)
        ->toBe([
            'pipelineId' => $child->id,
            'pipelineName' => 'Child Worker',
            'triggerHandle' => 'manual_two',
            'runId' => $childRun->id,
            'status' => 'queued',
            'dispatched' => true,
        ])
        ->and($childRun->status)
        ->toBe(RunStatus::Queued)
        ->and($childRun->chainId)
        ->toBe('sub-chain-1')
        ->and($childRun->depth)
        ->toBe(2)
        ->and($childRun->siteId)
        ->toBe($siteId);

    $pushedJob = null;

    Queue::assertPushed(RunPipeline::class, static function (RunPipeline $job) use (
        $secondTrigger,
        $childRun,
        $parent,
        &$pushedJob,
    ): bool {
        $pushedJob = $job;

        return (
            $job->triggerId === $secondTrigger->id
            && $job->runId === $childRun->id
            && $job->triggerData === ['greeting' => 'hello', 'from' => 'parent']
            && $job->pipelineChain?->id === 'sub-chain-1'
            && $job->pipelineChain?->depth === 2
            && $job->pipelineChain?->visited === [$parent->id]
        );
    });

    expect($pushedJob)->toBeInstanceOf(RunPipeline::class);
    $pushedJob->handle(app(Runner::class));

    $childRun->refresh();
    $childStep = $childRun->steps()->firstOrFail();

    expect($childRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($childRun->depth)
        ->toBe(2)
        ->and($childStep->output)
        ->toBe(['data' => 'hello:parent']);
});

it('keeps implicit element triggers blocked when a child pipeline writes an entry', function (): void {
    $layout = new FieldLayout(['type' => Entry::class]);
    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Content',
            'elements' => [new EntryTitleField()],
        ]),
    ]);

    $entryType = new EntryType(['name' => 'Sub Article', 'handle' => 'subArticle']);
    $entryType->setFieldLayout($layout);
    EntryTypes::saveEntryType($entryType);

    $siteId = Sites::getPrimarySite()->id;

    $section = new Section([
        'name' => 'Sub News',
        'handle' => 'subNews',
        'type' => SectionType::Channel,
        'siteSettings' => [
            $siteId => new SectionSiteSettings(['siteId' => $siteId, 'enabledByDefault' => true]),
        ],
    ]);

    $section->setEntryTypes([$entryType]);
    Sections::saveSection($section);

    $watcher = Pipeline::query()->create([
        'name' => 'Entry Watcher',
        'enabled' => true,
        'steps' => [],
    ]);

    $watcher
        ->triggers()
        ->create([
            'handle' => 'news_saved',
            'type' => TriggerType::EntrySaved,
            'settings' => ['sections' => [$section->id]],
        ]);

    $child = Pipeline::query()->create([
        'name' => 'Child Publisher',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'make_entry',
                'type' => 'createEntry',
                'settings' => [
                    'section' => $section->id,
                    'entryType' => $entryType->id,
                    'title' => 'From child',
                    'publish' => true,
                ],
            ],
        ],
    ]);

    $child->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $parent = Pipeline::query()->create([
        'name' => 'Parent Dispatcher',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'invoke_child',
                'type' => 'runPipeline',
                'settings' => ['pipeline' => $child->id],
            ],
        ],
    ]);

    $parentTrigger = $parent->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $run = app(Runner::class)->run($parentTrigger);

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($child->runs()->count())
        ->toBe(1)
        ->and($child->runs()->firstOrFail()->status)
        ->toBe(RunStatus::Succeeded)
        ->and($watcher->runs()->count())
        ->toBe(0);
});

it('blocks runtime A -> B -> A cycles and chains exceeding Chain::MAX_DEPTH', function (): void {
    $pipelineA = Pipeline::query()->create(['name' => 'Cycle A', 'enabled' => true, 'steps' => []]);
    $triggerA = $pipelineA->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $pipelineB = Pipeline::query()->create([
        'name' => 'Cycle B',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'back_to_a',
                'type' => 'runPipeline',
                'settings' => ['pipeline' => '{{ manual.data.nextId }}'],
            ],
        ],
    ]);

    $pipelineB->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $pipelineA->update([
        'steps' => [
            [
                'handle' => 'go_b',
                'type' => 'runPipeline',
                'settings' => [
                    'pipeline' => (string) $pipelineB->id,
                    'input' => ['nextId' => (string) $pipelineA->id],
                ],
            ],
        ],
    ]);

    $runA = app(Runner::class)->run($triggerA);
    $runB = $pipelineB->runs()->latest('id')->firstOrFail();

    expect($runA->status)
        ->toBe(RunStatus::Succeeded)
        ->and($runB->status)
        ->toBe(RunStatus::Failed)
        ->and($runB->error)
        ->toContain('already in the current execution chain')
        ->and($pipelineA->runs()->count())
        ->toBe(1);

    $leaf = Pipeline::query()->create(['name' => 'Depth Leaf', 'enabled' => true, 'steps' => []]);
    $leaf->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $caller = Pipeline::query()->create([
        'name' => 'Depth Caller',
        'enabled' => true,
        'steps' => [
            ['handle' => 'call_leaf', 'type' => 'runPipeline', 'settings' => ['pipeline' => $leaf->id]],
        ],
    ]);

    $callerTrigger = $caller->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);
    $deepChain = Chain::start(id: 'deep-chain', depth: Chain::MAX_DEPTH);
    $deepChain->writeToContext();

    try {
        $deepRun = $caller
            ->runs()
            ->create([
                'triggerId' => $callerTrigger->id,
                'status' => RunStatus::Queued,
                'chainId' => $deepChain->id,
                'depth' => Chain::MAX_DEPTH,
            ]);

        $failed = app(Runner::class)->run($callerTrigger, run: $deepRun);

        expect($failed->status)
            ->toBe(RunStatus::Failed)
            ->and($failed->error)
            ->toContain('Maximum pipeline call depth (' . Chain::MAX_DEPTH . ') exceeded')
            ->and($leaf->runs()->count())
            ->toBe(0);
    } finally {
        Chain::restoreContext(null);
    }
});

it('validates target pipeline, guards and rendered inputs on dry run without creating runs or jobs', function (): void {
    Queue::fake();

    $target = Pipeline::query()->create(['name' => 'Target Pipeline', 'enabled' => true, 'steps' => []]);
    $target->triggers()->create(['handle' => 'manual_entry', 'type' => TriggerType::Manual]);

    $caller = Pipeline::query()->create([
        'name' => 'Dry Caller',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'call_target',
                'type' => 'runPipeline',
                'settings' => [
                    'pipeline' => $target->id,
                    'entryId' => '{{ manual.data.eid }}',
                    'input' => [
                        ['key' => 'note', 'value' => 'Hi {{ manual.data.who }}'],
                        ['key' => 'tags', 'value' => ['from-{{ manual.data.who }}']],
                    ],
                ],
            ],
        ],
    ]);

    $trigger = $caller->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $dryRun = app(Runner::class)->dryRun($trigger, triggerPayload: ['eid' => '77', 'who' => 'Ada']);
    $step = $dryRun->steps()->firstOrFail();

    expect($dryRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($step->output)
        ->toBe([
            'dryRun' => true,
            'pipelineId' => $target->id,
            'pipelineName' => 'Target Pipeline',
            'triggerHandle' => 'manual_entry',
            'runId' => null,
            'status' => 'dryRun',
            'dispatched' => false,
            'entryId' => 77,
            'input' => ['note' => 'Hi Ada', 'tags' => ['from-Ada']],
        ])
        ->and($target->runs()->count())
        ->toBe(0);

    Queue::assertNothingPushed();
});

it('rejects missing, disabled, paused, non-manual and cap-exceeded target pipelines cleanly', function (): void {
    $disabled = Pipeline::query()->create(['name' => 'Disabled Target', 'enabled' => false, 'steps' => []]);
    $disabled->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $paused = Pipeline::query()->create([
        'name' => 'Paused Target',
        'enabled' => true,
        'pausedAt' => now(),
        'pausedReason' => 'Paused for maintenance.',
        'steps' => [],
    ]);

    $paused->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $noManual = Pipeline::query()->create(['name' => 'Entry Only', 'enabled' => true, 'steps' => []]);
    $noManual->triggers()->create(['handle' => 'entry_saved', 'type' => TriggerType::EntrySaved]);

    $capped = Pipeline::query()->create(['name' => 'Capped Target', 'enabled' => true, 'steps' => []]);
    $cappedTrigger = $capped->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $capped
        ->runs()
        ->create([
            'triggerId' => $cappedTrigger->id,
            'status' => RunStatus::Succeeded,
            'startedAt' => now(),
        ]);

    $cases = [
        [['pipeline' => 999_999], 'Target pipeline not found'],
        [['pipeline' => $disabled->id], 'Target pipeline "Disabled Target" is disabled'],
        [['pipeline' => $paused->id], 'Paused for maintenance'],
        [['pipeline' => $noManual->id], 'has no manual trigger'],
        [
            ['pipeline' => $capped->id, 'triggerHandle' => 'missing_manual'],
            'Manual trigger "missing_manual" was not found',
        ],
        [['pipeline' => $capped->id, 'entryId' => 'not-an-int'], 'Entry ID must be a positive integer'],
        [['pipeline' => $capped->id, 'input' => '[1, 2, 3]'], 'Pipeline input must be a JSON object'],
    ];

    foreach ($cases as [$settings, $expectedError]) {
        $caller = Pipeline::query()->create([
            'name' => 'Caller ' . $expectedError,
            'enabled' => true,
            'steps' => [['handle' => 'call', 'type' => 'runPipeline', 'settings' => $settings]],
        ]);

        $trigger = $caller->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);
        $run = app(Runner::class)->dryRun($trigger);

        expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toContain($expectedError);
    }

    $settings = Settings::current();
    $originalRunsPerHour = $settings->runsPerHour;
    $settings->runsPerHour = 1;

    try {
        $capCaller = Pipeline::query()->create([
            'name' => 'Cap Caller',
            'enabled' => true,
            'steps' => [['handle' => 'call', 'type' => 'runPipeline', 'settings' => ['pipeline' => $capped->id]]],
        ]);

        $capTrigger = $capCaller->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);
        $liveRun = app(Runner::class)->run($capTrigger);

        expect($liveRun->status)->toBe(RunStatus::Failed)->and($liveRun->error)->toContain('Run cap reached');
    } finally {
        $settings->runsPerHour = $originalRunsPerHour;
    }
});
