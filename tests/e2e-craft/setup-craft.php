<?php

declare(strict_types=1);

use CraftCms\Cms\Asset\Data\Volume;
use CraftCms\Cms\Asset\Volumes;
use CraftCms\Cms\Element\Enums\PropagationMethod;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Field\Checkboxes;
use CraftCms\Cms\Field\Color;
use CraftCms\Cms\Field\Contracts\FieldInterface;
use CraftCms\Cms\Field\Date;
use CraftCms\Cms\Field\Dropdown;
use CraftCms\Cms\Field\Entries;
use CraftCms\Cms\Field\Json;
use CraftCms\Cms\Field\Lightswitch;
use CraftCms\Cms\Field\Link;
use CraftCms\Cms\Field\Matrix;
use CraftCms\Cms\Field\Number;
use CraftCms\Cms\Field\PlainText;
use CraftCms\Cms\Field\Table;
use CraftCms\Cms\Field\Time;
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
use Illuminate\Contracts\Console\Kernel;

/**
 * Bootstraps a local Craft CMS 6 project from its directory path.
 */
function bootstrap_craft(string $craftDir): void
{
    $trimmedDir = rtrim($craftDir, characters: '/\\');
    $autoload = $trimmedDir . '/vendor/autoload.php';
    $bootstrap = $trimmedDir . '/bootstrap/app.php';

    if (!is_file($autoload) || !is_file($bootstrap)) {
        fwrite(STDERR, "Craft 6 project not found at: {$craftDir}\n");

        exit(1);
    }

    require_once $autoload;

    $app = require $bootstrap;
    $app->make(Kernel::class)->bootstrap();
}

/**
 * Resolves the installed CKEditor field class, or null when unavailable.
 *
 * @return class-string<FieldInterface>|null
 */
function ckeditor_field_class(): ?string
{
    foreach (['CraftCms\\Ckeditor\\Field', 'craft\\ckeditor\\Field'] as $class) {
        if (class_exists($class)) {
            /** @var class-string<FieldInterface> $class */
            return $class;
        }
    }

    return null;
}

/**
 * Instantiates a Craft field from a schema definition.
 *
 * @param array<string, mixed> $definition
 */
function build_field(array $definition): FieldInterface
{
    $base = ['name' => $definition['name'], 'handle' => $definition['handle']];

    return match ($definition['type']) {
        'multiline' => new PlainText([...$base, 'multiline' => true]),
        'lightswitch' => new Lightswitch($base),
        'number' => new Number($base),
        'date' => new Date($base),
        'time' => new Time($base),
        'color' => new Color([...$base, 'allowCustomColors' => true]),
        'dropdown' => new Dropdown([...$base, 'options' => $definition['options'] ?? []]),
        'checkboxes' => new Checkboxes([...$base, 'options' => $definition['options'] ?? []]),
        'entries' => new Entries($base),
        'link' => new Link($base),
        'table' => new Table([...$base, 'columns' => $definition['columns'] ?? []]),
        'json' => new Json($base),
        'matrix' => build_matrix_field($definition),
        'ckeditor' => build_ckeditor_field($base),
        default => new PlainText($base),
    };
}

/**
 * Builds a CKEditor field when the plugin is installed.
 *
 * @param array{name: string, handle: string} $base
 */
function build_ckeditor_field(array $base): FieldInterface
{
    $class = ckeditor_field_class();

    if ($class === null) {
        $message = "CRAFT_E2E_CKEDITOR is enabled, but craftcms/ckeditor is not installed in this Craft site.\n";
        fwrite(STDERR, $message);

        exit(1);
    }

    return new $class($base);
}

/**
 * Builds a Matrix field with its nested block entry type.
 *
 * @param array<string, mixed> $definition
 */
