<?php

declare(strict_types=1);

use aodihis\craftpipeline\Http\Controllers\DuplicatePipelineController;
use aodihis\craftpipeline\Http\Controllers\ExportPipelineController;
use aodihis\craftpipeline\Http\Controllers\ImportPipelineController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\PipelinePortability;
use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Asset\Data\Volume;
use CraftCms\Cms\Asset\Volumes;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Facades\UserGroups;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\User\Data\UserGroup;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Creates a section, entry type, volume, author and sample pipeline for portability tests.
 *
 * @return array{section: Section, entryType: EntryType, siteId: int, siteHandle: string, volume: Volume, pipeline: Pipeline}
 */
function portability_fixture(string $suffix): array
{
    $entryType = new EntryType(['name' => 'Port Article ' . $suffix, 'handle' => 'portArticle' . $suffix]);
    EntryTypes::saveEntryType($entryType);

    $site = Sites::getPrimarySite();

    $section = new Section([
        'name' => 'Port News ' . $suffix,
        'handle' => 'portNews' . $suffix,
        'type' => SectionType::Channel,
        'siteSettings' => [
            $site->id => new SectionSiteSettings([
                'siteId' => $site->id,
                'enabledByDefault' => true,
                'hasUrls' => false,
            ]),
        ],
    ]);

    $section->setEntryTypes([$entryType]);
    Sections::saveSection($section);

    $disk = 'port-disk-' . $suffix;

    config()->set("filesystems.disks.{$disk}", [
        'driver' => 'local',
        'root' => storage_path("framework/testing/disks/{$disk}"),
    ]);

    Storage::fake($disk);

    $volume = new Volume([
        'name' => 'Port Assets ' . $suffix,
        'handle' => 'portAssets' . $suffix,
        'disk' => $disk,
        'hasUrls' => false,
    ]);

    app(Volumes::class)->saveVolume($volume);

    $author = User::find()->status(null)->one();
    $envRef = '$HOOK_TOKEN';

    $pipeline = app(Pipelines::class)->save(null, [
        'name' => 'News Digest',
        'enabled' => true,
        'triggers' => [[
            'handle' => 'news_saved',
            'type' => 'entrySaved',
            'settings' => [
                'sections' => [$section->id],
                'entryTypes' => [$entryType->id],
                'sites' => [$site->id],
            ],
        ]],
        'steps' => [
            [
                'handle' => 'draft_copy',
                'type' => 'createEntry',
                'settings' => [
                    'section' => $section->id,
                    'entryType' => $entryType->id,
                    'siteId' => $site->id,
                    'authorId' => $author?->id,
                    'publish' => false,
                ],
            ],
            [
                'handle' => 'make_image',
                'type' => 'aiImage',
                'settings' => ['prompt' => 'Hero image', 'volume' => $volume->id],
            ],
            [
                'handle' => 'notify',
                'type' => 'httpRequest',
                'settings' => [
                    'method' => 'POST',
                    'url' => 'https://example.com/hook',
                    'auth' => ['type' => 'bearer', 'token' => $envRef],
                    'headers' => [['name' => 'X-Secret', 'value' => 'raw-secret']],
                ],
            ],
        ],
    ]);

    return (
        compact('section', 'entryType', 'volume', 'pipeline')
        + [
            'siteId' => $site->id,
            'siteHandle' => $site->handle,
        ]
    );
}

it('exports a pipeline with portable handles and redacts literal HTTP secrets', function (): void {
    ['siteHandle' => $siteHandle, 'pipeline' => $source] = portability_fixture('Exp');

    $response = app(ExportPipelineController::class)(
        app(Pipelines::class),
        app(PipelinePortability::class),
        $source->id,
    );

    $exported = json_decode((string) $response->getContent(), associative: true);

    expect($response->headers->get('Content-Disposition'))
        ->toBe('attachment; filename="news-digest.pipeline.json"')
        ->and($exported['format'])
        ->toBe('craft-pipeline')
        ->and($exported['version'])
        ->toBe(Pipeline::SCHEMA_VERSION)
        ->and($exported['pipeline']['triggers'][0]['settings'])
        ->toBe([
            'sections' => ['portNewsExp'],
            'entryTypes' => ['portArticleExp'],
            'sites' => [$siteHandle],
        ])
        ->and($exported['pipeline']['steps'][0]['settings'])
        ->toMatchArray([
            'section' => 'portNewsExp',
            'entryType' => 'portArticleExp',
            'site' => $siteHandle,
        ])
        ->not
        ->toHaveKey('siteId')
        ->and($exported['pipeline']['steps'][1]['settings']['volume'])
        ->toBe('portAssetsExp')
        ->and($exported['pipeline']['steps'][2]['settings']['auth']['token'])
        ->toBe('$HOOK_TOKEN')
        ->and($exported['pipeline']['steps'][2]['settings']['headers'][0]['value'])
        ->toBe('[redacted]');
});

