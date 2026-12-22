<?php

declare(strict_types=1);

use CraftCms\Cms\Element\Enums\PropagationMethod;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Field\Contracts\FieldInterface;
use CraftCms\Cms\Field\Lightswitch;
use CraftCms\Cms\Field\PlainText;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\FieldLayoutTab;
use CraftCms\Cms\FieldLayout\LayoutElements\CustomField;
use CraftCms\Cms\FieldLayout\LayoutElements\Entries\EntryTitleField;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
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
 * Creates or reuses a custom field from a schema definition.
 *
 * @param array{name: string, handle: string, type: string} $definition
 */
function ensure_field(array $definition): FieldInterface
{
    $existing = Fields::getFieldByHandle($definition['handle']);

    if ($existing !== null) {
        return $existing;
    }

    $field = match ($definition['type']) {
        'lightswitch' => new Lightswitch(['name' => $definition['name'], 'handle' => $definition['handle']]),
        default => new PlainText(['name' => $definition['name'], 'handle' => $definition['handle']]),
    };

    Fields::saveField($field);

    return $field;
}

/**
 * Creates or updates the default E2E entry type and its field layout.
 *
 * @param array{name: string, handle: string} $definition
 * @param list<FieldInterface> $fields
 */
function ensure_entry_type(array $definition, array $fields): EntryType
{
    $type = EntryTypes::getEntryTypeByHandle($definition['handle']) ?? new EntryType([
        'name' => $definition['name'],
        'handle' => $definition['handle'],
    ]);

    $layout = new FieldLayout(['type' => Entry::class]);
    $elements = [new EntryTitleField()];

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
    EntryTypes::saveEntryType($type);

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
    Sections::saveSection($section);

    return $section;
}

/**
 * Removes the seeded E2E section, entry type, and custom fields.
 *
 * @param array{
 *     section: array{name: string, handle: string},
 *     entryType: array{name: string, handle: string},
 *     fields: list<array{name: string, handle: string, type: string}>,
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

    foreach ($schema['fields'] as $fieldDef) {
        $field = Fields::getFieldByHandle($fieldDef['handle']);

        if ($field !== null) {
            Fields::deleteField($field);
        }
    }
}

$encodedSchema = $argv[1] ?? '';

$cleanup = in_array('--cleanup', $argv, strict: true);

$rawSchema = $encodedSchema !== '' ? base64_decode($encodedSchema, strict: true) : false;

if (!is_string($rawSchema) || $rawSchema === '') {
    $usage = "Usage: php -- <base64Schema> [--cleanup] < setup-craft.php\n";
    fwrite(STDERR, $usage);

    exit(1);
}

/**
 * @var array{
 *     section: array{name: string, handle: string},
 *     entryType: array{name: string, handle: string},
 *     fields: list<array{name: string, handle: string, type: string}>,
 * } $schema
 */
$schema = json_decode($rawSchema, associative: true, flags: JSON_THROW_ON_ERROR);

bootstrap_craft((string) getcwd());

if ($cleanup) {
    cleanup_schema($schema);
    fwrite(STDOUT, "Removed Craft E2E fixtures ({$schema['section']['handle']}).\n");

    exit(0);
}

$fields = array_map(ensure_field(...), $schema['fields']);

$entryType = ensure_entry_type($schema['entryType'], $fields);

$section = ensure_section($schema['section'], $entryType);

fwrite(STDOUT, "Imported Craft E2E fixtures: section={$section->handle}, entryType={$entryType->handle}\n");
