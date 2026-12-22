<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\Steps;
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
 * Creates a section, entry type with a plain-text `summary` field, and an author.
 *
 * @return array{section: Section, type: EntryType, author: User}
 */
function step_fixture(string $handle = 'articles'): array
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
        $author->username = 'author';
        $author->email = 'author@example.com';
        Elements::saveElement($author);
    }

    return ['section' => $section, 'type' => $type, 'author' => $author];
}

it('registers the built-in steps on plugin boot', function (): void {
    $labels = app(Steps::class)->labels();

    expect($labels)
        ->toHaveKey('continueIf', 'Continue if')
        ->toHaveKey('transform', 'Transform')
        ->toHaveKey('createEntry', 'Create entry')
        ->toHaveKey('updateEntry', 'Update entry')
        ->toHaveKey('agent', 'AI text');
});

it('continues when a condition is true and transforms values using entry and step outputs', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = step_fixture('transform');

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->setAuthorId($author->id);
    $entry->title = 'Hello World';
    Elements::saveElement($entry);

    $pipeline = Pipeline::query()->create([
        'name' => 'Transform',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'check',
                'type' => 'continueIf',
                'settings' => ['expression' => "entry.title == 'Hello World'"],
            ],
            [
                'handle' => 'upper',
                'type' => 'transform',
                'settings' => ['value' => '{{ entry.title|upper }} ({{ trigger.type }})'],
            ],
            ['handle' => 'wrap', 'type' => 'transform', 'settings' => ['value' => '[{{ steps.upper.value }}]']],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger, $entry->id);
    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records->pluck('handle')->all())
        ->toBe(['check', 'upper', 'wrap'])
        ->and($records[0]->output)
        ->toBe(['passed' => true])
        ->and($records[1]->output)
        ->toBe(['value' => 'HELLO WORLD (manual)'])
        ->and($records[2]->output)
        ->toBe(['value' => '[HELLO WORLD (manual)]']);
});

it('stops the run cleanly when a condition is false without tripping the breaker', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Gate',
        'enabled' => true,
        'steps' => [
            ['handle' => 'check', 'type' => 'continueIf', 'settings' => ['expression' => '1 == 2']],
            ['handle' => 'never', 'type' => 'transform', 'settings' => ['value' => 'unreachable']],
        ],
        'limits' => ['maxFailures' => 1],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);
    $records = $run->steps()->orderBy('id')->get();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records)
        ->toHaveCount(1)
        ->and($records[0]->output)
        ->toBe(['passed' => false])
        ->and($pipeline->fresh()->pausedAt)
        ->toBeNull();
});

it('fails when a condition expression is empty', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Empty condition',
        'enabled' => true,
        'steps' => [['handle' => 'check', 'type' => 'continueIf', 'settings' => ['expression' => '   ']]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe('Expression cannot be empty.');
});

it('evaluates full Twig templates with if/else statements in continueIf', function (): void {
    $passing = Pipeline::query()->create([
        'name' => 'Complex Twig pass',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'check',
                'type' => 'continueIf',
                'settings' => ['expression' => '{% if 2 > 1 %}true{% else %}false{% endif %}'],
            ],
            ['handle' => 'out', 'type' => 'transform', 'settings' => ['value' => 'reached']],
        ],
    ]);

    $passingTrigger = $passing->triggers()->create(['type' => TriggerType::Manual]);
    $passingRun = app(Runner::class)->run($passingTrigger);

    $stopping = Pipeline::query()->create([
        'name' => 'Complex Twig stop',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'check',
                'type' => 'continueIf',
                'settings' => ['expression' => '{% if 1 > 2 %}true{% else %}false{% endif %}'],
            ],
            ['handle' => 'out', 'type' => 'transform', 'settings' => ['value' => 'unreachable']],
        ],
    ]);

    $stoppingTrigger = $stopping->triggers()->create(['type' => TriggerType::Manual]);
    $stoppingRun = app(Runner::class)->run($stoppingTrigger);

    expect($passingRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($passingRun->steps()->where('handle', 'out')->first()?->output)
        ->toBe(['value' => 'reached'])
        ->and($stoppingRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($stoppingRun->steps()->where('handle', 'out')->exists())
        ->toBeFalse();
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

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);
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

it('loads trashed entries into context so entry-removed pipelines can read them', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = step_fixture('trashed');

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

it('creates a draft entry by default and publishes when explicitly enabled', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = step_fixture('create');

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
                    'title' => 'Draft from {{ trigger.type }}',
                    'fields' => ['summary' => 'Summary text'],
                ],
            ],
            [
                'handle' => 'live',
                'type' => 'createEntry',
                'settings' => [
                    'section' => $section->id,
                    'authorId' => $author->id,
                    'title' => 'Live entry',
                    'fields' => ['summary' => 'After {{ steps.draft.entryId }}'],
                    'publish' => true,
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
        ->and($live->title)
        ->toBe('Live entry')
        ->and($live->getFieldValue('summary'))
        ->toBe('After ' . $draft->id)
        ->and($records[1]->output['draftId'])
        ->toBeNull();
});

it('fails createEntry when section or author is missing', function (): void {
    ['section' => $section] = step_fixture('missing');

    $noSection = Pipeline::query()->create([
        'name' => 'No section',
        'enabled' => true,
        'steps' => [['handle' => 'create', 'type' => 'createEntry', 'settings' => ['section' => 'nope']]],
    ]);

    $noAuthor = Pipeline::query()->create([
        'name' => 'No author',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'create',
                'type' => 'createEntry',
                'settings' => ['section' => $section->handle, 'title' => 'Authorless'],
            ],
        ],
    ]);

    $runA = app(Runner::class)->run($noSection->triggers()->create(['type' => TriggerType::Manual]));
    $runB = app(Runner::class)->run($noAuthor->triggers()->create(['type' => TriggerType::Manual]));
    $createdId = $runB->steps()->first()->output['entryId'];
    $created = Entry::find()->id($createdId)->drafts()->status(null)->one();

    expect($runA->status)
        ->toBe(RunStatus::Failed)
        ->and($runA->error)
        ->toBe('Section is required and must exist.')
        ->and($runB->status)
        ->toBe(RunStatus::Succeeded)
        ->and($created->getAuthorId())
        ->toBeNull();
});

