<?php

declare(strict_types=1);

use aodihis\craftpipeline\Elements\Actions\RunPipelineAction;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Asset\Data\Volume;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Asset\Validation\AssetRules;
use CraftCms\Cms\Asset\Volumes;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Element\Events\ElementActionsResolving;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Folders;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Files\Base64Document;
use Laravel\Ai\Prompts\AgentPrompt;

use function CraftCms\Cms\craftAuth;

afterEach(function (): void {
    Settings::current()->entryCooldownSeconds = new Settings()->entryCooldownSeconds;
    craftAuth()->logout();
});

/**
 * Creates a fake local disk, Craft asset volume, and saved asset for Step 3 tests.
 *
 * @return array{volume: Volume, asset: Asset}
 */
function make_test_asset(string $handle, string $filename, string $contents, string $mime): array
{
    $disk = 'asset-step-' . $handle;

    config()->set("filesystems.disks.{$disk}", [
        'driver' => 'local',
        'root' => storage_path("framework/testing/disks/{$disk}"),
        'url' => "/assets/{$handle}",
    ]);

    Storage::fake($disk);

    $volume = new Volume([
        'name' => ucfirst($handle),
        'handle' => $handle,
        'disk' => $disk,
        'hasUrls' => true,
    ]);

    app(Volumes::class)->saveVolume($volume);

    $tempPath = tempnam(sys_get_temp_dir(), prefix: 'pipe-asset-');
    file_put_contents($tempPath, $contents);

    $asset = new Asset();
    $asset->tempFilePath = $tempPath;
    $asset->setFilename($filename);
    $asset->setMimeType($mime);
    $asset->newFolderId = Folders::getRootFolderByVolumeId($volume->id)->id;
    $asset->setVolumeId($volume->id);
    $asset->avoidFilenameConflicts = true;
    $asset->ruleset->useScenario(AssetRules::SCENARIO_CREATE);

    expect(Elements::saveElement($asset))->toBeTrue();

    return ['volume' => $volume, 'asset' => $asset];
}

it('triggers on assetSaved, passes multimodal image/document attachments to AgentStep, and updates asset alt text', function (): void {
    Settings::current()->entryCooldownSeconds = 0;

    $pdf = "%PDF-1.4\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF";

    ['volume' => $volume, 'asset' => $asset] = make_test_asset(
        handle: 'media',
        filename: 'spec.pdf',
        contents: $pdf,
        mime: 'application/pdf',
    );

    ['asset' => $doc] = make_test_asset(
        handle: 'docs',
        filename: 'brief.txt',
        contents: 'Project notes',
        mime: 'text/plain',
    );

    AnonymousAgent::fake(['Specification summary alt']);

    $pipeline = Pipeline::query()->create([
        'name' => 'Auto alt text',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'describe',
                'type' => 'agent',
                'settings' => [
                    'prompt' => 'Describe {{ asset_saved.data.asset.filename }}',
                    'attachments' => '{{ asset_saved.data.asset.id }}, ' . $doc->id,
                ],
            ],
            [
                'handle' => 'save_alt',
                'type' => 'updateAsset',
                'settings' => [
                    'alt' => '{{ describe.data.text }}',
                    'title' => 'Tagged {{ asset_saved.data.asset.filename }}',
                ],
            ],
        ],
    ]);

    $pipeline
        ->triggers()
        ->create([
            'type' => TriggerType::AssetSaved,
            'settings' => ['volumes' => [$volume->id]],
        ]);

    $freshAsset = Asset::find()->id($asset->id)->status(null)->one();
    $freshAsset->title = 'Raw spec';
    expect(Elements::saveElement($freshAsset))->toBeTrue();

    $run = $pipeline->runs()->first();
    expect($run?->error)->toBeNull()->and($run?->status)->toBe(RunStatus::Succeeded);

    AnonymousAgent::assertPrompted(
        static fn(AgentPrompt $prompt): bool => (
            count($prompt->attachments) === 2
            && $prompt->attachments[0] instanceof Base64Document
            && $prompt->attachments[1] instanceof Base64Document
        ),
    );

    $reloaded = Asset::find()->id($asset->id)->status(null)->one();

    expect($pipeline->runs()->count())
        ->toBe(1)
        ->and($reloaded->alt)
        ->toBe('Specification summary alt')
        ->and($reloaded->title)
        ->toBe('Tagged spec.pdf');
});