it('imports an exported JSON file as a disabled pipeline with local Craft IDs', function (): void {
    [
        'section' => $section,
        'entryType' => $entryType,
        'siteId' => $siteId,
        'pipeline' => $source,
    ] = portability_fixture('Imp');

    $portability = app(PipelinePortability::class);
    $json = json_encode($portability->export($source), flags: JSON_THROW_ON_ERROR);
    $upload = UploadedFile::fake()->createWithContent('news-digest.pipeline.json', $json);
    $request = Request::create('/pipeline/import', 'POST', files: ['file' => $upload]);

    $response = app(ImportPipelineController::class)($request, $portability);
    $imported = Pipeline::query()->with('triggers')->orderByDesc('id')->firstOrFail();

    expect($imported->id)
        ->not->toBe($source->id)->and($response->getTargetUrl())->toBe(Url::cpUrl('pipeline/'
        . $imported->id))->and($imported->enabled)->toBeFalse()->and($imported->triggers[0]->settings)->toBe([
            'sections' => [$section->id],
            'entryTypes' => [$entryType->id],
            'sites' => [$siteId],
        ])->and($imported->steps[0]['settings'])->toMatchArray([
            'section' => $section->id,
            'entryType' => $entryType->id,
            'siteId' => $siteId,
        ])
        ->not->toHaveKey('site')->and($imported->steps[1]['settings']['volume'])->toBe('portAssetsImp');
});

it('rejects invalid import payloads and unknown Craft references', function (
    string $rawJson,
    string $expectedError,
): void {
    $request = Request::create(
        '/pipeline/import',
        'POST',
        ['json' => $rawJson],
        server: ['HTTP_ACCEPT' => 'application/json'],
    );

    $response = app(ImportPipelineController::class)($request, app(PipelinePortability::class));

    expect($response->getStatusCode())
        ->toBe(422)
        ->and(json_decode((string) $response->getContent(), associative: true)['error'])
        ->toContain($expectedError);
})->with([
    'empty payload' => ['', 'Choose a pipeline JSON file'],
    'invalid json' => ['{not-json', 'not valid JSON'],
    'wrong format' => [
        json_encode(['format' => 'other', 'version' => 1, 'pipeline' => []]),
        'Unsupported pipeline export format',
    ],
    'wrong version' => [
        json_encode(['format' => 'craft-pipeline', 'version' => 99, 'pipeline' => []]),
        'Unsupported pipeline export version',
    ],
    'missing pipeline keys' => [
        json_encode(['format' => 'craft-pipeline', 'version' => 1, 'pipeline' => ['name' => 'X']]),
        'missing required pipeline fields',
    ],
    'unknown step type' => [
        json_encode([
            'format' => 'craft-pipeline',
            'version' => 1,
            'pipeline' => [
                'name' => 'Bad Step',
                'triggers' => [['type' => 'manual']],
                'steps' => [['handle' => 'x', 'type' => 'noSuchStep', 'settings' => []]],
            ],
        ]),
        'Unknown step type',
    ],
    'unknown section handle' => [
        json_encode([
            'format' => 'craft-pipeline',
            'version' => 1,
            'pipeline' => [
                'name' => 'Bad Section',
                'triggers' => [['type' => 'entrySaved', 'settings' => ['sections' => ['missingSection']]]],
                'steps' => [],
            ],
        ]),
        'Unknown section reference',
    ],
    'unknown volume handle' => [
        json_encode([
            'format' => 'craft-pipeline',
            'version' => 1,
            'pipeline' => [
                'name' => 'Bad Volume',
                'triggers' => [['type' => 'manual']],
                'steps' => [['handle' => 'img', 'type' => 'aiImage', 'settings' => ['volume' => 'noVol']]],
            ],
        ]),
        'Unknown volume reference',
    ],
]);

it('duplicates a pipeline as a disabled copy with new trigger rows and 404s on missing IDs', function (): void {
    $pipelines = app(Pipelines::class);
    $portability = app(PipelinePortability::class);

    $original = $pipelines->save(null, [
        'name' => 'Weekly Sync',
        'enabled' => true,
        'triggers' => [['handle' => 'manual_run', 'type' => 'manual', 'settings' => []]],
        'steps' => [['handle' => 'prep', 'type' => 'transform', 'settings' => ['value' => 'hi']]],
    ]);

    $response = app(DuplicatePipelineController::class)($pipelines, $portability, $original->id);
    $copy = Pipeline::query()->with('triggers')->orderByDesc('id')->firstOrFail();

    expect($copy->id)
        ->not->toBe($original->id)->and($response->getTargetUrl())->toBe(Url::cpUrl('pipeline/'
        . $copy->id))->and($copy->name)->toBe(
            'Weekly Sync (copy)',
        )->and($copy->enabled)->toBeFalse()->and($copy->triggers)->toHaveCount(1)->and($copy->triggers[0]->id)
        ->not->toBe($original->triggers[0]->id)->and($copy->triggers[0]->handle)->toBe(
            'manual_run',
        )->and($copy->steps)->toBe($original->steps);

    expect(static fn() => app(DuplicatePipelineController::class)($pipelines, $portability, id: 999_999))
        ->toThrow(NotFoundHttpException::class);

    expect(static fn() => app(ExportPipelineController::class)($pipelines, $portability, id: 999_999))
        ->toThrow(NotFoundHttpException::class);
});

