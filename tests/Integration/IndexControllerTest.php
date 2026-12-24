<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\EditController;
use aodihis\craftpipeline\Http\Controllers\IndexController;
use aodihis\craftpipeline\Http\Controllers\RunsController;
use aodihis\craftpipeline\Http\Controllers\SettingsController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Config\GeneralConfig;
use CraftCms\Cms\Element\Enums\PropagationMethod;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Plugin\PluginSettingsUi;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('renders the index screen as a Craft UI table with pipelines, statuses and last run', function (): void {
    $paused = Pipeline::query()->create([
        'name' => 'Alpha',
        'enabled' => true,
        'steps' => [],
        'pausedAt' => now(),
        'pausedReason' => 'Cap reached',
    ]);

    $trigger = $paused->triggers()->create(['type' => TriggerType::EntrySaved]);
    $paused->triggers()->create(['type' => TriggerType::Manual]);
    $paused
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Succeeded,
            'startedAt' => now(),
        ]);

    $enabled = Pipeline::query()->create([
        'name' => 'Beta',
        'enabled' => true,
        'steps' => [],
    ]);

    $enabled->triggers()->create(['type' => TriggerType::Manual]);

    $disabled = Pipeline::query()->create([
        'name' => 'Gamma',
        'enabled' => false,
        'steps' => [],
    ]);

    $disabled->triggers()->create(['type' => TriggerType::Manual]);

    $response = app(IndexController::class)(app(Pipelines::class));

    $reflection = new ReflectionClass($response);
    $inertiaPage = $reflection->getProperty('inertiaPage')->getValue($response);
    $props = $reflection->getProperty('inertiaProps')->getValue($response);
    $table = $props['ui']->nodes[0]->props;

    expect($response->title)
        ->toBe('Pipelines')
        ->and($response->selectedSubnavItem)
        ->toBe('pipelines')
        ->and($inertiaPage)
        ->toBe('Ui')
        ->and($table['createUrl'])
        ->toBe(Url::cpUrl('pipeline/new'))
        ->and($table['rows'])
        ->toHaveCount(3)
        ->and($table['rows'][0])
        ->toMatchArray([
            'id' => $paused->id,
            'name' => [
                'label' => 'Alpha',
                'url' => Url::cpUrl('pipeline/' . $paused->id),
            ],
            'trigger' => 'Entry saved, Manual',
            '_deleteUrl' => Url::cpUrl('pipeline/' . $paused->id),
        ])
        ->and($table['rows'][0]['_status']['value'])
        ->toBe('warning')
        ->and($table['rows'][0]['status']['html'])
        ->toContain('Paused')
        ->toContain('Cap reached')
        ->and($table['rows'][0]['lastRun']['html'])
        ->toContain('succeeded')
        ->and($table['rows'][1]['_status']['value'])
        ->toBe('enabled')
        ->and($table['rows'][1]['status']['html'])
        ->toContain('Enabled')
        ->and($table['rows'][1]['lastRun'])
        ->toBeNull()
        ->and($table['rows'][2]['_status']['value'])
        ->toBe('disabled')
        ->and($table['rows'][2]['status']['html'])
        ->toContain('Disabled');
});

it('shows a play button on the index only for pipelines with a manual trigger', function (): void {
    $enabled = Pipeline::query()->create(['name' => 'Alpha', 'enabled' => true, 'steps' => []]);
    $enabled->triggers()->create(['type' => TriggerType::Manual]);

    $nonManual = Pipeline::query()->create(['name' => 'Beta', 'enabled' => true, 'steps' => []]);
    $nonManual->triggers()->create(['type' => TriggerType::EntrySaved]);

    $disabled = Pipeline::query()->create(['name' => 'Delta', 'enabled' => false, 'steps' => []]);
    $disabled->triggers()->create(['type' => TriggerType::Manual]);

    $paused = Pipeline::query()->create([
        'name' => 'Gamma',
        'enabled' => true,
        'steps' => [],
        'pausedAt' => now(),
        'pausedReason' => 'Cap reached',
    ]);

    $paused->triggers()->create(['type' => TriggerType::Manual]);

    $response = app(IndexController::class)(app(Pipelines::class));

    $props = new ReflectionClass($response)
        ->getProperty('inertiaProps')
        ->getValue($response);

    $rows = $props['ui']->nodes[0]->props['rows'];

    expect($rows[0]['run']['html'])
        ->toContain(Url::cpUrl('pipeline/' . $enabled->id . '/run'))
        ->toContain('name="play"')
        ->not
        ->toContain('disabled')
        ->and($rows[0]['pause']['html'])
        ->toContain(Url::cpUrl('pipeline/' . $enabled->id . '/pause'))
        ->toContain('Pause')
        ->and($rows[1]['run'])
        ->toBeNull()
        ->and($rows[1]['pause']['html'])
        ->toContain(Url::cpUrl('pipeline/' . $nonManual->id . '/pause'))
        ->and($rows[2]['run']['html'])
        ->toContain('disabled')
        ->toContain('Enable pipeline to run')
        ->and($rows[2]['pause'])
        ->toBeNull()
        ->and($rows[3]['run']['html'])
        ->toContain('disabled')
        ->toContain('Cap reached')
        ->and($rows[3]['pause']['html'])
        ->toContain(Url::cpUrl('pipeline/' . $paused->id . '/resume'))
        ->toContain('Resume')
        ->toContain('Cap reached');
});

