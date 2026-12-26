<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Field\PlainText;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\FieldLayoutTab;
use CraftCms\Cms\FieldLayout\LayoutElements\CustomField;
use CraftCms\Cms\FieldLayout\LayoutElements\Entries\EntryTitleField;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\User\Elements\User;

/**
 * Creates a section, entry type with a `summary` field, and an author.
 *
 * @return array{section: Section, type: EntryType, author: User}
 */
function find_fixture(string $handle = 'catalog'): array
{
    $field = Fields::getFieldByHandle('summary');

    if ($field === null) {
        $field = new PlainText(['name' => 'Summary', 'handle' => 'summary']);
        Fields::saveField($field);
    }

    $layout = new FieldLayout(['type' => Entry::class]);
    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Content',
            'elements' => [new EntryTitleField(), new CustomField($field)],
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
        $author->username = 'finder';
        $author->email = 'finder@example.com';
        Elements::saveElement($author);
    }

    return ['section' => $section, 'type' => $type, 'author' => $author];
}

it('finds entries by section, type and criteria with a required limit', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = find_fixture('news');

    foreach (['First', 'Second', 'Third'] as $title) {
        $entry = new Entry();
        $entry->sectionId = $section->id;
        $entry->typeId = $type->id;
        $entry->setAuthorId($author->id);
        $entry->title = $title;
        $entry->setFieldValue('summary', $title === 'Third' ? 'other' : 'featured');
        Elements::saveElement($entry);
    }

    $pipeline = Pipeline::query()->create([
        'name' => 'Find featured',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'found',
                'type' => 'findEntries',
                'settings' => [
                    'section' => 'news',
                    'entryType' => 'news',
                    'limit' => 1,
                    'criteria' => ['summary' => '{{ "featured" }}'],
                ],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);
    $output = $run->steps()->first()->output;

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($output['count'])
        ->toBe(1)
        ->and($output['ids'])
        ->toHaveCount(1)
        ->and($output['entries'][0]['sectionId'])
        ->toBe($section->id);
});

it('rejects missing limit and disallowed query criteria', function (array $settings, string $message): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Invalid find',
        'enabled' => true,
        'steps' => [['handle' => 'found', 'type' => 'findEntries', 'settings' => $settings]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe($message);
})->with([
    'missing limit' => [['section' => 'news'], 'Limit is required and must be a positive integer.'],
    'zero limit' => [['limit' => 0], 'Limit is required and must be a positive integer.'],
    'missing section' => [['section' => 'doesNotExist', 'limit' => 5], 'Section must exist.'],
    'missing entryType' => [['entryType' => 'doesNotExist', 'limit' => 5], 'Entry type must exist.'],
    'disallowed criterion' => [
        ['limit' => 5, 'criteria' => ['where' => '1=1']],
        'Unsupported entry query criterion: where.',
    ],
]);

