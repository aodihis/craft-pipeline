<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Tests\Support\RecordingStep;
use CraftCms\Cms\Element\Enums\PropagationMethod;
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
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Drafts;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\Revisions;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    app(Steps::class)->register(RecordingStep::class);
    Settings::current()->entryCooldownSeconds = 0;
});

afterEach(function (): void {
    Settings::current()->entryCooldownSeconds = new Settings()->entryCooldownSeconds;
});

/**
 * Creates a channel section with one entry type and returns both.
 *
 * @return array{section: Section, type: EntryType}
 */
function make_section(string $handle = 'news'): array
{
    $type = new EntryType(['name' => ucfirst($handle), 'handle' => $handle]);
    EntryTypes::saveEntryType($type);

    $siteSettings = [];

    foreach (Sites::getAllSites() as $site) {
        $siteSettings[$site->id] = new SectionSiteSettings([
            'siteId' => $site->id,
            'enabledByDefault' => true,
            'hasUrls' => false,
        ]);
    }

    $section = new Section([
        'name' => ucfirst($handle),
        'handle' => $handle,
        'type' => SectionType::Channel,
        'propagationMethod' => PropagationMethod::All,
        'siteSettings' => $siteSettings,
    ]);

    $section->setEntryTypes([$type]);
    Sections::saveSection($section);

    return ['section' => $section, 'type' => $type];
}

/**
 * Creates an enabled pipeline with one trigger and a recording step.
 *
 * @param array<string, mixed>|null $settings
 */
function make_entry_pipeline(TriggerType $type, ?array $settings = null): Pipeline
{
    $pipeline = Pipeline::query()->create([
        'name' => 'Entry ' . $type->value,
        'enabled' => true,
        'steps' => [['handle' => 'rec', 'type' => 'recording', 'settings' => ['ok' => true]]],
    ]);

    $pipeline->triggers()->create(['type' => $type, 'settings' => $settings]);

    return $pipeline;
}

it('fires entry created once on first save and not on updates', function (): void {
    ['section' => $section, 'type' => $type] = make_section();
    $created = make_entry_pipeline(TriggerType::EntryCreated);
    $saved = make_entry_pipeline(TriggerType::EntrySaved);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'Hello';
    Elements::saveElement($entry);

    $entry->title = 'Updated';
    Elements::saveElement($entry);

    expect($created->runs()->count())
        ->toBe(1)
        ->and($created->runs()->first()->status)
        ->toBe(RunStatus::Succeeded)
        ->and($created->runs()->first()->entryId)
        ->toBe($entry->id)
        ->and($saved->runs()->count())
        ->toBe(2);
});

it('fires entry created once when publishing a new entry from a draft', function (): void {
    ['section' => $section, 'type' => $type] = make_section('articles');
    $created = make_entry_pipeline(TriggerType::EntryCreated);

    $draft = new Entry();
    $draft->sectionId = $section->id;
    $draft->typeId = $type->id;
    $draft->title = 'Draft title';
    Drafts::saveElementAsDraft($draft, name: 'First draft');

    expect($created->runs()->count())->toBe(0);

    $published = Drafts::applyDraft($draft);

    expect($created->runs()->count())->toBe(1)->and($created->runs()->first()->entryId)->toBe($published->id);

    $published->title = 'Edited after publish';
    Elements::saveElement($published);

    expect($created->runs()->count())->toBe(1);
});

it('fires entry removed on delete and when a save disables the entry', function (): void {
    ['section' => $section, 'type' => $type] = make_section('posts');
    $removed = make_entry_pipeline(TriggerType::EntryRemoved);

    $disabledNew = new Entry();
    $disabledNew->sectionId = $section->id;
    $disabledNew->typeId = $type->id;
    $disabledNew->title = 'Born disabled';
    $disabledNew->enabled = false;
    Elements::saveElement($disabledNew);

    expect($removed->runs()->count())->toBe(0);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'Live entry';
    Elements::saveElement($entry);

    $entry->enabled = false;
    Elements::saveElement($entry);

    expect($removed->runs()->count())->toBe(1);

    Elements::deleteElement($entry);

    expect($removed->runs()->count())->toBe(2);
});

