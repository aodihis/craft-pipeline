<?php

declare(strict_types=1);

use aodihis\craftpipeline\Http\Controllers\SavePipelineController;
use aodihis\craftpipeline\Services\EditorOptions;
use aodihis\craftpipeline\Services\Pipelines;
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

it('rejects saving a pipeline whose publishing entry write overlaps its own entry trigger', function (): void {
    ['section' => $section, 'primary' => $primary] = conflict_section('selfguard');
    $pipelines = app(Pipelines::class);

    expect(static fn() => $pipelines->save(null, [
        'name' => 'Self create published',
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
                'settings' => ['section' => $section->id, 'entryType' => $primary->id, 'publish' => true],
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
                'settings' => ['section' => $section->handle, 'publish' => true],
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
                'settings' => ['title' => 'Updated', 'publish' => true],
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
                'settings' => [
                    'section' => $section->handle,
                    'entryType' => $primary->handle,
                    'enabled' => false,
                    'publish' => true,
                ],
            ],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "archive" can trigger this pipeline\'s "entryRemoved" trigger.',
        );
});

it('allows draft-saving self-enrichment and acyclic cross-pipeline publishing', function (): void {
    ['section' => $sectionA, 'primary' => $typeA1] = conflict_section('draftsafe');
    $pipelines = app(Pipelines::class);

    $selfDraft = $pipelines->save(null, [
        'name' => 'Self enrich draft',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entrySaved',
                'settings' => ['sections' => [$sectionA->id], 'entryTypes' => [$typeA1->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'enrich_draft',
                'type' => 'updateEntry',
                'settings' => ['title' => 'Draft update', 'publish' => false],
            ],
        ],
    ]);

    expect($selfDraft->id)->not->toBeNull();

    $manualPublisher = $pipelines->save(null, [
        'name' => 'Manual publisher into A',
        'enabled' => true,
        'triggers' => [['type' => 'manual']],
        'steps' => [
            [
                'handle' => 'publish_a',
                'type' => 'updateEntry',
                'settings' => ['section' => $sectionA->id, 'entryType' => $typeA1->id, 'publish' => true],
            ],
        ],
    ]);

    expect($manualPublisher->id)->not->toBeNull();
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
                'settings' => ['section' => $sectionA->id, 'entryType' => $typeA2->id, 'publish' => true],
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
                'settings' => ['section' => $sectionA->id, 'entryType' => $typeA2->id, 'publish' => true],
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
                'settings' => ['section' => $sectionB->id, 'entryType' => $typeB1->id, 'publish' => true],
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
                    'publish' => true,
                ],
            ],
        ],
    ]);

    expect($differentSite->id)->not->toBeNull();
});