it('updates an entry as a draft by default and publishes when enabled', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = step_fixture('update');

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->setAuthorId($author->id);
    $entry->title = 'Original';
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
                    'title' => '{{ entry.title }} (Draft)',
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
                    'entry' => '{{ entry.id }}',
                    'title' => 'Published',
                    'fields' => ['summary' => 'Live'],
                    'publish' => true,
                ],
            ],
        ],
    ]);

    $publishRun = app(Runner::class)->run($publishPipeline
        ->triggers()
        ->create(['type' => TriggerType::Manual]), $entry->id);

    $updated = Entry::find()->id($entry->id)->status(null)->one();

    expect($publishRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($publishRun->steps()->first()->output)
        ->toBe(['entryId' => $entry->id, 'draftId' => null])
        ->and($updated->title)
        ->toBe('Published')
        ->and($updated->getFieldValue('summary'))
        ->toBe('Live');
});

it('fails updateEntry when target entry ID is missing, invalid, or not found without leaving orphaned drafts', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = step_fixture('invalidtarget');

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
            'settings' => ['entry' => '{{ steps.missing.id }}', 'title' => 'Oops'],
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

it('passes built-in entry writes through loop-safety guards', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = step_fixture('guarded');

    $selfUpdate = Pipeline::query()->create([
        'name' => 'Self publish',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'update',
                'type' => 'updateEntry',
                'settings' => ['title' => '{{ entry.title }}!', 'publish' => true],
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

    ['section' => $chainSection, 'type' => $chainType] = step_fixture('chained');

    $spawner = Pipeline::query()->create([
        'name' => 'Spawner',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'spawn',
                'type' => 'createEntry',
                'settings' => [
                    'section' => $chainSection->handle,
                    'title' => 'Child of {{ entry.title }}',
                    'publish' => true,
                ],
            ],
        ],
        'limits' => ['debounceSeconds' => 0, 'maxDepth' => 2],
    ]);

    $spawner
        ->triggers()
        ->create(['type' => TriggerType::EntryCreated, 'settings' => ['sections' => [$chainSection->id]]]);

    $seed = new Entry();
    $seed->sectionId = $chainSection->id;
    $seed->typeId = $chainType->id;
    $seed->setAuthorId($author->id);
    $seed->title = 'Root';
    Elements::saveElement($seed);

    $runs = Run::query()->where('pipelineId', $spawner->id)->orderBy('id')->get();

    expect($runs->pluck('depth')->all())->toBe([1, 2])->and(Chain::fromContext())->toBeNull();
});

it('sets enabled or disabled status when creating and updating entries', function (): void {
    ['section' => $section, 'type' => $type, 'author' => $author] = step_fixture('status_test');

    $createPipeline = Pipeline::query()->create([
        'name' => 'Create disabled',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'create',
                'type' => 'createEntry',
                'settings' => [
                    'section' => $section->id,
                    'entryType' => $type->id,
                    'authorId' => $author->id,
                    'publish' => true,
                    'enabled' => false,
                    'title' => 'Born disabled',
                ],
            ],
        ],
    ]);

    $createRun = app(Runner::class)->run($createPipeline->triggers()->create(['type' => TriggerType::Manual]));
    $entryId = $createRun->steps()->where('handle', 'create')->firstOrFail()->output['entryId'];
    $created = Entry::find()->id($entryId)->status(null)->one();

    expect($createRun->status)->toBe(RunStatus::Succeeded)->and($created->enabled)->toBeFalse();

    $updatePipeline = Pipeline::query()->create([
        'name' => 'Enable existing',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'update',
                'type' => 'updateEntry',
                'settings' => [
                    'entry' => (string) $entryId,
                    'publish' => true,
                    'enabled' => true,
                ],
            ],
        ],
    ]);

    $updateRun = app(Runner::class)->run($updatePipeline->triggers()->create(['type' => TriggerType::Manual]));
    $updated = Entry::find()->id($entryId)->status(null)->one();

    expect($updateRun->status)->toBe(RunStatus::Succeeded)->and($updated->enabled)->toBeTrue();
});