it('registers the control panel routes', function (): void {
    foreach ([
        'index',
        'store',
        'new',
        'edit',
        'update',
        'delete',
        'pause',
        'resume',
        'run',
        'dryRun',
        'testHttp',
        'runs',
        'settings',
    ] as $name) {
        expect(Route::has("pipeline.{$name}"))->toBeTrue();
    }
});

it('renders the editor for a new and an existing pipeline, and 404s when missing', function (): void {
    $entryType = new EntryType(['name' => 'Article', 'handle' => 'article']);
    EntryTypes::saveEntryType($entryType);

    $siteSettings = [];

    foreach (Sites::getAllSites() as $site) {
        $siteSettings[$site->id] = new SectionSiteSettings([
            'siteId' => $site->id,
            'enabledByDefault' => true,
            'hasUrls' => false,
        ]);
    }

    $section = new Section([
        'name' => 'Blog',
        'handle' => 'blog',
        'type' => SectionType::Channel,
        'propagationMethod' => PropagationMethod::All,
        'siteSettings' => $siteSettings,
    ]);

    $section->setEntryTypes([$entryType]);
    Sections::saveSection($section);

    $pipeline = Pipeline::query()->create([
        'name' => 'Existing',
        'enabled' => false,
        'steps' => [['handle' => 'check', 'type' => 'continueIf', 'settings' => ['expression' => 'true']]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual, 'settings' => []]);

    $props = static fn(?int $id): array => new ReflectionClass($response = app(EditController::class)($id))
        ->getProperty('props')
        ->getValue($response);

    $new = $props(null);
    $existing = $props($pipeline->id);

    expect($new['id'])
        ->toBeNull()
        ->and($new['title'])
        ->toBeNull()
        ->and($new['pipeline'])
        ->toBeNull()
        ->and($new['saveUrl'])
        ->toBe(Url::cpUrl('pipeline'))
        ->and($new['deleteUrl'])
        ->toBeNull()
        ->and($new['runUrl'])
        ->toBeNull()
        ->and($new['dryRunUrl'])
        ->toBeNull()
        ->and($new['testHttpUrl'])
        ->toBe(Url::cpUrl('pipeline/test-http'))
        ->and($new['envVars'])
        ->toBeArray()
        ->and($new['ai'])
        ->toHaveKeys(['defaultProvider', 'defaultModel', 'providers'])
        ->and($existing['id'])
        ->toBe($pipeline->id)
        ->and($existing['title'])
        ->toBeNull()
        ->and($existing['pipeline']['name'])
        ->toBe('Existing')
        ->and($existing['saveUrl'])
        ->toBe(Url::cpUrl('pipeline/' . $pipeline->id))
        ->and($existing['deleteUrl'])
        ->toBe(Url::cpUrl('pipeline/' . $pipeline->id))
        ->and($existing['runUrl'])
        ->toBe(Url::cpUrl('pipeline/' . $pipeline->id . '/run'))
        ->and($existing['dryRunUrl'])
        ->toBe(Url::cpUrl('pipeline/' . $pipeline->id . '/dry-run'))
        ->and($existing['pipeline']['triggers'][0]['id'])
        ->toBe($trigger->id)
        ->and($existing['pipeline']['steps'][0]['handle'])
        ->toBe('check')
        ->and($new['sections'])
        ->toBeArray()
        ->not->toBeEmpty()->and($new['sections'][0]['entryTypeIds'])->toBe([$entryType->id])->and(
            $new['entryTypes'],
        )->toBeArray()
        ->not->toBeEmpty()->and($new['entryTypes'][0])->toHaveKeys([
            'id',
            'name',
            'handle',
            'hasTitleField',
            'fields',
        ])->and($new['authors'])->toBeArray()->and($new['sites'])->toBeArray()
        ->not->toBeEmpty()->and(array_keys($new['sites'][0]))->toBe(['id', 'name', 'handle']);

    expect(static fn() => app(EditController::class)(999_999))->toThrow(HttpException::class);
});

it('exposes pause and resume URLs in the editor only for saved pipelines', function (): void {
    $pipeline = Pipeline::query()->create(['name' => 'Saved', 'enabled' => true, 'steps' => []]);
    $pipeline->triggers()->create(['type' => TriggerType::Manual, 'settings' => []]);

    $props = static fn(?int $id): array => new ReflectionClass($response = app(EditController::class)($id))
        ->getProperty('props')
        ->getValue($response);

    $new = $props(null);
    $existing = $props($pipeline->id);

    expect($new['pauseUrl'])
        ->toBeNull()
        ->and($new['resumeUrl'])
        ->toBeNull()
        ->and($existing['pauseUrl'])
        ->toBe(Url::cpUrl('pipeline/' . $pipeline->id . '/pause'))
        ->and($existing['resumeUrl'])
        ->toBe(Url::cpUrl('pipeline/' . $pipeline->id . '/resume'));
});

it('renders recent runs with steps and dry-run flag', function (): void {
    $pipeline = Pipeline::query()->create(['name' => 'LogTest', 'enabled' => true, 'steps' => []]);
    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $run = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'dryRun' => true,
            'status' => RunStatus::Succeeded,
            'startedAt' => now(),
        ]);

    $run->steps()->create([
        'handle' => 'step_one',
        'position' => 0,
        'status' => RunStatus::Succeeded->value,
        'input' => ['value' => 'hi'],
        'output' => ['value' => 'hi'],
        'durationMs' => 5,
    ]);

    $response = app(RunsController::class)(app(Pipelines::class));

    $page = new ReflectionClass($response)
        ->getProperty('props')
        ->getValue($response);

    expect($page['runs'])
        ->toHaveCount(1)
        ->and($page['runs'][0]['pipeline'])
        ->toBe('LogTest')
        ->and($page['runs'][0]['dryRun'])
        ->toBeTrue()
        ->and($page['runs'][0]['steps'][0])
        ->toMatchArray([
            'handle' => 'step_one',
            'status' => 'succeeded',
            'durationMs' => 5,
        ]);
});