it('filters entry triggers by section, entry type and site', function (): void {
    ['section' => $news, 'type' => $newsType] = make_section('news');
    ['section' => $blog, 'type' => $blogType] = make_section('blog');
    $siteId = Sites::getPrimarySite()->id;

    $matching = make_entry_pipeline(TriggerType::EntrySaved, [
        'sections' => [$news->id],
        'entryTypes' => [$newsType->id],
        'sites' => [$siteId],
    ]);

    $wrongSection = make_entry_pipeline(TriggerType::EntrySaved, ['sections' => [$blog->id]]);
    $wrongType = make_entry_pipeline(TriggerType::EntrySaved, ['entryTypes' => [$blogType->id]]);
    $wrongSite = make_entry_pipeline(TriggerType::EntrySaved, ['sites' => [$siteId + 999]]);

    $entry = new Entry();
    $entry->sectionId = $news->id;
    $entry->typeId = $newsType->id;
    $entry->title = 'Scoped';
    Elements::saveElement($entry);

    expect($matching->runs()->count())
        ->toBe(1)
        ->and($wrongSection->runs()->count())
        ->toBe(0)
        ->and($wrongType->runs()->count())
        ->toBe(0)
        ->and($wrongSite->runs()->count())
        ->toBe(0);
});

it('ignores drafts, provisional drafts, revisions, resaving and non-entry elements', function (): void {
    ['section' => $section, 'type' => $type] = make_section('docs');
    $saved = make_entry_pipeline(TriggerType::EntrySaved);
    $removed = make_entry_pipeline(TriggerType::EntryRemoved);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'Canonical';
    Elements::saveElement($entry);

    expect($saved->runs()->count())->toBe(1);

    $draft = Drafts::createDraft($entry, name: 'WIP');
    $draft->title = 'WIP edit';
    Elements::saveElement($draft);
    Elements::deleteElement($draft);

    $provisional = Drafts::createDraft($entry, provisional: true);
    $provisional->title = 'Provisional edit';
    Elements::saveElement($provisional);

    Revisions::createRevision($entry);

    $entry->resaving = true;
    $entry->title = 'Bulk resave';
    Elements::saveElement($entry);
    $entry->resaving = false;

    $user = new User();
    $user->username = 'pipeline_tester';
    $user->email = 'tester@example.com';
    Elements::saveElement($user);
    Elements::deleteElement($user);

    expect($saved->runs()->count())->toBe(1)->and($removed->runs()->count())->toBe(0);
});

it('makes one run when saving a multi-site entry', function (): void {
    $primary = Sites::getPrimarySite();

    $second = new Site([
        'groupId' => $primary->groupId,
        'name' => 'French',
        'handle' => 'fr',
        'language' => 'fr-FR',
        'baseUrl' => 'https://localhost/fr/',
        'hasUrls' => true,
    ]);

    Sites::saveSite($second);

    ['section' => $section, 'type' => $type] = make_section('multi');
    $saved = make_entry_pipeline(TriggerType::EntrySaved);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'Bonjour';
    Elements::saveElement($entry);

    expect($saved->runs()->count())->toBe(1);
});

it('does not dispatch a run or consume debounce when the outer transaction rolls back', function (): void {
    Settings::current()->entryCooldownSeconds = 5;

    ['section' => $section, 'type' => $type] = make_section('tx');
    $saved = make_entry_pipeline(TriggerType::EntrySaved);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'Initial';
    Elements::saveElement($entry);

    $this->travel(6)->seconds();

    expect(static function () use ($entry): void {
        DB::transaction(static function () use ($entry): void {
            $entry->title = 'Rolled back';
            Elements::saveElement($entry);

            throw new RuntimeException('Abort transaction');
        });
    })->toThrow(RuntimeException::class);

    expect($saved->runs()->count())->toBe(1);

    $entry->title = 'Saved after rollback';
    Elements::saveElement($entry);

    expect($saved->runs()->count())->toBe(2)->and(Run::query()->count())->toBe(2);
});

