<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\AiOptions;
use aodihis\craftpipeline\Services\EditorOptions;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Ai\Enums\Modality;
use CraftCms\Cms\Ai\Settings as AiSettings;
use CraftCms\Cms\Asset\Data\Volume;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Asset\Volumes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Image;
use Laravel\Ai\Prompts\ImagePrompt;
use Laravel\Ai\Responses\Data\GeneratedImage;
use Laravel\Ai\Responses\Data\ImageUsage;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\ImageResponse;

const TINY_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

function create_test_asset_volume(string $handle = 'generated', string $name = 'Generated'): Volume
{
    $disk = "test-{$handle}";
    config()->set("filesystems.disks.{$disk}", [
        'driver' => 'local',
        'root' => storage_path("framework/testing/disks/{$disk}"),
        'url' => "/assets/{$handle}",
    ]);
    Storage::fake($disk);

    $volume = new Volume([
        'name' => $name,
        'handle' => $handle,
        'disk' => $disk,
        'hasUrls' => true,
    ]);

    expect(app(Volumes::class)->saveVolume($volume))->toBeTrue();

    return $volume;
}

it('generates an image and saves an asset in the volume root with rendered Twig and token tracking', function (): void {
    $volume = create_test_asset_volume();

    Image::fake([
        new ImageResponse(
            new Collection([new GeneratedImage(TINY_PNG_BASE64, 'image/png')]),
            new ImageUsage(inputTokens: 12, outputTokens: 88),
            new Meta('openai', 'gpt-image-1'),
        ),
    ])->preventStrayImages();

    $pipeline = Pipeline::query()->create([
        'name' => 'Generate hero',
        'enabled' => true,
        'steps' => [
            ['handle' => 'topic', 'type' => 'transform', 'settings' => ['value' => 'Mountain sunrise']],
            [
                'handle' => 'hero',
                'type' => 'aiImage',
                'settings' => [
                    'prompt' => 'Editorial photo: {{ steps.topic.value }}',
                    'volume' => $volume->handle,
                    'size' => '3:2',
                    'quality' => 'high',
                    'provider' => 'openai',
                    'model' => 'gpt-image-1',
                ],
            ],
            [
                'handle' => 'summary',
                'type' => 'transform',
                'settings' => ['value' => '{{ steps.hero.assetId }}:{{ steps.hero.filename }}'],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('id')->get();

    Image::assertGenerated(
        static fn(ImagePrompt $prompt): bool => (
            $prompt->prompt === 'Editorial photo: Mountain sunrise'
            && $prompt->size === '3:2'
            && $prompt->quality === 'high'
            && $prompt->model === 'gpt-image-1'
        ),
    );

    expect($run->error)->toBeNull()->and($run->status)->toBe(RunStatus::Succeeded);

    $assetId = $records[1]->output['assetId'] ?? null;
    $asset = Asset::find()->id($assetId)->one();

    expect($asset)
        ->toBeInstanceOf(Asset::class)
        ->and($asset->volumeId)
        ->toBe($volume->id)
        ->and($asset->filename)
        ->toBe('ai-image.png')
        ->and($records[1]->tokens)
        ->toBe(100)
        ->and($records[1]->output['volume'])
        ->toBe($volume->handle)
        ->and($records[1]->output['folder'])
        ->toBe('')
        ->and($records[2]->output)
        ->toBe(['value' => "{$asset->id}:ai-image.png"]);
});

it('creates nested folders, applies custom Twig filename, and converts to the requested filename format', function (): void {
    $volume = create_test_asset_volume(handle: 'media', name: 'Media');

    Image::fake([
        new ImageResponse(
            new Collection([new GeneratedImage(TINY_PNG_BASE64, 'image/png')]),
            new ImageUsage(),
            new Meta('openai', 'gpt-image-1'),
        ),
    ])->preventStrayImages();

    $pipeline = Pipeline::query()->create([
        'name' => 'Nested image',
        'enabled' => true,
        'steps' => [
            ['handle' => 'slug', 'type' => 'transform', 'settings' => ['value' => 'launch-day']],
            [
                'handle' => 'cover',
                'type' => 'aiImage',
                'settings' => [
                    'prompt' => 'Minimal poster for {{ steps.slug.value }}',
                    'volume' => $volume->id,
                    'folder' => 'ai/{{ steps.slug.value }}',
                    'filename' => '{{ steps.slug.value }}-cover.png',
                    'filenameFormat' => 'jpg',
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $record = $run->steps()->where('handle', 'cover')->firstOrFail();

    expect($run->error)->toBeNull()->and($run->status)->toBe(RunStatus::Succeeded);

    $asset = Asset::find()->id($record->output['assetId'])->one();

    expect($asset)
        ->toBeInstanceOf(Asset::class)
        ->and($asset->filename)
        ->toBe('launch-day-cover.jpg')
        ->and($asset->getMimeType())
        ->toBe('image/jpeg')
        ->and($record->output['folder'])
        ->toBe('ai/launch-day/');
});

it('skips generation and asset creation during dry runs', function (): void {
    $volume = create_test_asset_volume(handle: 'dryrun', name: 'Dry Run');
    Image::fake()->preventStrayImages();

    $pipeline = Pipeline::query()->create([
        'name' => 'Dry run image',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'art',
                'type' => 'aiImage',
                'settings' => [
                    'prompt' => 'Abstract waves',
                    'volume' => $volume->handle,
                    'folder' => 'previews',
                    'filename' => 'wave-banner',
                    'filenameFormat' => 'webp',
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->dryRun($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $record = $run->steps()->firstOrFail();

    Image::assertNothingGenerated();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and(Asset::find()->volumeId($volume->id)->count())
        ->toBe(0)
        ->and($record->output)
        ->toBe([
            'dryRun' => true,
            'prompt' => 'Abstract waves',
            'volume' => 'dryrun',
            'folder' => 'previews',
            'filename' => 'wave-banner.webp',
            'assetId' => null,
            'url' => null,
        ]);
});

it('fails when required settings are missing or invalid', function (array $settings, string $expectedMessage): void {
    $volume = create_test_asset_volume(handle: 'invalid', name: 'Invalid');
    Image::fake()->preventStrayImages();

    if (($settings['volume'] ?? null) === '__valid__') {
        $settings['volume'] = $volume->handle;
    }

    $pipeline = Pipeline::query()->create([
        'name' => 'Invalid AI image',
        'enabled' => true,
        'steps' => [
            ['handle' => 'art', 'type' => 'aiImage', 'settings' => $settings],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));

    Image::assertNothingGenerated();

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toContain($expectedMessage);
})->with([
    'empty prompt' => [['prompt' => '   ', 'volume' => '__valid__'], 'Image prompt cannot be empty.'],
    'missing volume' => [['prompt' => 'A cat'], 'Asset volume is required and must exist.'],
    'unknown volume' => [['prompt' => 'A cat', 'volume' => 'missingVol'], 'Asset volume is required and must exist.'],
    'relative folder traversal' => [
        ['prompt' => 'A cat', 'volume' => '__valid__', 'folder' => '../outside'],
        'Folder path cannot contain relative segments.',
    ],
    'unsupported format' => [
        ['prompt' => 'A cat', 'volume' => '__valid__', 'filenameFormat' => 'gif'],
        'Unsupported image format: gif.',
    ],
    'unsupported quality' => [
        ['prompt' => 'A cat', 'volume' => '__valid__', 'quality' => 'ultra'],
        'Unsupported image quality: ultra.',
    ],
]);

it('exposes Craft image AI defaults and asset volumes for the editor', function (): void {
    $volume = create_test_asset_volume(handle: 'library', name: 'Library');

    $settings = app(AiSettings::class);

    $settings->defaults[Modality::Image->value] = [
        'provider' => 'openai',
        'model' => 'gpt-image-1',
    ];

    $aiImage = app(AiOptions::class)->forEditor(Modality::Image);
    $resolved = app(AiOptions::class)->resolve(null, null, Modality::Image);
    $volumes = app(EditorOptions::class)->volumes();

    expect($aiImage['defaultProvider'])
        ->toBe('openai')
        ->and($aiImage['defaultModel'])
        ->toBe('gpt-image-1')
        ->and($resolved)
        ->toBe(['openai', 'gpt-image-1'])
        ->and(collect($volumes)->firstWhere('handle', $volume->handle))
        ->toMatchArray([
            'id' => $volume->id,
            'name' => 'Library',
            'handle' => 'library',
        ]);
});