it('renders the settings screen as editable when admin changes are allowed and read-only when disallowed', function (): void {
    $generalConfig = app(GeneralConfig::class);
    $original = $generalConfig->allowAdminChanges;

    try {
        $generalConfig->allowAdminChanges = true;
        $editable = app(SettingsController::class)($generalConfig, app(PluginSettingsUi::class));

        $reflection = new ReflectionClass($editable);
        $editableProps = $reflection->getProperty('inertiaProps')->getValue($editable);
        $ui = $editableProps['ui'];

        expect($editable->title)
            ->toBe('Settings')
            ->and($editable->selectedSubnavItem)
            ->toBe('settings')
            ->and($reflection->getProperty('inertiaPage')->getValue($editable))
            ->toBe('Ui')
            ->and($editableProps['readOnly'])
            ->toBeFalse()
            ->and($editableProps['submit']['url'])
            ->toBe(Url::cpUrl('settings/plugins/pipeline'))
            ->and(array_map(static fn($node): string => $node->props['label'], $ui->nodes))
            ->toBe([
                'Runs per pipeline per hour',
                'Agent tokens per pipeline per day',
                'Consecutive failures before pausing',
                'Entry cooldown (seconds)',
                'Default loop max iterations',
                'HTTP request timeout (seconds)',
                'Keep run logs for (days)',
            ])
            ->and($ui->values['settings'])
            ->toBe([
                'runsPerHour' => 60,
                'tokensPerDay' => 100_000,
                'maxFailures' => 5,
                'entryCooldownSeconds' => 5,
                'defaultLoopMaxIterations' => 100,
                'httpTimeoutSeconds' => 15,
                'pruneDays' => 30,
            ]);

        $generalConfig->allowAdminChanges = false;
        $readOnly = app(SettingsController::class)($generalConfig, app(PluginSettingsUi::class));
        $readOnlyProps = $reflection->getProperty('inertiaProps')->getValue($readOnly);

        expect($readOnlyProps['readOnly'])->toBeTrue()->and($readOnlyProps)->not->toHaveKey('submit');
    } finally {
        $generalConfig->allowAdminChanges = $original;
    }
});

it('adds the sections to the plugin nav', function (): void {
    $item = Plugin::getInstance()->getCpNavItem();

    expect(array_map(static fn($child) => $child->label, $item->subnav))->toBe(['Pipelines', 'Runs', 'Settings']);
});

it('installs the pipeline tables', function (): void {
    expect(Schema::hasTable('pline_pipelines'))
        ->toBeTrue()
        ->and(Schema::hasTable('pline_triggers'))
        ->toBeTrue()
        ->and(Schema::hasTable('pline_runs'))
        ->toBeTrue()
        ->and(Schema::hasTable('pline_run_steps'))
        ->toBeTrue();
});
