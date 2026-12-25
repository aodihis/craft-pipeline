<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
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
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\User\Elements\User;

/**
 * Creates a minimal section, entry type and author for transform tests.
 *
 * @return array{section: Section, type: EntryType, author: User}
 */
function transform_fixture(string $handle): array
{
    $layout = new FieldLayout(['type' => Entry::class]);
    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Content',
            'elements' => [new EntryTitleField()],
        ]),
    ]);

    $type = new EntryType(['name' => ucfirst($handle), 'handle' => $handle]);
    $type->setFieldLayout($layout);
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

    $author = User::find()->one();

    if (!$author instanceof User) {
        $author = new User();
        $author->username = 'transformer';
        $author->email = 'transformer@example.com';
        Elements::saveElement($author);
    }

    return ['section' => $section, 'type' => $type, 'author' => $author];
}

it('renders Twig values using entry, trigger and earlier step outputs and defaults missing value to empty string', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = transform_fixture('transform_render');

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->setAuthorId($author->id);
    $entry->title = 'Hello World';
    Elements::saveElement($entry);

    $pipeline = Pipeline::query()->create([
        'name' => 'Transform values',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'upper',
                'type' => 'transform',
                'settings' => ['value' => '{{ entry.title|upper }} ({{ trigger.type }})'],
            ],
            ['handle' => 'wrap', 'type' => 'transform', 'settings' => ['value' => '[{{ steps.upper.value }}]']],
            ['handle' => 'blank', 'type' => 'transform', 'settings' => []],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]), $entry->id);
    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[0]->output)
        ->toBe(['value' => 'HELLO WORLD (manual)'])
        ->and($records[1]->output)
        ->toBe(['value' => '[HELLO WORLD (manual)]'])
        ->and($records[2]->output)
        ->toBe(['value' => '']);
});

it('never re-renders Twig syntax returned by an earlier step and blocks disallowed sandbox tags', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Single pass',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'raw',
                'type' => 'transform',
                'settings' => ['value' => '{% verbatim %}{{ 1 + 1 }}{% endverbatim %}'],
            ],
            ['handle' => 'echo', 'type' => 'transform', 'settings' => ['value' => '{{ steps.raw.value }}']],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)->toBe(RunStatus::Succeeded)->and($records[1]->output)->toBe(['value' => '{{ 1 + 1 }}']);

    $blocked = Pipeline::query()->create([
        'name' => 'Blocked sandbox',
        'enabled' => true,
        'steps' => [['handle' => 'bad', 'type' => 'transform', 'settings' => ['value' => "{% include 'index' %}"]]],
    ]);

    $blockedRun = app(Runner::class)->run($blocked->triggers()->create(['type' => TriggerType::Manual]));

    expect($blockedRun->status)->toBe(RunStatus::Failed);
});

it('loads trashed entries into context so entryRemoved pipelines can transform their fields', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = transform_fixture('transform_trashed');

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->setAuthorId($author->id);
    $entry->title = 'Gone soon';
    Elements::saveElement($entry);
    Elements::deleteElement($entry);

    $pipeline = Pipeline::query()->create([
        'name' => 'After delete',
        'enabled' => true,
        'steps' => [['handle' => 'title', 'type' => 'transform', 'settings' => ['value' => '{{ entry.title }}']]],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::EntryRemoved]), $entry->id);

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($run->steps()->first()->output)
        ->toBe(['value' => 'Gone soon']);
});
