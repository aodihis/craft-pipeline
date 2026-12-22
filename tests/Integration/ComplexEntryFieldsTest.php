<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\EditorOptions;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Element\Enums\PropagationMethod;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Field\Checkboxes;
use CraftCms\Cms\Field\Contracts\FieldInterface;
use CraftCms\Cms\Field\Dropdown;
use CraftCms\Cms\Field\Entries;
use CraftCms\Cms\Field\Lightswitch;
use CraftCms\Cms\Field\Link;
use CraftCms\Cms\Field\Matrix;
use CraftCms\Cms\Field\Number;
use CraftCms\Cms\Field\PlainText;
use CraftCms\Cms\Field\Table;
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
 * Builds an entry type with a given list of custom fields.
 *
 * @param list<FieldInterface> $fields
 * @param list<EntryTitleField> $leading
 */
function make_type_with_fields(string $name, string $handle, array $fields, array $leading = []): EntryType
{
    foreach ($fields as $field) {
        Fields::saveField($field);
    }

    $entryType = new EntryType([
        'name' => $name,
        'handle' => $handle,
        'hasTitleField' => $leading !== [],
    ]);

    $layout = new FieldLayout(['type' => Entry::class]);

    $elements = [
        ...$leading,
        ...array_map(static fn(FieldInterface $field): CustomField => new CustomField($field), $fields),
    ];

    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Content',
            'elements' => $elements,
        ]),
    ]);

    $entryType->setFieldLayout($layout);
    EntryTypes::saveEntryType($entryType);

    return $entryType;
}

/**
 * Creates a complex section with native fields including Matrix, Table, Relations, Options and Lightswitch.
 *
 * @return array{section: Section, entryType: EntryType, author: User, seed: Entry}
 */
function make_complex_editorial_fixture(): array
{
    $author = User::find()->one();

    if (!$author instanceof User) {
        $author = new User();
        $author->username = 'complex_author';
        $author->email = 'complex@example.com';
        Elements::saveElement($author);
    }

    $blockType = make_type_with_fields('Text Block', handle: 'textBlock', fields: [
        new PlainText(['name' => 'Block Body', 'handle' => 'blockBody', 'multiline' => true]),
        new Lightswitch(['name' => 'Highlight', 'handle' => 'blockHighlight']),
    ]);

    $blocks = new Matrix(['name' => 'Blocks', 'handle' => 'blocks']);
    $blocks->setEntryTypes([$blockType]);

    $entryType = make_type_with_fields(
        'Rich Article',
        handle: 'richArticle',
        fields: [
            new PlainText(['name' => 'Summary', 'handle' => 'summary']),
            new Lightswitch(['name' => 'Featured', 'handle' => 'featured']),
            new Number(['name' => 'Rating', 'handle' => 'rating']),
            new Dropdown([
                'name' => 'Category',
                'handle' => 'category',
                'options' => [
                    ['label' => 'News', 'value' => 'news'],
                    ['label' => 'Guide', 'value' => 'guide'],
                ],
            ]),
            new Checkboxes([
                'name' => 'Tags',
                'handle' => 'tags',
                'options' => [
                    ['label' => 'Craft', 'value' => 'craft'],
                    ['label' => 'Vue', 'value' => 'vue'],
                ],
            ]),
            new Entries(['name' => 'Related', 'handle' => 'related']),
            new Link(['name' => 'CTA Link', 'handle' => 'ctaLink']),
            new Table([
                'name' => 'Specs',
                'handle' => 'specs',
                'columns' => [
                    'col1' => ['heading' => 'Key', 'handle' => 'key', 'type' => 'singleline'],
                    'col2' => ['heading' => 'Value', 'handle' => 'val', 'type' => 'singleline'],
                ],
            ]),
            $blocks,
        ],
        leading: [new EntryTitleField()],
    );

    $siteSettings = [];

    foreach (Sites::getAllSites() as $site) {
        $siteSettings[$site->id] = new SectionSiteSettings([
            'siteId' => $site->id,
            'enabledByDefault' => true,
            'hasUrls' => false,
        ]);
    }

    $section = new Section([
        'name' => 'Editorial',
        'handle' => 'editorial',
        'type' => SectionType::Channel,
        'propagationMethod' => PropagationMethod::All,
        'siteSettings' => $siteSettings,
    ]);

    $section->setEntryTypes([$entryType]);
    Sections::saveSection($section);

    $seed = new Entry();
    $seed->sectionId = $section->id;
    $seed->typeId = $entryType->id;
    $seed->title = 'Seed Entry';
    $seed->setAuthorId($author->id);
    Elements::saveElement($seed);

    return [
        'section' => $section,
        'entryType' => $entryType,
        'author' => $author,
        'seed' => $seed,
    ];
}

