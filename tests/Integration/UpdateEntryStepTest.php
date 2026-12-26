<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\Chain;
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
function update_entry_fixture(string $handle): array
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
        $author->username = 'updater';
        $author->email = 'updater@example.com';
        Elements::saveElement($author);
    }

    return ['section' => $section, 'type' => $type, 'author' => $author];
}

it('updates an entry as a draft by default and publishes title, fields and enabled status when enabled', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = update_entry_fixture('update_basic');

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->setAuthorId($author->id);
    $entry->title = 'Original';
    $entry->enabled = false;
    $entry->setFieldValue('summary', 'Before');
    Elements::saveElement($entry);

    $draftPipeline = Pipeline::query()->create([
        'name' => 'Draft update',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'revise',
                'type' => 'updateEntry',
                'settings' => [
                    'authorId' => $author->id,
                    'title' => '{{ manual.data.entry.title }} (Draft)',
                    'fields' => ['summary' => 'Proposed'],
                ],
            ],
        ],
    ]);

    $draftRun = app(Runner::class)->run($draftPipeline
        ->triggers()
        ->create(['type' => TriggerType::Manual]), $entry->id);

    $draftOutput = $draftRun->steps()->first()->output;
    $draft = Entry::find()->id($draftOutput['entryId'])->drafts()->status(null)->one();
    $canonical = Entry::find()->id($entry->id)->status(null)->one();

    expect($draftRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($draft)
        ->toBeInstanceOf(Entry::class)
        ->and($draft->getIsDraft())
        ->toBeTrue()
        ->and($draft->title)
        ->toBe('Original (Draft)')
        ->and($draft->getFieldValue('summary'))
        ->toBe('Proposed')
        ->and($canonical->title)
        ->toBe('Original')
        ->and($canonical->getFieldValue('summary'))
        ->toBe('Before');

    $publishPipeline = Pipeline::query()->create([
        'name' => 'Publish update',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'publish',
                'type' => 'updateEntry',
                'settings' => [
                    'entry' => '{{ manual.data.entry.id }}',
                    'title' => 'Published',
                    'fields' => ['summary' => 'Live'],
                    'publish' => true,
                    'enabled' => true,
                ],
            ],
        ],
    ]);

    $publishTrigger = $publishPipeline->triggers()->create(['type' => TriggerType::Manual]);
    $dryRun = app(Runner::class)->dryRun($publishTrigger, $entry->id);

    expect($dryRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($dryRun->steps()->first()->output)
        ->toMatchArray([
            'entryId' => $entry->id,
            'dryRun' => true,
            'action' => 'publish',
            'title' => 'Published',
            'enabled' => true,
        ]);

    $publishRun = app(Runner::class)->run($publishTrigger, $entry->id);
    $updated = Entry::find()->id($entry->id)->status(null)->one();

    expect($publishRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($publishRun->steps()->first()->output)
        ->toBe(['entryId' => $entry->id, 'draftId' => null])
        ->and($updated->title)
        ->toBe('Published')
        ->and($updated->enabled)
        ->toBeTrue()
        ->and($updated->getFieldValue('summary'))
        ->toBe('Live');
});

it('fails when target entry ID is missing, invalid, or not found without leaving orphaned drafts', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = update_entry_fixture('update_invalid');

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->setAuthorId($author->id);
    $entry->title = 'Untouched';
    Elements::saveElement($entry);

    $missingId = Pipeline::query()->create([
        'name' => 'No target',
        'enabled' => true,
        'steps' => [['handle' => 'up', 'type' => 'updateEntry', 'settings' => ['title' => 'X']]],
    ]);

    $invalidExplicit = Pipeline::query()->create([
        'name' => 'Invalid explicit target',
        'enabled' => true,
        'steps' => [[
            'handle' => 'up',
            'type' => 'updateEntry',
            'settings' => ['entry' => '{{ missing.data.id }}', 'title' => 'Oops'],
        ]],
    ]);

    $notFound = Pipeline::query()->create([
        'name' => 'Ghost target',
        'enabled' => true,
        'steps' => [['handle' => 'up', 'type' => 'updateEntry', 'settings' => ['entry' => 999_999, 'title' => 'X']]],
    ]);

    $badTwig = Pipeline::query()->create([
        'name' => 'Bad Twig in draft update',
        'enabled' => true,
        'steps' => [['handle' => 'up', 'type' => 'updateEntry', 'settings' => ['title' => "{% include 'nope' %}"]]],
    ]);

    $runA = app(Runner::class)->run($missingId->triggers()->create(['type' => TriggerType::Manual]));
    $runB = app(Runner::class)->run($invalidExplicit->triggers()->create(['type' => TriggerType::Manual]), $entry->id);
    $runC = app(Runner::class)->run($notFound->triggers()->create(['type' => TriggerType::Manual]));
    $runD = app(Runner::class)->run($badTwig->triggers()->create(['type' => TriggerType::Manual]), $entry->id);

    $draftsCount = Entry::find()->draftOf($entry)->drafts()->status(null)->count();

    expect($runA->status)
        ->toBe(RunStatus::Failed)
        ->and($runA->error)
        ->toBe('Target entry ID is required.')
        ->and($runB->status)
        ->toBe(RunStatus::Failed)
        ->and($runB->error)
        ->toBe('Target entry ID must be a positive integer.')
        ->and($runC->status)
        ->toBe(RunStatus::Failed)
        ->and($runC->error)
        ->toBe('Entry 999999 was not found.')
        ->and($runD->status)
        ->toBe(RunStatus::Failed)
        ->and($draftsCount)
        ->toBe(0);
});

it('passes self-updates through loop-safety guards without infinite recursion', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = update_entry_fixture('update_guarded');

    $selfUpdate = Pipeline::query()->create([
        'name' => 'Self publish',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'update',
                'type' => 'updateEntry',
                'settings' => ['title' => '{{ entry_saved.data.entry.title }}!', 'publish' => true],
            ],
        ],
        'limits' => ['debounceSeconds' => 0],
    ]);

    $selfUpdate->triggers()->create(['type' => TriggerType::EntrySaved, 'settings' => ['sections' => [$section->id]]]);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->setAuthorId($author->id);
    $entry->title = 'Once';
    Elements::saveElement($entry);

    expect($selfUpdate->runs()->count())
        ->toBe(1)
        ->and(Entry::find()->id($entry->id)->one()->title)
        ->toBe('Once!')
        ->and(Chain::fromContext())
        ->toBeNull();
});