it('exports and imports user group references for userSaved triggers and findUsers/updateUser steps', function (): void {
    Edition::set(Edition::Pro);

    $group = new UserGroup(['name' => 'Port Members', 'handle' => 'portMembers']);
    expect(UserGroups::saveGroup($group))->toBeTrue();

    $pipelines = app(Pipelines::class);
    $portability = app(PipelinePortability::class);

    $source = $pipelines->save(null, [
        'name' => 'User Group Portability',
        'enabled' => false,
        'triggers' => [
            ['handle' => 'user_saved', 'type' => 'userSaved', 'settings' => ['groups' => [$group->id]]],
        ],
        'steps' => [
            ['handle' => 'find_them', 'type' => 'findUsers', 'settings' => ['limit' => 5, 'groups' => [$group->id]]],
        ],
    ]);

    $exported = $portability->export($source);

    expect($exported['pipeline']['triggers'][0]['settings']['groups'])
        ->toBe(['portMembers'])
        ->and($exported['pipeline']['steps'][0]['settings']['groups'])
        ->toBe(['portMembers']);

    $imported = $portability->fromJson(json_encode($exported, flags: JSON_THROW_ON_ERROR));

    expect($imported->triggers[0]->settings['groups'])
        ->toBe([$group->id])
        ->and($imported->steps[0]['settings']['groups'])
        ->toBe([$group->id]);

    $updateSource = $pipelines->save(null, [
        'name' => 'Update User Portability',
        'enabled' => false,
        'triggers' => [['handle' => 'manual', 'type' => 'manual', 'settings' => []]],
        'steps' => [
            ['handle' => 'promote', 'type' => 'updateUser', 'settings' => ['user' => 1, 'groups' => [$group->id]]],
        ],
    ]);

    $exportedUpdate = $portability->export($updateSource);
    $importedUpdate = $portability->fromJson(json_encode($exportedUpdate, flags: JSON_THROW_ON_ERROR));

    expect($exportedUpdate['pipeline']['steps'][0]['settings']['groups'])
        ->toBe(['portMembers'])
        ->and($importedUpdate->steps[0]['settings']['groups'])
        ->toBe([$group->id]);

    $badJson = json_encode([
        'format' => 'craft-pipeline',
        'version' => Pipeline::SCHEMA_VERSION,
        'pipeline' => [
            'name' => 'Bad Group',
            'triggers' => [['type' => 'userSaved', 'settings' => ['groups' => ['missingGroup']]]],
            'steps' => [],
        ],
    ], flags: JSON_THROW_ON_ERROR);

    expect(static fn() => $portability->fromJson($badJson))
        ->toThrow(InvalidArgumentException::class, 'Unknown userGroup reference');
});

it('exports and imports runPipeline references by UID with name fallback and Twig passthrough', function (): void {
    $pipelines = app(Pipelines::class);
    $portability = app(PipelinePortability::class);

    $target = $pipelines->save(null, [
        'name' => 'Portable Target Pipeline',
        'enabled' => true,
        'triggers' => [['handle' => 'manual', 'type' => 'manual', 'settings' => []]],
        'steps' => [],
    ]);

    $caller = $pipelines->save(null, [
        'name' => 'Portable Caller Pipeline',
        'enabled' => false,
        'triggers' => [['handle' => 'manual', 'type' => 'manual', 'settings' => []]],
        'steps' => [
            ['handle' => 'call_static', 'type' => 'runPipeline', 'settings' => ['pipeline' => $target->id]],
            [
                'handle' => 'call_dynamic',
                'type' => 'runPipeline',
                'settings' => ['pipeline' => '{{ manual.data.uid }}'],
            ],
        ],
    ]);

    $exported = $portability->export($caller);

    expect($exported['pipeline']['steps'][0]['settings']['pipeline'])
        ->toBe($target->uid)
        ->and($exported['pipeline']['steps'][1]['settings']['pipeline'])
        ->toBe('{{ manual.data.uid }}');

    $imported = $portability->fromJson(json_encode($exported, flags: JSON_THROW_ON_ERROR));

    expect($imported->steps[0]['settings']['pipeline'])
        ->toBe($target->id)
        ->and($imported->steps[1]['settings']['pipeline'])
        ->toBe('{{ manual.data.uid }}');

    $byNamePayload = $exported;
    $byNamePayload['pipeline']['steps'][0]['settings']['pipeline'] = 'Portable Target Pipeline';
    $importedByName = $portability->fromJson(json_encode($byNamePayload, flags: JSON_THROW_ON_ERROR));

    expect($importedByName->steps[0]['settings']['pipeline'])->toBe($target->id);

    $missingPayload = $exported;
    $missingPayload['pipeline']['steps'][0]['settings']['pipeline'] = 'no-such-pipeline-uid';

    expect(static fn() => $portability->fromJson(json_encode($missingPayload, flags: JSON_THROW_ON_ERROR)))
        ->toThrow(InvalidArgumentException::class, 'Unknown pipeline reference');
});