function build_matrix_field(array $definition): Matrix
{
    /** @var array{name: string, handle: string, fields: list<array<string, mixed>>} $blockDef */
    $blockDef = $definition['blockType'];

    $blockFields = array_map(ensure_field(...), $blockDef['fields']);

    $blockType = ensure_entry_type($blockDef, $blockFields);
    $matrix = new Matrix(['name' => $definition['name'], 'handle' => $definition['handle']]);
    $matrix->setEntryTypes([$blockType]);

    return $matrix;
}

/**
 * Creates or reuses a custom field from a schema definition.
 *
 * @param array<string, mixed> $definition
 */
function ensure_field(array $definition): FieldInterface
{
    $existing = Fields::getFieldByHandle((string) $definition['handle']);

    if ($existing !== null) {
        return $existing;
    }

    $field = build_field($definition);

    if (!Fields::saveField($field)) {
        fwrite(STDERR, "Failed to save field {$definition['handle']}.\n");

        exit(1);
    }

    return $field;
}

/**
 * Creates or updates an entry type and its field layout.
 *
 * @param array{name: string, handle: string} $definition
 * @param list<FieldInterface> $fields
 * @param list<EntryTitleField> $leading
 */
function ensure_entry_type(array $definition, array $fields, array $leading = []): EntryType
{
    $type = EntryTypes::getEntryTypeByHandle($definition['handle']) ?? new EntryType([
        'name' => $definition['name'],
        'handle' => $definition['handle'],
        'hasTitleField' => $leading !== [],
    ]);

    $layout = new FieldLayout(['type' => Entry::class]);
    $elements = $leading;

    foreach ($fields as $field) {
        $elements[] = new CustomField($field);
    }

    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Content',
            'elements' => $elements,
        ]),
    ]);

    $type->setFieldLayout($layout);

    if (!EntryTypes::saveEntryType($type)) {
        fwrite(STDERR, "Failed to save entry type {$definition['handle']}.\n");

        exit(1);
    }

    return $type;
}

/**
 * Creates or updates the default E2E channel section.
 *
 * @param array{name: string, handle: string} $definition
 */
function ensure_section(array $definition, EntryType $type): Section
{
    $section = Sections::getSectionByHandle($definition['handle']);

    if ($section !== null) {
        $section->setEntryTypes([$type]);
        Sections::saveSection($section);

        return $section;
    }

    $siteSettings = [];

    foreach (Sites::getAllSites() as $site) {
        $siteSettings[$site->id] = new SectionSiteSettings([
            'siteId' => $site->id,
            'enabledByDefault' => true,
            'hasUrls' => false,
        ]);
    }

    $section = new Section([
        'name' => $definition['name'],
        'handle' => $definition['handle'],
        'type' => SectionType::Channel,
        'propagationMethod' => PropagationMethod::All,
        'siteSettings' => $siteSettings,
    ]);

    $section->setEntryTypes([$type]);

    if (!Sections::saveSection($section)) {
        fwrite(STDERR, "Failed to save section {$definition['handle']}.\n");

        exit(1);
    }

    return $section;
}

/**
 * Ensures at least one live entry exists in the E2E section for find and update steps.
 */
function ensure_seed_entry(Section $section, EntryType $type): void
{
    $existing = Entry::find()->sectionId($section->id)->status(null)->one();

    if ($existing instanceof Entry) {
        return;
    }

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = 'Pipeline E2E Seed';

    if (!Elements::saveElement($entry)) {
        fwrite(STDERR, "Failed to save seed entry in {$section->handle}.\n");

        exit(1);
    }
}

/**
 * Creates or reuses the default E2E asset volume for AI image steps.
 *
 * @param array{name: string, handle: string, disk?: string, subpath?: string} $definition
 */
function ensure_volume(array $definition): Volume
{
    $volumes = app(Volumes::class);
    $existing = $volumes->getVolumeByHandle($definition['handle']);

    if ($existing !== null) {
        return $existing;
    }

    $volume = new Volume([
        'name' => $definition['name'],
        'handle' => $definition['handle'],
        'disk' => $definition['disk'] ?? 'local',
        'subpath' => $definition['subpath'] ?? 'pipeline-e2e',
        'hasUrls' => false,
    ]);

    if (!$volumes->saveVolume($volume)) {
        fwrite(STDERR, "Failed to save volume {$definition['handle']}.\n");

        exit(1);
    }

    return $volume;
}

