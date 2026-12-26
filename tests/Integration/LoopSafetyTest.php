<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Services\TriggerDispatcher;
use aodihis\craftpipeline\Tests\Support\FailingStep;
use aodihis\craftpipeline\Tests\Support\RecordingStep;
use aodihis\craftpipeline\Tests\Support\SaveEntryStep;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;

beforeEach(function (): void {
    $steps = app(Steps::class);
    $steps->register(RecordingStep::class);
    $steps->register(FailingStep::class);
    $steps->register(SaveEntryStep::class);

    Settings::current()->entryCooldownSeconds = 0;
});

afterEach(function (): void {
    $defaults = new Settings();
    $settings = Settings::current();
    $settings->entryCooldownSeconds = $defaults->entryCooldownSeconds;
    $settings->runsPerHour = $defaults->runsPerHour;
    $settings->tokensPerDay = $defaults->tokensPerDay;
    $settings->maxFailures = $defaults->maxFailures;
});

/**
 * Creates a section and entry type for loop-safety tests.
 *
 * @return array{section: Section, type: EntryType}
 */
function loop_section(string $handle = 'loop'): array
{
    $type = new EntryType(['name' => ucfirst($handle), 'handle' => $handle]);
    EntryTypes::saveEntryType($type);

    $siteId = Sites::getPrimarySite()->id;

    $section = new Section([
        'name' => ucfirst($handle),
        'handle' => $handle,
        'type' => SectionType::Channel,
        'siteSettings' => [
            $siteId => new SectionSiteSettings([
                'siteId' => $siteId,
                'enabledByDefault' => true,
                'hasUrls' => false,
            ]),
        ],
    ]);

    $section->setEntryTypes([$type]);
    Sections::saveSection($section);

    return ['section' => $section, 'type' => $type];
}

it('runs once when a pipeline updates its own trigger entry', function (): void {
    ['section' => $section, 'type' => $type] = loop_section('self');

    $pipeline = Pipeline::query()->create([
        'name' => 'Self updater',
        'enabled' => true,
        'steps' => [['handle' => 'update', 'type' => 'saveEntry', 'settings' => ['title' => 'Updated by self']]],
    ]);

    $pipeline->triggers()->create(['type' => TriggerType::EntrySaved]);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'Initial';
    Elements::saveElement($entry);

    expect($pipeline->runs()->count())->toBe(1)->and(Chain::fromContext())->toBeNull();
});

it('prevents a pipeline from triggering another pipeline at runtime', function (): void {
    ['section' => $sectionA, 'type' => $typeA] = loop_section('ping');
    ['section' => $sectionB, 'type' => $typeB] = loop_section('pong');

    $ping = Pipeline::query()->create([
        'name' => 'Ping',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'makePong',
                'type' => 'saveEntry',
                'settings' => ['mode' => 'create', 'sectionId' => $sectionB->id, 'typeId' => $typeB->id],
            ],
        ],
    ]);

    $ping->triggers()->create(['type' => TriggerType::EntryCreated, 'settings' => ['sections' => [$sectionA->id]]]);

    $pong = Pipeline::query()->create([
        'name' => 'Pong',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'makePing',
                'type' => 'saveEntry',
                'settings' => ['mode' => 'create', 'sectionId' => $sectionA->id, 'typeId' => $typeA->id],
            ],
        ],
    ]);

    $pong->triggers()->create(['type' => TriggerType::EntryCreated, 'settings' => ['sections' => [$sectionB->id]]]);

    $entry = new Entry();
    $entry->sectionId = $sectionA->id;
    $entry->typeId = $typeA->id;
    $entry->title = 'Start';
    Elements::saveElement($entry);

    $runs = Run::query()->orderBy('id')->get();

    expect($runs->pluck('pipelineId')->all())
        ->toBe([$ping->id])
        ->and($runs->pluck('depth')->all())
        ->toBe([1])
        ->and($pong->runs()->count())
        ->toBe(0)
        ->and(Chain::fromContext())
        ->toBeNull();
});

it('clears chain context after a run fails so later saves run normally', function (): void {
    ['section' => $section, 'type' => $type] = loop_section('failctx');

    $pipeline = Pipeline::query()->create([
        'name' => 'Fails',
        'enabled' => true,
        'steps' => [['handle' => 'bad', 'type' => 'failing', 'settings' => []]],
    ]);

    $pipeline->triggers()->create(['type' => TriggerType::EntrySaved]);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'One';
    Elements::saveElement($entry);

    expect(Chain::fromContext())->toBeNull();

    $entry->title = 'Two';
    Elements::saveElement($entry);

    expect($pipeline->runs()->count())->toBe(2);
});

it('blocks concurrent active runs for the same pipeline and entry, and skips overlapping schedules', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Locked',
        'enabled' => true,
        'steps' => [],
    ]);

    $saved = $pipeline->triggers()->create(['type' => TriggerType::EntrySaved]);
    $schedule = $pipeline->triggers()->create(['type' => TriggerType::Schedule]);

    $pipeline
        ->runs()
        ->create([
            'triggerId' => $saved->id,
            'status' => RunStatus::Running,
            'entryId' => 10,
        ]);

    $dispatcher = app(TriggerDispatcher::class);

    expect($dispatcher->dispatch($saved, 10))
        ->toBeNull()
        ->and($dispatcher->dispatch($schedule))
        ->toBeNull()
        ->and($dispatcher->dispatch($saved, 11))
        ->not->toBeNull();
});

