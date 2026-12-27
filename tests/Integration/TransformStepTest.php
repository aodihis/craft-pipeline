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
                'settings' => ['value' => '{{ manual.data.entry.title|upper }} ({{ manual.type }})'],
            ],
            ['handle' => 'wrap', 'type' => 'transform', 'settings' => ['value' => '[{{ upper.data }}]']],
            ['handle' => 'blank', 'type' => 'transform', 'settings' => []],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]), $entry->id);
    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[0]->output)
        ->toBe(['data' => 'HELLO WORLD (manual)'])
        ->and($records[1]->output)
        ->toBe(['data' => '[HELLO WORLD (manual)]'])
        ->and($records[2]->output)
        ->toBe(['data' => '']);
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
        'steps' => [[
            'handle' => 'title',
            'type' => 'transform',
            'settings' => ['value' => '{{ entry_removed.data.entry.title }}'],
        ]],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::EntryRemoved]), $entry->id);

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($run->steps()->first()->output)
        ->toBe(['data' => 'Gone soon']);
});

it('parses JSON output so later steps can access nested keys and lists', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = transform_fixture('transform_json');

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->setAuthorId($author->id);
    $entry->title = 'Tom & "Jerry"';
    Elements::saveElement($entry);

    $pipeline = Pipeline::query()->create([
        'name' => 'Transform JSON',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'payload',
                'type' => 'transform',
                'settings' => [
                    'outputFormat' => 'json',
                    'value' => '{"title": "{{ manual.data.entry.title|e(\'js\') }}", "tags": ["news", "featured"], "meta": {"count": 2}, "data": "inner"}',
                ],
            ],
            [
                'handle' => 'read',
                'type' => 'transform',
                'settings' => [
                    'value' => '{{ payload.data.title }}|{{ payload.data.tags[1] }}|{{ payload.data.meta.count }}|{{ payload.data.data }}',
                ],
            ],
            [
                'handle' => 'items',
                'type' => 'transform',
                'settings' => [
                    'outputFormat' => 'json',
                    'value' => '["alpha", "beta"]',
                ],
            ],
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => 'items.data']],
            [
                'handle' => 'each',
                'type' => 'transform',
                'settings' => ['value' => '{{ loop.item }}:{{ items.data[0] }}'],
            ],
            ['handle' => 'loop_end', 'type' => 'loopEnd', 'settings' => []],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]), $entry->id);
    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[0]->output)
        ->toBe([
            'data' => [
                'title' => 'Tom & "Jerry"',
                'tags' => ['news', 'featured'],
                'meta' => ['count' => 2],
                'data' => 'inner',
            ],
        ])
        ->and($records[1]->output)
        ->toBe(['data' => 'Tom & "Jerry"|featured|2|inner'])
        ->and($records[2]->output)
        ->toBe(['data' => ['alpha', 'beta']])
        ->and($records[4]->output)
        ->toBe(['data' => 'alpha:alpha'])
        ->and($records[5]->output)
        ->toBe(['data' => 'beta:alpha']);
});

it('fails the step when outputFormat is json and rendered output is not valid JSON', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Invalid transform JSON',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'bad',
                'type' => 'transform',
                'settings' => [
                    'outputFormat' => 'json',
                    'value' => '{not valid json}',
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $step = $run->steps()->first();

    expect($run->status)->toBe(RunStatus::Failed)->and($step->error)->toContain('Transform output is not valid JSON');
});

it('exposes only the firing trigger under its custom handle when a pipeline has multiple triggers', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = transform_fixture('transform_multi_trigger');

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->setAuthorId($author->id);
    $entry->title = 'Multi Entry';
    Elements::saveElement($entry);

    $pipeline = Pipeline::query()->create([
        'name' => 'Multi trigger handles',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'out',
                'type' => 'transform',
                'settings' => [
                    'value' => '{% if blog_saved is defined %}blog:{{ blog_saved.data.entry.title }}{% elseif news_saved is defined %}news:{{ news_saved.data.entry.title }}{% endif %}',
                ],
            ],
        ],
    ]);

    $blogTrigger = $pipeline->triggers()->create(['handle' => 'blog_saved', 'type' => TriggerType::EntrySaved]);
    $newsTrigger = $pipeline->triggers()->create(['handle' => 'news_saved', 'type' => TriggerType::EntrySaved]);

    $blogRun = app(Runner::class)->run($blogTrigger, $entry->id);
    $newsRun = app(Runner::class)->run($newsTrigger, $entry->id);

    expect($blogRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($blogRun->steps()->first()->output)
        ->toBe(['data' => 'blog:Multi Entry'])
        ->and($newsRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($newsRun->steps()->first()->output)
        ->toBe(['data' => 'news:Multi Entry']);
});