/**
 * Removes the seeded E2E section, entry types, custom fields, and asset volume.
 *
 * @param array{
 *     section: array{name: string, handle: string},
 *     entryType: array{name: string, handle: string},
 *     volume?: array{name: string, handle: string, disk?: string, subpath?: string},
 *     fields: list<array<string, mixed>>,
 * } $schema
 */
function cleanup_schema(array $schema): void
{
    $section = Sections::getSectionByHandle($schema['section']['handle']);

    if ($section !== null) {
        Sections::deleteSection($section);
    }

    $entryType = EntryTypes::getEntryTypeByHandle($schema['entryType']['handle']);

    if ($entryType !== null) {
        EntryTypes::deleteEntryType($entryType);
    }

    if (is_array($schema['volume'] ?? null)) {
        $volumes = app(Volumes::class);
        $volume = $volumes->getVolumeByHandle($schema['volume']['handle']);

        if ($volume !== null) {
            $volumes->deleteVolume($volume);
        }
    }

    $nestedHandles = [];

    foreach ($schema['fields'] as $fieldDef) {
        $field = Fields::getFieldByHandle((string) $fieldDef['handle']);

        if ($field !== null) {
            Fields::deleteField($field);
        }

        if (is_array($fieldDef['blockType'] ?? null)) {
            $blockType = EntryTypes::getEntryTypeByHandle((string) $fieldDef['blockType']['handle']);

            if ($blockType !== null) {
                EntryTypes::deleteEntryType($blockType);
            }

            foreach ($fieldDef['blockType']['fields'] ?? [] as $nested) {
                $nestedHandles[] = (string) $nested['handle'];
            }
        }
    }

    foreach ($nestedHandles as $handle) {
        $field = Fields::getFieldByHandle($handle);

        if ($field !== null) {
            Fields::deleteField($field);
        }
    }
}

$encodedSchema = $argv[1] ?? '';

$cleanup = in_array('--cleanup', $argv, strict: true);

$withCkeditor = in_array('--ckeditor', $argv, strict: true);

$rawSchema = $encodedSchema !== '' ? base64_decode($encodedSchema, strict: true) : false;

if (!is_string($rawSchema) || $rawSchema === '') {
    $usage = "Usage: php -- <base64Schema> [--ckeditor] [--cleanup] < setup-craft.php\n";
    fwrite(STDERR, $usage);

    exit(1);
}

/**
 * @var array{
 *     section: array{name: string, handle: string},
 *     entryType: array{name: string, handle: string},
 *     fields: list<array<string, mixed>>,
 * } $schema
 */
$schema = json_decode($rawSchema, associative: true, flags: JSON_THROW_ON_ERROR);

bootstrap_craft((string) getcwd());

if ($cleanup) {
    cleanup_schema($schema);
    fwrite(STDOUT, "Removed Craft E2E fixtures ({$schema['section']['handle']}).\n");

    exit(0);
}

$fields = [];

foreach ($schema['fields'] as $fieldDef) {
    if ($fieldDef['type'] === 'ckeditor' && !$withCkeditor) {
        continue;
    }

    $fields[] = ensure_field($fieldDef);
}

$entryType = ensure_entry_type($schema['entryType'], $fields, [new EntryTitleField()]);

$section = ensure_section($schema['section'], $entryType);

$volumeHandle = 'none';

if (is_array($schema['volume'] ?? null)) {
    $volumeHandle = ensure_volume($schema['volume'])->handle ?? 'none';
}

ensure_seed_entry($section, $entryType);

$fieldCount = count($fields);

fwrite(
    STDOUT,
    "Imported Craft E2E fixtures: section={$section->handle}, entryType={$entryType->handle}, volume={$volumeHandle}, fields={$fieldCount}\n",
);