it('soft-deletes entries with deleteEntry and previews without deleting on dry run', function (): void {
    $type = new EntryType(['name' => 'DelType', 'handle' => 'delType']);
    EntryTypes::saveEntryType($type);
    $siteId = Sites::getPrimarySite()->id;

    $section = new Section([
        'name' => 'DelSec',
        'handle' => 'delSec',
        'type' => SectionType::Channel,
        'siteSettings' => [
            $siteId => new SectionSiteSettings(['siteId' => $siteId, 'enabledByDefault' => true, 'hasUrls' => false]),
        ],
    ]);

    $section->setEntryTypes([$type]);
    Sections::saveSection($section);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'To Delete';
    Elements::saveElement($entry);

    $pipeline = Pipeline::query()->create([
        'name' => 'Delete Flow',
        'enabled' => true,
        'steps' => [['handle' => 'rm', 'type' => 'deleteEntry', 'settings' => []]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $runner = app(Runner::class);

    $dry = $runner->dryRun($trigger, $entry->id);

    expect($dry->status)
        ->toBe(RunStatus::Succeeded)
        ->and($dry->steps()->firstOrFail()->output)
        ->toMatchArray(['dryRun' => true, 'deleted' => false, 'entryId' => $entry->id])
        ->and(Entry::find()->id($entry->id)->one())
        ->not->toBeNull();

    $live = $runner->run($trigger, $entry->id);

    expect($live->status)
        ->toBe(RunStatus::Succeeded)
        ->and($live->steps()->firstOrFail()->output)
        ->toMatchArray(['deleted' => true, 'hardDelete' => false, 'entryId' => $entry->id])
        ->and(Entry::find()->id($entry->id)->one())
        ->toBeNull()
        ->and(Entry::find()->id($entry->id)->trashed()->one())
        ->not->toBeNull();
});

it('registers and executes the RunPipelineAction bulk element action on the Entries index', function (): void {
    Edition::set(Edition::Pro);

    $admin = new User();
    $admin->username = 'actionadmin';
    $admin->email = 'actionadmin@example.com';
    $admin->admin = true;
    $admin->active = true;
    Elements::saveElement($admin, runValidation: false);
    craftAuth()->login($admin);

    $type = new EntryType(['name' => 'ActType', 'handle' => 'actType']);
    EntryTypes::saveEntryType($type);
    $siteId = Sites::getPrimarySite()->id;

    $section = new Section([
        'name' => 'ActSec',
        'handle' => 'actSec',
        'type' => SectionType::Channel,
        'siteSettings' => [
            $siteId => new SectionSiteSettings(['siteId' => $siteId, 'enabledByDefault' => true, 'hasUrls' => false]),
        ],
    ]);

    $section->setEntryTypes([$type]);
    Sections::saveSection($section);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'Bulk Target';
    Elements::saveElement($entry);

    $pipeline = Pipeline::query()->create([
        'name' => 'Bulk Enrich',
        'enabled' => true,
        'steps' => [[
            'handle' => 'echo',
            'type' => 'transform',
            'settings' => ['value' => '{{ manual.data.entry.title }}'],
        ]],
    ]);

    $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $event = new ElementActionsResolving(Entry::class, 'section:' . $section->uid);
    event($event);

    $action = array_find($event->actions, static fn(mixed $item): bool => $item instanceof RunPipelineAction);

    expect($action)
        ->toBeInstanceOf(RunPipelineAction::class)
        ->and($action->getTriggerLabel())
        ->toBe('Run pipeline: Bulk Enrich');

    $ok = $action->performAction(Entry::find()->id($entry->id));

    expect($ok)
        ->toBeTrue()
        ->and($action->getMessage())
        ->toBe('Queued 1 run for “Bulk Enrich”.')
        ->and($pipeline->runs()->count())
        ->toBe(1)
        ->and($pipeline->runs()->firstOrFail()->entryId)
        ->toBe($entry->id);
});