it('describes complex native Craft fields in EditorOptions', function (): void {
    make_complex_editorial_fixture();

    $described = collect(app(EditorOptions::class)->entryTypes())->firstWhere('handle', 'richArticle');
    $byHandle = collect($described['fields'])->keyBy('handle');

    expect($byHandle['summary']['kind'])
        ->toBe('text')
        ->and($byHandle['featured']['kind'])
        ->toBe('lightswitch')
        ->and($byHandle['rating']['kind'])
        ->toBe('number')
        ->and($byHandle['category']['kind'])
        ->toBe('select')
        ->and($byHandle['category']['options'])
        ->toHaveCount(2)
        ->and($byHandle['tags']['kind'])
        ->toBe('multiSelect')
        ->and($byHandle['related']['kind'])
        ->toBe('relation')
        ->and($byHandle['related']['relationType'])
        ->toBe('entries')
        ->and($byHandle['ctaLink']['kind'])
        ->toBe('link')
        ->and($byHandle['specs']['kind'])
        ->toBe('table')
        ->and($byHandle['specs']['columns'])
        ->toHaveCount(2)
        ->and($byHandle['blocks']['kind'])
        ->toBe('matrix')
        ->and($byHandle['blocks']['entryTypes'][0]['handle'])
        ->toBe('textBlock')
        ->and($byHandle['blocks']['entryTypes'][0]['fields'][0]['kind'])
        ->toBe('multiline');
});

it('saves complex native Craft fields including Matrix, Table, Relations, Options and Lightswitch', function (): void {
    [
        'section' => $section,
        'entryType' => $entryType,
        'author' => $author,
        'seed' => $seed,
    ] = make_complex_editorial_fixture();

    $pipeline = Pipeline::query()->create([
        'name' => 'Create complex entry',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'create',
                'type' => 'createEntry',
                'settings' => [
                    'section' => $section->id,
                    'entryType' => $entryType->id,
                    'authorId' => $author->id,
                    'publish' => true,
                    'title' => 'Generated from {{ trigger.type }}',
                    'fields' => [
                        'summary' => 'Hello {{ trigger.type }}',
                        'featured' => true,
                        'rating' => '42',
                        'category' => 'guide',
                        'tags' => ['craft', 'vue'],
                        'related' => (string) $seed->id,
                        'ctaLink' => [
                            'type' => 'url',
                            'value' => 'https://example.com',
                            'label' => 'Visit',
                        ],
                        'specs' => [['key' => 'Mode', 'val' => '{{ trigger.type }}']],
                        'blocks' => [
                            [
                                'type' => 'textBlock',
                                'fields' => [
                                    'blockBody' => 'Paragraph {{ trigger.type }}',
                                    'blockHighlight' => 'true',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);

    expect($run->error)->toBeNull()->and($run->status)->toBe(RunStatus::Succeeded);

    $output = $run->steps()->where('handle', 'create')->firstOrFail()->output;
    $created = Entry::find()->id($output['entryId'])->status(null)->one();

    expect($created)
        ->toBeInstanceOf(Entry::class)
        ->and($created->title)
        ->toBe('Generated from manual')
        ->and($created->getFieldValue('summary'))
        ->toBe('Hello manual')
        ->and($created->getFieldValue('featured'))
        ->toBeTrue()
        ->and((int) $created->getFieldValue('rating'))
        ->toBe(42)
        ->and((string) $created->getFieldValue('category'))
        ->toBe('guide')
        ->and(array_map(static fn($opt) => $opt->value, $created->getFieldValue('tags')->getArrayCopy()))
        ->toBe(['craft', 'vue'])
        ->and($created->getFieldValue('related')->ids())
        ->toBe([$seed->id])
        ->and($created->getFieldValue('ctaLink')?->getUrl())
        ->toBe('https://example.com')
        ->and($created->getFieldValue('specs')[0])
        ->toMatchArray(['key' => 'Mode', 'val' => 'manual'])
        ->and($created->getFieldValue('blocks')->count())
        ->toBe(1)
        ->and($created->getFieldValue('blocks')->one()->getFieldValue('blockBody'))
        ->toBe('Paragraph manual')
        ->and($created->getFieldValue('blocks')->one()->getFieldValue('blockHighlight'))
        ->toBeTrue();
});