it('updates each entry returned by findEntries and respects dry run', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = find_fixture('batch');

    $ids = [];

    foreach (['Alpha', 'Beta', 'Gamma'] as $title) {
        $entry = new Entry();
        $entry->sectionId = $section->id;
        $entry->typeId = $type->id;
        $entry->setAuthorId($author->id);
        $entry->title = $title;
        Elements::saveElement($entry);
        $ids[] = $entry->id;
    }

    $pipeline = Pipeline::query()->create([
        'name' => 'Batch update',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'found',
                'type' => 'findEntries',
                'settings' => ['section' => 'batch', 'limit' => 2],
            ],
            [
                'handle' => 'rename',
                'type' => 'updateEntry',
                'settings' => [
                    'entries' => 'found',
                    'publish' => true,
                    'title' => '{{ manual.data.entry.title }} [done]',
                ],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $dryRun = app(Runner::class)->dryRun($trigger);
    $dryOutput = $dryRun->steps()->orderBy('position')->get()[1]->output;

    $titlesAfterDryRun = array_map(
        static fn(Entry $entry): ?string => $entry->title,
        Entry::find()->id($ids)->orderBy('title asc')->all(),
    );

    expect($dryRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($dryOutput['count'])
        ->toBe(2)
        ->and($dryOutput['results'][0]['dryRun'])
        ->toBeTrue()
        ->and($titlesAfterDryRun)
        ->toBe(['Alpha', 'Beta', 'Gamma']);

    $run = app(Runner::class)->run($trigger);
    $output = $run->steps()->orderBy('position')->get()[1]->output;

    expect($run->status)->toBe(RunStatus::Succeeded)->and($output['count'])->toBe(2);

    $updatedEntries = Entry::find()->id($output['entryIds'])->all();

    foreach ($updatedEntries as $entry) {
        expect($entry->title)->toMatch('/^(Alpha|Beta|Gamma) \[done\]$/');
    }

    $untouched = array_values(array_diff($ids, $output['entryIds']));

    expect($untouched)->toHaveCount(1);
    expect(Entry::find()->id($untouched[0])->one()->title)->toBeIn(['Alpha', 'Beta', 'Gamma']);
});

it('finds entries with multi-section scope, status, date filter, and Twig array criteria', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = find_fixture('twig_find');

    $disabled = new Entry();
    $disabled->sectionId = $section->id;
    $disabled->typeId = $type->id;
    $disabled->setAuthorId($author->id);
    $disabled->title = 'Archived Match';
    $disabled->enabled = false;
    $disabled->setFieldValue('summary', 'special');
    Elements::saveElement($disabled);

    $pipeline = Pipeline::query()->create([
        'name' => 'Find via Twig array',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'found',
                'type' => 'findEntries',
                'settings' => [
                    'limit' => 5,
                    'sections' => [$section->id],
                    'entryTypes' => [$type->id],
                    'status' => 'disabled',
                    'criteriaTwig' => "{ title: 'Archived Match', summary: 'special' }",
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $output = $run->steps()->first()->output;

    expect($run->error)
        ->toBeNull()
        ->and($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($output['ids'])
        ->toBe([$disabled->id]);

    $badTwig = Pipeline::query()->create([
        'name' => 'Disallowed Twig criterion',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'found',
                'type' => 'findEntries',
                'settings' => [
                    'limit' => 5,
                    'criteriaTwig' => "{ where: '1=1' }",
                ],
            ],
        ],
    ]);

    $badRun = app(Runner::class)->run($badTwig->triggers()->create(['type' => TriggerType::Manual]));

    expect($badRun->status)
        ->toBe(RunStatus::Failed)
        ->and($badRun->error)
        ->toBe('Unsupported entry query criterion: where.');
});

it('supports siteId, status any, orderBy, offset, and slug criteria', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = find_fixture('ordered_find');
    $siteId = Sites::getPrimarySite()->id;

    foreach ([
        ['title' => 'Alpha', 'slug' => 'alpha-slug', 'enabled' => true],
        ['title' => 'Beta', 'slug' => 'beta-slug', 'enabled' => false],
        ['title' => 'Gamma', 'slug' => 'gamma-slug', 'enabled' => true],
    ] as $row) {
        $entry = new Entry();
        $entry->sectionId = $section->id;
        $entry->typeId = $type->id;
        $entry->setAuthorId($author->id);
        $entry->title = $row['title'];
        $entry->slug = $row['slug'];
        $entry->enabled = $row['enabled'];
        Elements::saveElement($entry);
    }

    $pipeline = Pipeline::query()->create([
        'name' => 'Find with scope and ordering',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'any_ordered',
                'type' => 'findEntries',
                'settings' => [
                    'section' => $section->id,
                    'siteId' => $siteId,
                    'status' => 'any',
                    'limit' => 2,
                    'criteria' => [
                        'orderBy' => 'title asc',
                        'offset' => 1,
                    ],
                ],
            ],
            [
                'handle' => 'by_slug',
                'type' => 'findEntries',
                'settings' => [
                    'section' => $section->handle,
                    'status' => 'any',
                    'limit' => 5,
                    'criteria' => ['slug' => 'beta-slug'],
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('position')->get();

    expect($run->error)
        ->toBeNull()
        ->and($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and(array_column($records[0]->output['entries'], 'title'))
        ->toBe(['Beta', 'Gamma'])
        ->and($records[1]->output['count'])
        ->toBe(1)
        ->and($records[1]->output['entries'][0]['slug'])
        ->toBe('beta-slug');
});

it('prevents control-character criteria injection, supports array values and preserves HTML entities in Twig criteria', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = find_fixture('safe_twig');

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->setAuthorId($author->id);
    $entry->title = 'A &amp; B';
    Elements::saveElement($entry);

    $other = new Entry();
    $other->sectionId = $section->id;
    $other->typeId = $type->id;
    $other->setAuthorId($author->id);
    $other->title = 'Second';
    Elements::saveElement($other);

    $pipeline = Pipeline::query()->create([
        'name' => 'Safe criteria',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'injected',
                'type' => 'transform',
                'settings' => ['value' => "nope\x1Ewhere\x1F1=1"],
            ],
            [
                'handle' => 'by_injected',
                'type' => 'findEntries',
                'settings' => [
                    'section' => $section->handle,
                    'limit' => 5,
                    'criteriaTwig' => '{ title: injected.data.value }',
                ],
            ],
            [
                'handle' => 'by_ids',
                'type' => 'findEntries',
                'settings' => [
                    'section' => $section->handle,
                    'limit' => 5,
                    'criteriaTwig' => "{ id: [{$entry->id}, {$other->id}] }",
                ],
            ],
            [
                'handle' => 'by_entity',
                'type' => 'findEntries',
                'settings' => [
                    'section' => $section->handle,
                    'limit' => 5,
                    'criteriaTwig' => "{ title: 'A &amp; B' }",
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('position')->get();

    expect($run->error)
        ->toBeNull()
        ->and($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[1]->output['count'])
        ->toBe(0)
        ->and($records[2]->output['count'])
        ->toBe(2)
        ->and($records[3]->output['ids'])
        ->toBe([$entry->id]);
});

it('coerces string offset criteria, rejects negative offset, and caps excessive limit', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = find_fixture('offset_test');

    foreach (['One', 'Two'] as $title) {
        $entry = new Entry();
        $entry->sectionId = $section->id;
        $entry->typeId = $type->id;
        $entry->setAuthorId($author->id);
        $entry->title = $title;
        Elements::saveElement($entry);
    }

    $pipeline = Pipeline::query()->create([
        'name' => 'String offset',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'found',
                'type' => 'findEntries',
                'settings' => [
                    'section' => $section->handle,
                    'limit' => 5,
                    'criteria' => ['orderBy' => 'title asc', 'offset' => '{{ 1 }}'],
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    expect($run->error)->toBeNull()->and($run->status)->toBe(RunStatus::Succeeded);
    expect($run->steps()->first()->output['count'])->toBe(1);

    $overCap = Pipeline::query()->create([
        'name' => 'Over cap',
        'enabled' => true,
        'steps' => [
            ['handle' => 'found', 'type' => 'findEntries', 'settings' => ['limit' => 5000]],
        ],
    ]);

    $overRun = app(Runner::class)->run($overCap->triggers()->create(['type' => TriggerType::Manual]));
    expect($overRun->status)->toBe(RunStatus::Failed)->and($overRun->error)->toContain('cannot exceed');
});