it('rejects 2-node and 3-node publishing cycles across enabled pipelines, while ignoring disabled ones until enabled', function (): void {
    ['section' => $sectionA, 'primary' => $typeA] = conflict_section('crossA');
    ['section' => $sectionB, 'primary' => $typeB] = conflict_section('crossB');
    ['section' => $sectionC, 'primary' => $typeC] = conflict_section('crossC');
    $pipelines = app(Pipelines::class);

    $pipelines->save(null, [
        'name' => 'A to B',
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
                'settings' => ['section' => $sectionB->id, 'entryType' => $typeB->id, 'publish' => true],
            ],
        ],
    ]);

    $acyclicListener = $pipelines->save(null, [
        'name' => 'B notifier only',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entryCreated',
                'settings' => ['sections' => [$sectionB->id]],
            ],
        ],
        'steps' => [],
    ]);

    expect($acyclicListener->id)->not->toBeNull();

    expect(static fn() => $pipelines->save(null, [
        'name' => 'B back to A',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entryCreated',
                'settings' => ['sections' => [$sectionB->id], 'entryTypes' => [$typeB->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'save_a',
                'type' => 'updateEntry',
                'settings' => ['section' => $sectionA->id, 'entryType' => $typeA->id, 'publish' => true],
            ],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "save_a" creates a loop with pipeline "A to B".',
        );

    $pipelines->save(null, [
        'name' => 'B to C',
        'enabled' => true,
        'triggers' => [
            [
                'type' => 'entryCreated',
                'settings' => ['sections' => [$sectionB->id], 'entryTypes' => [$typeB->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'create_c',
                'type' => 'createEntry',
                'settings' => ['section' => $sectionC->id, 'entryType' => $typeC->id, 'publish' => true],
            ],
        ],
    ]);

    $disabledCycle = $pipelines->save(null, [
        'name' => 'C back to A',
        'enabled' => false,
        'triggers' => [
            [
                'type' => 'entryCreated',
                'settings' => ['sections' => [$sectionC->id], 'entryTypes' => [$typeC->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'update_a',
                'type' => 'updateEntry',
                'settings' => ['section' => $sectionA->id, 'entryType' => $typeA->id, 'publish' => true],
            ],
        ],
    ]);

    expect($disabledCycle->enabled)->toBeFalse();

    expect(static fn() => $pipelines->save($disabledCycle, [
        'name' => 'C back to A',
        'enabled' => true,
        'triggers' => [
            [
                'id' => $disabledCycle->triggers->first()->id,
                'type' => 'entryCreated',
                'settings' => ['sections' => [$sectionC->id], 'entryTypes' => [$typeC->id]],
            ],
        ],
        'steps' => [
            [
                'handle' => 'update_a',
                'type' => 'updateEntry',
                'settings' => ['section' => $sectionA->id, 'entryType' => $typeA->id, 'publish' => true],
            ],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "update_a" creates a loop through pipelines "A to B" → "B to C".',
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
                'settings' => ['section' => $section->id, 'entryType' => $primary->id, 'publish' => true],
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

it('rejects self-loops and cross-pipeline cycles between userSaved and updateUser while allowing userCreated updates', function (): void {
    ['section' => $section, 'primary' => $primary] = conflict_section('usercycle');
    $pipelines = app(Pipelines::class);

    expect(static fn() => $pipelines->save(null, [
        'name' => 'Self user update loop',
        'enabled' => true,
        'triggers' => [['type' => 'userSaved']],
        'steps' => [
            ['handle' => 'edit_user', 'type' => 'updateUser', 'settings' => ['fullName' => 'Loop']],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "edit_user" can trigger this pipeline\'s "userSaved" trigger.',
        );

    $allowedCreated = $pipelines->save(null, [
        'name' => 'Enrich newly created user',
        'enabled' => true,
        'triggers' => [['type' => 'userCreated']],
        'steps' => [
            ['handle' => 'enrich_user', 'type' => 'updateUser', 'settings' => ['fullName' => 'New Member']],
        ],
    ]);

    expect($allowedCreated->id)->not->toBeNull();

    $pipelines->save(null, [
        'name' => 'Entry triggers user update',
        'enabled' => true,
        'triggers' => [
            ['type' => 'entrySaved', 'settings' => ['sections' => [$section->id], 'entryTypes' => [$primary->id]]],
        ],
        'steps' => [
            ['handle' => 'sync_user', 'type' => 'updateUser', 'settings' => ['fullName' => 'Synced']],
        ],
    ]);

    expect(static fn() => $pipelines->save(null, [
        'name' => 'User triggers entry publish back',
        'enabled' => true,
        'triggers' => [['type' => 'userSaved']],
        'steps' => [
            [
                'handle' => 'sync_entry',
                'type' => 'updateEntry',
                'settings' => ['section' => $section->id, 'entryType' => $primary->id, 'publish' => true],
            ],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "sync_entry" creates a loop with pipeline "Entry triggers user update".',
        );
});

it('rejects self-calls and multi-hop runPipeline cycles across enabled pipelines', function (): void {
    $pipelines = app(Pipelines::class);

    $self = $pipelines->save(null, [
        'name' => 'Self Caller',
        'enabled' => false,
        'triggers' => [['type' => 'manual']],
        'steps' => [],
    ]);

    expect(static fn() => $pipelines->save($self, [
        'name' => 'Self Caller',
        'enabled' => false,
        'triggers' => [['id' => $self->triggers->first()->id, 'type' => 'manual']],
        'steps' => [['handle' => 'call_self', 'type' => 'runPipeline', 'settings' => ['pipeline' => $self->id]]],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "call_self" cannot call its own pipeline.',
        );

    expect(static fn() => $pipelines->save($self, [
        'name' => 'Self Caller',
        'enabled' => false,
        'triggers' => [['id' => $self->triggers->first()->id, 'type' => 'manual']],
        'steps' => [['handle' => 'call_self_uid', 'type' => 'runPipeline', 'settings' => ['pipeline' => $self->uid]]],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "call_self_uid" cannot call its own pipeline.',
        );

    $pipeA = $pipelines->save(null, [
        'name' => 'Sub A',
        'enabled' => true,
        'triggers' => [['type' => 'manual']],
        'steps' => [],
    ]);

    $pipeB = $pipelines->save(null, [
        'name' => 'Sub B',
        'enabled' => true,
        'triggers' => [['type' => 'manual']],
        'steps' => [['handle' => 'call_a', 'type' => 'runPipeline', 'settings' => ['pipeline' => $pipeA->id]]],
    ]);

    expect(static fn() => $pipelines->save($pipeA, [
        'name' => 'Sub A',
        'enabled' => true,
        'triggers' => [['id' => $pipeA->triggers->first()->id, 'type' => 'manual']],
        'steps' => [['handle' => 'call_b', 'type' => 'runPipeline', 'settings' => ['pipeline' => $pipeB->uid]]],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "call_b" creates a loop with pipeline "Sub B".',
        );

    $pipeC = $pipelines->save(null, [
        'name' => 'Sub C',
        'enabled' => true,
        'triggers' => [['type' => 'manual']],
        'steps' => [['handle' => 'call_b', 'type' => 'runPipeline', 'settings' => ['pipeline' => $pipeB->id]]],
    ]);

    expect(static fn() => $pipelines->save($pipeA, [
        'name' => 'Sub A',
        'enabled' => true,
        'triggers' => [['id' => $pipeA->triggers->first()->id, 'type' => 'manual']],
        'steps' => [['handle' => 'call_c', 'type' => 'runPipeline', 'settings' => ['pipeline' => $pipeC->id]]],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "call_c" creates a loop through pipelines "Sub C" → "Sub B".',
        );
});

it('rejects hybrid entry-write + runPipeline cycles while allowing dynamic Twig targets', function (): void {
    ['section' => $section, 'primary' => $primary] = conflict_section('hybridsub');
    $pipelines = app(Pipelines::class);

    $publisher = $pipelines->save(null, [
        'name' => 'Manual Publisher',
        'enabled' => true,
        'triggers' => [['type' => 'manual']],
        'steps' => [
            [
                'handle' => 'publish_item',
                'type' => 'updateEntry',
                'settings' => ['section' => $section->id, 'entryType' => $primary->id, 'publish' => true],
            ],
        ],
    ]);

    expect(static fn() => $pipelines->save(null, [
        'name' => 'Entry Listener Calling Publisher',
        'enabled' => true,
        'triggers' => [
            ['type' => 'entrySaved', 'settings' => ['sections' => [$section->id], 'entryTypes' => [$primary->id]]],
        ],
        'steps' => [
            ['handle' => 'invoke_pub', 'type' => 'runPipeline', 'settings' => ['pipeline' => $publisher->id]],
        ],
    ]))
        ->toThrow(
            InvalidArgumentException::class,
            'Infinite loop detected: step "invoke_pub" creates a loop with pipeline "Manual Publisher".',
        );

    $dynamicCaller = $pipelines->save(null, [
        'name' => 'Dynamic Caller',
        'enabled' => true,
        'triggers' => [['type' => 'manual']],
        'steps' => [
            ['handle' => 'call_dyn', 'type' => 'runPipeline', 'settings' => ['pipeline' => '{{ manual.data.id }}']],
        ],
    ]);

    expect($dynamicCaller->id)->not->toBeNull();
});