it('debounces repeated saves within the window and runs again after it expires', function (): void {
    Settings::current()->entryCooldownSeconds = 5;

    ['section' => $section, 'type' => $type] = loop_section('debounce');

    $pipeline = Pipeline::query()->create([
        'name' => 'Debounced',
        'enabled' => true,
        'steps' => [['handle' => 'rec', 'type' => 'recording', 'settings' => []]],
    ]);

    $pipeline->triggers()->create(['type' => TriggerType::EntrySaved]);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'First';
    Elements::saveElement($entry);

    $entry->title = 'Second immediately';
    Elements::saveElement($entry);

    expect($pipeline->runs()->count())->toBe(1);

    $this->travel(6)->seconds();

    $entry->title = 'Third later';
    Elements::saveElement($entry);

    expect($pipeline->runs()->count())->toBe(2);
});

it('pauses the pipeline when the hourly run cap is reached', function (): void {
    Settings::current()->runsPerHour = 2;

    $pipeline = Pipeline::query()->create([
        'name' => 'Capped',
        'enabled' => true,
        'steps' => [],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::EntrySaved]);
    $dispatcher = app(TriggerDispatcher::class);

    expect($dispatcher->dispatch($trigger, 1))->not->toBeNull();
    expect($dispatcher->dispatch($trigger, 2))->not->toBeNull();
    expect($dispatcher->dispatch($trigger, 3))->toBeNull();

    $pipeline->refresh();

    expect($pipeline->pausedAt)
        ->not
        ->toBeNull()
        ->and($pipeline->pausedReason)
        ->toBe('Run cap reached (2/hour).')
        ->and(app(Pipelines::class)->enabledFor(TriggerType::EntrySaved))
        ->toHaveCount(0);
});

it('pauses the pipeline when the daily token cap is reached', function (): void {
    Settings::current()->tokensPerDay = 500;

    $pipeline = Pipeline::query()->create([
        'name' => 'Token capped',
        'enabled' => true,
        'steps' => [],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::EntrySaved]);

    $prior = $pipeline->runs()->create(['triggerId' => $trigger->id, 'status' => RunStatus::Succeeded]);
    $prior->steps()->create(['handle' => 'agent', 'tokens' => 500]);

    expect(app(TriggerDispatcher::class)->dispatch($trigger, 1))->toBeNull();

    $pipeline->refresh();

    expect($pipeline->pausedAt)->not->toBeNull()->and($pipeline->pausedReason)->toBe('Token cap reached (500/day).');
});

it('pauses the pipeline after consecutive failures and resets the streak on success', function (): void {
    Settings::current()->maxFailures = 3;

    $pipeline = Pipeline::query()->create([
        'name' => 'Flaky',
        'enabled' => true,
        'steps' => [['handle' => 'bad', 'type' => 'failing', 'settings' => []]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $runner = app(Runner::class);

    $runner->run($trigger);
    $runner->run($trigger);
    expect($pipeline->fresh()->pausedAt)->toBeNull();

    $pipeline->update(['steps' => [['handle' => 'ok', 'type' => 'recording', 'settings' => []]]]);
    $runner->run($trigger->fresh());

    $pipeline->update(['steps' => [['handle' => 'bad', 'type' => 'failing', 'settings' => []]]]);
    $runner->run($trigger->fresh());
    $runner->run($trigger->fresh());
    expect($pipeline->fresh()->pausedAt)->toBeNull();

    $runner->run($trigger->fresh());

    $pipeline->refresh();

    expect($pipeline->pausedAt)
        ->not
        ->toBeNull()
        ->and($pipeline->pausedReason)
        ->toBe('Paused after 3 consecutive failures.');
});

it('skips queued jobs that already ran or belong to a paused pipeline', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Queued guard',
        'enabled' => true,
        'steps' => [['handle' => 'rec', 'type' => 'recording', 'settings' => ['ok' => true]]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $done = $pipeline->runs()->create(['triggerId' => $trigger->id, 'status' => RunStatus::Succeeded]);

    new RunPipeline($trigger->id, null, $done->id)->handle(app(Runner::class));

    expect($done->steps()->count())->toBe(0);

    $queued = $pipeline->runs()->create(['triggerId' => $trigger->id, 'status' => RunStatus::Queued]);
    $pipeline->update(['pausedAt' => now(), 'pausedReason' => 'Manual pause']);

    new RunPipeline($trigger->id, null, $queued->id)->handle(app(Runner::class));

    $queued->refresh();

    expect($queued->status)
        ->toBe(RunStatus::Failed)
        ->and($queued->error)
        ->toBe('Manual pause')
        ->and($queued->steps()->count())
        ->toBe(0);
});
