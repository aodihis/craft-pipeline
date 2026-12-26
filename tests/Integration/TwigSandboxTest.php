<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Element\Enums\PropagationMethod;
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
use Twig\Error\SyntaxError;
use Twig\Sandbox\SecurityError;

function create_sandbox_test_entry(string $title = 'Sandbox Target'): Entry
{
    $site = Sites::getPrimarySite();
    $layout = new FieldLayout(['type' => Entry::class]);
    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Content',
            'elements' => [new EntryTitleField()],
        ]),
    ]);

    $entryType = new EntryType();
    $entryType->name = 'Sandbox Note';
    $entryType->handle = 'sandboxNote_' . uniqid();
    $entryType->setFieldLayout($layout);
    EntryTypes::saveEntryType($entryType);

    $section = new Section();
    $section->name = 'Sandbox Notes';
    $section->handle = 'sandboxNotes_' . uniqid();
    $section->type = SectionType::Channel;
    $section->propagationMethod = PropagationMethod::All;
    $section->setEntryTypes([$entryType]);
    $section->setSiteSettings([
        $site->id => new SectionSiteSettings([
            'siteId' => $site->id,
            'enabledByDefault' => true,
            'hasUrls' => false,
        ]),
    ]);
    Sections::saveSection($section);

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $entryType->id;
    $entry->siteId = $site->id;
    $entry->title = $title;
    Elements::saveElement($entry);

    return $entry;
}

it('blocks saving or deleting elements in the default Twig sandbox', function (string $template): void {
    $entry = create_sandbox_test_entry();
    $context = new RunContext(TriggerType::Manual, entryId: $entry->id, entry: $entry);

    expect(static fn() => app(Twig::class)->render($template, $context))->toThrow(SecurityError::class);

    expect(Entry::find()->id($entry->id)->one())->not->toBeNull();
})->with([
    'manual.data.entry.delete()' => '{{ manual.data.entry.delete() }}',
    'manual.data.entry.setFieldValue()' => '{{ manual.data.entry.setFieldValue("title", "Hacked") }}',
    'craft.elements.saveElement()' => '{{ craft.elements.saveElement(manual.data.entry) }}',
    'craft.elements.deleteElement()' => '{{ craft.elements.deleteElement(manual.data.entry) }}',
]);

it('blocks reading environment variables and Craft config in the default Twig sandbox', function (
    string $template,
): void {
    $_ENV['PIPELINE_SANDBOX_ENV_TEST'] = 'sandbox-probe-value';
    putenv('PIPELINE_SANDBOX_ENV_TEST=sandbox-probe-value');

    $context = new RunContext(TriggerType::Manual);

    try {
        expect(static fn() => app(Twig::class)->render($template, $context))->toThrow(SecurityError::class);
    } finally {
        unset($_ENV['PIPELINE_SANDBOX_ENV_TEST']);
        putenv('PIPELINE_SANDBOX_ENV_TEST');
    }
})->with([
    'getenv()' => '{{ getenv("PIPELINE_SANDBOX_ENV_TEST") }}',
    'parseEnv()' => '{{ parseEnv("$PIPELINE_SANDBOX_ENV_TEST") }}',
    'craft.app.config.general' => '{{ craft.app.config.general.securityKey }}',
    'constant()' => '{{ constant("PHP_VERSION") }}',
]);

it('blocks querying the database in the default Twig sandbox', function (string $template): void {
    $context = new RunContext(TriggerType::Manual);

    expect(static fn() => app(Twig::class)->render($template, $context))->toThrow(SecurityError::class);
})->with([
    'craft.entries()' => '{{ craft.entries().all()|length }}',
    'craft.users()' => '{{ craft.users().all()|length }}',
    'craft.db' => '{{ craft.db.createCommand("SELECT 1").queryScalar() }}',
    'craft.query()' => '{{ craft.query().select("1").scalar() }}',
]);

it('blocks unsafe Twig tags and system functions in the default Twig sandbox', function (
    string $template,
    string $exceptionClass,
): void {
    $context = new RunContext(TriggerType::Manual);

    expect(static fn() => app(Twig::class)->render($template, $context))->toThrow($exceptionClass);
})->with([
    'include tag' => ['{% include "index" %}', SecurityError::class],
    'source function' => ['{{ source("index") }}', SecurityError::class],
    'system function' => ['{{ system("echo pwned") }}', SyntaxError::class],
]);

it('never re-renders entry content or previous step output as Twig', function (): void {
    $payload = '{{ 1 + 1 }} {% if true %}injected{% endif %}';
    $entry = create_sandbox_test_entry($payload);
    $context = new RunContext(TriggerType::Manual, entryId: $entry->id, entry: $entry);
    $context->setOutput('agent', ['text' => $payload]);

    $twig = app(Twig::class);

    expect($twig->render('{{ manual.data.entry.title }}', $context))
        ->toBe($payload)
        ->and($twig->render('{{ agent.data.text|raw }}', $context))
        ->toBe($payload);
});