it('loads the triggering secondary site entry on multi-site saves and ignores permanent delete of trashed entries', function (): void {
    $primary = Sites::getPrimarySite();

    $second = new Site([
        'groupId' => $primary->groupId,
        'name' => 'German',
        'handle' => 'de',
        'language' => 'de-DE',
        'baseUrl' => 'https://localhost/de/',
        'hasUrls' => true,
    ]);

    Sites::saveSite($second);

    ['section' => $section, 'type' => $type] = make_section('multisite_ctx');

    $saved = Pipeline::query()->create([
        'name' => 'Read German slug',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'capture',
                'type' => 'transform',
                'settings' => ['value' => '{{ entry_saved.data.entry.slug }}:{{ entry_saved.data.entry.siteId }}'],
            ],
        ],
    ]);

    $saved
        ->triggers()
        ->create([
            'type' => TriggerType::EntrySaved,
            'settings' => ['sections' => [$section->id], 'sites' => [$second->id]],
        ]);

    $removed = make_entry_pipeline(TriggerType::EntryRemoved, ['sections' => [$section->id]]);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'English Title';
    $entry->slug = 'english-slug';
    Elements::saveElement($entry);

    $german = Entry::find()->id($entry->id)->siteId($second->id)->one();
    $german->title = 'Deutscher Titel';
    $german->slug = 'deutscher-slug';
    Elements::saveElement($german);

    $step = $saved->runs()->latest('id')->firstOrFail()->steps()->firstOrFail();

    expect($step->output)->toBe(['data' => "deutscher-slug:{$second->id}"]);

    Elements::deleteElement($entry, false);
    expect($removed->runs()->count())->toBe(1);

    $trashed = Entry::find()->id($entry->id)->trashed()->one();
    Elements::deleteElement($trashed, true);

    expect($removed->runs()->count())->toBe(1);
});

it('filters entrySaved triggers by changedFields and exposes changedFields to steps', function (): void {
    $summaryField = new PlainText(['name' => 'Summary', 'handle' => 'dirtySummary']);
    Fields::saveField($summaryField);

    $layout = new FieldLayout(['type' => Entry::class]);
    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Content',
            'elements' => [new EntryTitleField(), new CustomField($summaryField)],
        ]),
    ]);

    $type = new EntryType(['name' => 'Dirty Article', 'handle' => 'dirtyArticle']);
    $type->setFieldLayout($layout);
    EntryTypes::saveEntryType($type);

    $siteId = Sites::getPrimarySite()->id;

    $section = new Section([
        'name' => 'Dirty Check',
        'handle' => 'dirtyCheck',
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

    $titleWatcher = Pipeline::query()->create([
        'name' => 'Watch title changes',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'capture',
                'type' => 'transform',
                'settings' => ['value' => '{{ entry_saved.data.changedFields|join(",") }}'],
            ],
        ],
    ]);

    $titleWatcher
        ->triggers()
        ->create([
            'type' => TriggerType::EntrySaved,
            'settings' => ['sections' => [$section->id], 'changedFields' => ['title']],
        ]);

    $summaryWatcher = Pipeline::query()->create([
        'name' => 'Watch summary changes',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'capture',
                'type' => 'transform',
                'settings' => ['value' => '{{ entry_saved.data.changedFields|join(",") }}'],
            ],
        ],
    ]);

    $summaryWatcher
        ->triggers()
        ->create([
            'type' => TriggerType::EntrySaved,
            'settings' => ['sections' => [$section->id], 'changedFields' => ['dirtySummary']],
        ]);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'Initial Title';
    $entry->setFieldValue('dirtySummary', 'Initial summary');
    Elements::saveElement($entry);

    expect($titleWatcher->runs()->count())->toBe(1)->and($summaryWatcher->runs()->count())->toBe(1);

    $fresh = Entry::find()->id($entry->id)->one();
    $fresh->title = 'New Title Only';
    Elements::saveElement($fresh);

    $latestTitleStep = $titleWatcher->runs()->latest('id')->firstOrFail()->steps()->firstOrFail();

    expect($titleWatcher->runs()->count())
        ->toBe(2)
        ->and($summaryWatcher->runs()->count())
        ->toBe(1)
        ->and($latestTitleStep->output['data'])
        ->toContain('title');

    $fresh2 = Entry::find()->id($entry->id)->one();
    $fresh2->setFieldValue('dirtySummary', 'Updated summary only');
    Elements::saveElement($fresh2);

    $latestSummaryStep = $summaryWatcher->runs()->latest('id')->firstOrFail()->steps()->firstOrFail();

    expect($titleWatcher->runs()->count())
        ->toBe(2)
        ->and($summaryWatcher->runs()->count())
        ->toBe(2)
        ->and($latestSummaryStep->output['data'])
        ->toContain('dirtySummary');
});
