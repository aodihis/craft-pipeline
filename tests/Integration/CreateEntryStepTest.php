<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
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
function create_entry_fixture(string $handle, SectionType $sectionType = SectionType::Channel): array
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
        'type' => $sectionType,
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
        $author->username = 'creator';
        $author->email = 'creator@example.com';
        Elements::saveElement($author);
    }

    return ['section' => $section, 'type' => $type, 'author' => $author];
}

it('creates a draft entry by default and publishes with enabled flag, siteId and authorId when configured', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = create_entry_fixture('create_basic');
    $siteId = Sites::getPrimarySite()->id;

    $pipeline = Pipeline::query()->create([
        'name' => 'Create entries',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'draft',
                'type' => 'createEntry',
                'settings' => [
                    'section' => $section->handle,
                    'entryType' => $type->handle,
                    'authorId' => $author->id,
                    'siteId' => $siteId,
                    'title' => 'Draft from {{ manual.type }}',
                    'fields' => ['summary' => 'Summary text'],
                ],
            ],
            [
                'handle' => 'live',
                'type' => 'createEntry',
                'settings' => [
                    'section' => $section->id,
                    'entryType' => $type->id,
                    'authorId' => $author->id,
                    'title' => 'Live disabled entry',
                    'fields' => ['summary' => 'After {{ draft.data.entryId }}'],
                    'publish' => true,
                    'enabled' => false,
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('id')->get();

    $draft = Entry::find()->id($records[0]->output['entryId'])->drafts()->status(null)->one();
    $live = Entry::find()->id($records[1]->output['entryId'])->status(null)->one();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($draft)
        ->toBeInstanceOf(Entry::class)
        ->and($draft->getIsDraft())
        ->toBeTrue()
        ->and($draft->siteId)
        ->toBe($siteId)
        ->and($draft->title)
        ->toBe('Draft from manual')
        ->and($draft->getFieldValue('summary'))
        ->toBe('Summary text')
        ->and($records[0]->output['draftId'])
        ->toBe($draft->draftId)
        ->and($live)
        ->toBeInstanceOf(Entry::class)
        ->and($live->getIsDraft())
        ->toBeFalse()
        ->and($live->enabled)
        ->toBeFalse()
        ->and($live->title)
        ->toBe('Live disabled entry')
        ->and($live->getFieldValue('summary'))
        ->toBe('After ' . $draft->id)
        ->and($records[1]->output['draftId'])
        ->toBeNull();
});

it('allows omitting authorId and entryType while rejecting missing or Single sections', function (): void {
    ['section' => $channel] = create_entry_fixture('create_optional');
    ['section' => $single] = create_entry_fixture('create_single', SectionType::Single);

    $noAuthor = Pipeline::query()->create([
        'name' => 'No author',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'create',
                'type' => 'createEntry',
                'settings' => ['section' => $channel->handle, 'title' => 'Authorless'],
            ],
        ],
    ]);

    $missingSection = Pipeline::query()->create([
        'name' => 'No section',
        'enabled' => true,
        'steps' => [['handle' => 'create', 'type' => 'createEntry', 'settings' => ['section' => 'nope']]],
    ]);

    $singleSection = Pipeline::query()->create([
        'name' => 'Single section',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'create',
                'type' => 'createEntry',
                'settings' => ['section' => $single->handle, 'title' => 'Nope'],
            ],
        ],
    ]);

    $runOk = app(Runner::class)->run($noAuthor->triggers()->create(['type' => TriggerType::Manual]));
    $created = Entry::find()->id($runOk->steps()->first()->output['entryId'])->drafts()->status(null)->one();
    $runMissing = app(Runner::class)->run($missingSection->triggers()->create(['type' => TriggerType::Manual]));
    $runSingle = app(Runner::class)->run($singleSection->triggers()->create(['type' => TriggerType::Manual]));

    expect($runOk->status)
        ->toBe(RunStatus::Succeeded)
        ->and($created->getAuthorId())
        ->toBeNull()
        ->and($runMissing->status)
        ->toBe(RunStatus::Failed)
        ->and($runMissing->error)
        ->toBe('Section is required and must exist.')
        ->and($runSingle->status)
        ->toBe(RunStatus::Failed)
        ->and($runSingle->error)
        ->toBe('Cannot create an entry in a Single section.');
});

it('previews createEntry without persisting during dry run and obeys loop-safety guards on live runs', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = create_entry_fixture('create_guarded');

    $spawner = Pipeline::query()->create([
        'name' => 'Spawner',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'spawn',
                'type' => 'createEntry',
                'settings' => [
                    'section' => $section->handle,
                    'title' => 'Child of {{ entry_created.data.entry.title }}',
                    'publish' => true,
                    'enabled' => true,
                ],
            ],
        ],
        'limits' => ['debounceSeconds' => 0],
    ]);

    $trigger = $spawner
        ->triggers()
        ->create(['type' => TriggerType::EntryCreated, 'settings' => ['sections' => [$section->id]]]);

    $dryRun = app(Runner::class)->dryRun($trigger);

    expect($dryRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($dryRun->steps()->first()->output)
        ->toMatchArray([
            'dryRun' => true,
            'action' => 'publish',
            'section' => $section->handle,
            'entryType' => $type->handle,
            'enabled' => true,
        ])
        ->and(Entry::find()->sectionId($section->id)->status(null)->count())
        ->toBe(0);

    $seed = new Entry();
    $seed->sectionId = $section->id;
    $seed->typeId = $type->id;
    $seed->setAuthorId($author->id);
    $seed->title = 'Root';
    Elements::saveElement($seed);

    $runs = Run::query()->where('pipelineId', $spawner->id)->where('dryRun', false)->orderBy('id')->get();

    expect($runs->pluck('depth')->all())->toBe([1])->and(Chain::fromContext())->toBeNull();
});
