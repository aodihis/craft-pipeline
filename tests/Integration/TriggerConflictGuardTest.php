<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\SavePipelineController;
use aodihis\craftpipeline\Services\EditorOptions;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Steps\CreateEntryStep;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Creates a section with two entry types for trigger-conflict tests.
 *
 * @return array{section: Section, primary: EntryType, secondary: EntryType, siteId: int}
 */
function conflict_section(string $handle): array
{
    $primary = new EntryType(['name' => ucfirst($handle) . ' Primary', 'handle' => $handle . 'Primary']);
    EntryTypes::saveEntryType($primary);

    $secondary = new EntryType(['name' => ucfirst($handle) . ' Secondary', 'handle' => $handle . 'Secondary']);
    EntryTypes::saveEntryType($secondary);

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

    $section->setEntryTypes([$primary, $secondary]);
    Sections::saveSection($section);

    return ['section' => $section, 'primary' => $primary, 'secondary' => $secondary, 'siteId' => $siteId];
}

it('rejects saving a pipeline whose entry write overlaps its own entry trigger', function (): void {
    ['section' => $section, 'primary' => $primary] = conflict_section('selfguard');
    $pipelines = app(Pipelines::class);

    expect(static fn() => $pipelines->save(null, [
        'name' => 'Self create draft',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entrySaved',
                'settings' => ['sections' => [$section->id], 'entryTypes' => [$primary->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'make_copy',
                'type' => 'createEntry',
                'settings' => ['section' => $section->id, 'entryType' => $primary->id, 'publish' => false],
            ],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "make_copy" can trigger this pipeline\'s "entrySaved" trigger.',
        );

    expect(static fn() => $pipelines->save(null, [
        'name' => 'Self create by handle with default type',
        'enabled' => false,
        'triggers' => [
            [
                'type' => 'entryCreated',
                'settings' => ['sections' => [$section->id], 'entryTypes' => [$primary->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'spawn',
                'type' => 'createEntry',
                'settings' => ['section' => $section->handle],
            ],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "spawn" can trigger this pipeline\'s "entryCreated" trigger.',
        );

    expect(static fn() => $pipelines->save(null, [
        'name' => 'Self update trigger entry',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entrySaved',
                'settings' => ['sections' => [$section->id], 'entryTypes' => [$primary->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'enrich',
                'type' => 'updateEntry',
                'settings' => ['title' => 'Updated'],
            ],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "enrich" can trigger this pipeline\'s "entrySaved" trigger.',
        );

    expect(static fn() => $pipelines->save(null, [
        'name' => 'Self disable on removed',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entryRemoved',
                'settings' => ['sections' => [$section->id], 'entryTypes' => [$primary->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'archive',
                'type' => 'updateEntry',
                'settings' => ['section' => $section->handle, 'entryType' => $primary->handle, 'enabled' => false],
            ],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "archive" can trigger this pipeline\'s "entryRemoved" trigger.',
        );
});

it('allows non-overlapping triggers and steps, and allows updating a pipeline in place', function (): void {
    ['section' => $sectionA, 'primary' => $typeA1, 'secondary' => $typeA2, 'siteId' => $siteId] = conflict_section(
        'safeA',
    );

    ['section' => $sectionB, 'primary' => $typeB1] = conflict_section('safeB');
    $pipelines = app(Pipelines::class);

    $differentType = $pipelines->save(null, [
        'name' => 'Different entry type',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entrySaved',
                'settings' => ['sections' => [$sectionA->id], 'entryTypes' => [$typeA1->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'create_other_type',
                'type' => 'createEntry',
                'settings' => ['section' => $sectionA->id, 'entryType' => $typeA2->id],
            ],
        ],
    ]);

    $updated = $pipelines->save($differentType, [
        'name' => 'Different entry type renamed',
        'enabled' => true,
        'triggers' => [
            [
                'id' => $differentType->triggers->first()->id,
                'type' => 'entrySaved',
                'settings' => ['sections' => [$sectionA->id], 'entryTypes' => [$typeA1->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'create_other_type',
                'type' => 'createEntry',
                'settings' => ['section' => $sectionA->id, 'entryType' => $typeA2->id],
            ],
        ],
    ]);

    expect($updated->name)->toBe('Different entry type renamed');

    $updateOnCreated = $pipelines->save(null, [
        'name' => 'Update on created in separate section',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entryCreated',
                'settings' => ['sections' => [$sectionB->id], 'entryTypes' => [$typeB1->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'tag',
                'type' => 'updateEntry',
                'settings' => ['section' => $sectionB->id, 'entryType' => $typeB1->id],
            ],
        ],
    ]);

    expect($updateOnCreated->id)->not->toBeNull();

    $differentSite = $pipelines->save(null, [
        'name' => 'Different site',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entryRemoved',
                'settings' => ['sections' => [$sectionB->id], 'sites' => [$siteId + 99]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'disable_primary',
                'type' => 'updateEntry',
                'settings' => [
                    'section' => $sectionB->id,
                    'entryType' => $typeB1->id,
                    'siteId' => $siteId,
                    'enabled' => false,
                ],
            ],
        ],
    ]);

    expect($differentSite->id)->not->toBeNull();
});

it('rejects cross-pipeline conflicts in both directions and ignores disabled pipelines until enabled', function (): void {
    ['section' => $sectionA, 'primary' => $typeA] = conflict_section('crossA');
    ['section' => $sectionB, 'primary' => $typeB] = conflict_section('crossB');
    $pipelines = app(Pipelines::class);

    $pipelines->save(null, [
        'name' => 'Articles listener',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entrySaved',
                'settings' => ['sections' => [$sectionA->id], 'entryTypes' => [$typeA->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'create_b',
                'type' => 'createEntry',
                'settings' => ['section' => $sectionB->id, 'entryType' => $typeB->id],
            ],
        ],
    ]);

    expect(static fn() => $pipelines->save(null, [
        'name' => 'Writes into A',
        'enabled' => true,
        'triggers' => [['type' => 'manual']],
        'steps' => [
            [
                'handle' => 'save_a',
                'type' => 'updateEntry',
                'settings' => ['section' => $sectionA->id, 'entryType' => $typeA->id],
            ],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "save_a" can trigger pipeline "Articles listener".',
        );

    expect(static fn() => $pipelines->save(null, [
        'name' => 'Listens to B',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entryCreated',
                'settings' => ['sections' => [$sectionB->id]],
            ],
        ],
        'steps' => [],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: trigger "entryCreated" can be triggered by step "create_b" in pipeline "Articles listener".',
        );

    $disabled = $pipelines->save(null, [
        'name' => 'Disabled listener for B',
        'enabled' => false,
        'triggers' => [
            [
                'type' => 'entryCreated',
                'settings' => ['sections' => [$sectionB->id]],
            ],
        ],
        'steps' => [],
    ]);

    expect($disabled->enabled)->toBeFalse();

    expect(static fn() => $pipelines->save($disabled, [
        'name' => 'Disabled listener for B',
        'enabled' => true,
        'triggers' => [
            [
                'id' => $disabled->triggers->first()->id,
                'type' => 'entryCreated',
                'settings' => ['sections' => [$sectionB->id]],
            ],
        ],
        'steps' => [],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: trigger "entryCreated" can be triggered by step "create_b" in pipeline "Articles listener".',
        );
});

it('returns a validation error on steps when SavePipelineController rejects a trigger conflict', function (): void {
    ['section' => $section, 'primary' => $primary] = conflict_section('ctrlguard');

    $request = Request::create('/pipeline', 'POST', [
        'name' => 'Conflicting via HTTP',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entrySaved',
                'settings' => ['sections' => [$section->id], 'entryTypes' => [$primary->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'write_same',
                'type' => 'createEntry',
                'settings' => ['section' => $section->id, 'entryType' => $primary->id],
            ],
        ],
    ]);

    $failed = false;

    try {
        app(SavePipelineController::class)($request, app(Pipelines::class));
    } catch (ValidationException $exception) {
        $failed = true;

        expect($exception->errors())
            ->toHaveKey('steps.0')
            ->and($exception->errors()['steps.0'][0])
            ->toContain('Infinite loop detected: step "write_same" can trigger this pipeline\'s "entrySaved" trigger.');
    }

    expect($failed)->toBeTrue();
});

it('rejects Single sections on entryCreated triggers and createEntry steps', function (): void {
    $type = new EntryType(['name' => 'Homepage', 'handle' => 'homepageSingle']);
    EntryTypes::saveEntryType($type);

    $siteId = Sites::getPrimarySite()->id;

    $single = new Section([
        'name' => 'Homepage',
        'handle' => 'homepageSingle',
        'type' => SectionType::Single,
        'siteSettings' => [
            $siteId => new SectionSiteSettings([
                'siteId' => $siteId,
                'enabledByDefault' => true,
                'hasUrls' => false,
            ]),
        ],
    ]);

    $single->setEntryTypes([$type]);
    Sections::saveSection($single);

    $described = collect(app(EditorOptions::class)->sections())->firstWhere('id', $single->id);

    expect($described['type'])->toBe('single');

    $pipelines = app(Pipelines::class);

    expect(static fn() => $pipelines->save(null, [
        'name' => 'Single created trigger',
        'enabled' => true,
        'triggers' => [
            ['type' => 'entryCreated', 'settings' => ['sections' => [$single->id]]],
        ],
        'steps' => [],
    ]))
        ->toThrow(InvalidArgumentException::class, 'Single section "Homepage" cannot use the "entryCreated" trigger.');

    expect(static fn() => $pipelines->save(null, [
        'name' => 'Single create step',
        'enabled' => true,
        'triggers' => [['type' => 'manual']],
        'steps' => [
            ['handle' => 'make_home', 'type' => 'createEntry', 'settings' => ['section' => $single->id]],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Step "make_home" cannot create an entry in Single section "Homepage".',
        );

    expect(static fn() => app(CreateEntryStep::class)->run(new RunContext(TriggerType::Manual), [
        'section' => $single->id,
        'title' => 'Nope',
    ]))->toThrow(InvalidArgumentException::class, 'Cannot create an entry in a Single section.');

    $allowed = $pipelines->save(null, [
        'name' => 'Single saved trigger',
        'enabled' => true,
        'triggers' => [
            ['type' => 'entrySaved', 'settings' => ['sections' => [$single->id]]],
        ],
        'steps' => [],
    ]);

    expect($allowed->id)->not->toBeNull();
});
