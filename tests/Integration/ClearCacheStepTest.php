<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\CacheTargets;
use aodihis\craftpipeline\Data\TargetLock;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Cache\Events\CacheTagsInvalidated;
use CraftCms\Cms\Database\Table as CraftTable;
use CraftCms\Cms\Element\Events\ElementCachesInvalidated;
use CraftCms\Cms\Image\Data\ImageTransformIndex;
use CraftCms\Cms\Image\ImageTransformer;
use CraftCms\Cms\Image\PreloadedTransformIndexes;
use CraftCms\Cms\Support\Path;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

it('clears allowlisted Craft caches and custom Twig tags without wiping cache-backed locks', function (): void {
    $invalidatedTags = [];
    $elementEvents = 0;

    Event::listen(CacheTagsInvalidated::class, static function (CacheTagsInvalidated $event) use (
        &$invalidatedTags,
    ): void {
        array_push($invalidatedTags, ...$event->tags);
    });

    Event::listen(ElementCachesInvalidated::class, static function () use (&$elementEvents): void {
        $elementEvents++;
    });

    TargetLock::claimActive(42, 'user:7');

    $compiledDir = app(Path::class)->compiledTemplates(create: true);
    $staleFile = $compiledDir . DIRECTORY_SEPARATOR . 'pipeline-cache-test.php';
    file_put_contents($staleFile, data: '<?php return 1;');

    $preloaded = app(PreloadedTransformIndexes::class);
    $preloaded->put(
        new ImageTransformIndex([
            'assetId' => 999_001,
            'transformString' => 'test_thumb',
            'format' => 'jpg',
        ]),
        ['assetId' => 999_001, 'transformString' => 'test_thumb', 'format' => 'jpg'],
    );

    DB::table(CraftTable::IMAGETRANSFORMINDEX)->insert([
        'assetId' => 999_001,
        'transformString' => 'test_thumb',
        'fileExists' => true,
        'inProgress' => false,
        'dateIndexed' => now(),
        'dateCreated' => now(),
        'dateUpdated' => now(),
    ]);

    $pipeline = Pipeline::query()->create([
        'name' => 'Clear caches live',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'purge',
                'type' => 'clearCache',
                'settings' => [
                    'targets' => [
                        'template',
                        'graphql',
                        'elements',
                        'transformIndexes',
                        'compiledTemplates',
                        'compiledViews',
                    ],
                    'tags' => 'homepage, section-{{ manual.data.section }}, homepage',
                ],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $run = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Queued,
            'chainId' => 'clear-cache-chain',
            'depth' => 1,
        ])
        ->withTriggerPayload(['section' => 'news']);

    $result = app(Runner::class)->run($trigger, run: $run);
    $step = $result->steps()->firstOrFail();

    expect($result->status)
        ->toBe(RunStatus::Succeeded)
        ->and($step->output)
        ->toBe([
            'targets' => [
                'template',
                'graphql',
                'elements',
                'transformIndexes',
                'compiledTemplates',
                'compiledViews',
            ],
            'tags' => ['homepage', 'section-news'],
            'cleared' => true,
        ])
        ->and($invalidatedTags)
        ->toContain('template', 'graphql', 'homepage', 'section-news', 'element', ImageTransformer::INDEX_CACHE_TAG)
        ->and($elementEvents)
        ->toBeGreaterThanOrEqual(1)
        ->and(file_exists($staleFile))
        ->toBeFalse()
        ->and(DB::table(CraftTable::IMAGETRANSFORMINDEX)->count())
        ->toBe(0)
        ->and($preloaded->get(999_001, 'test_thumb', 'jpg'))
        ->toBeNull()
        ->and(Cache::has('pipe:active:42:user:7'))
        ->toBeTrue();

    Cache::forget('pipe:active:42:user:7');
});

it('validates targets and renders Twig tags without clearing caches on dry run', function (): void {
    $invalidated = [];

    Event::listen(CacheTagsInvalidated::class, static function (CacheTagsInvalidated $event) use (&$invalidated): void {
        array_push($invalidated, ...$event->tags);
    });

    $compiledDir = app(Path::class)->compiledTemplates(create: true);
    $keptFile = $compiledDir . DIRECTORY_SEPARATOR . 'pipeline-dry-run-keep.php';
    file_put_contents($keptFile, data: '<?php return 1;');

    try {
        $pipeline = Pipeline::query()->create([
            'name' => 'Clear caches dry run',
            'enabled' => true,
            'steps' => [
                [
                    'handle' => 'purge',
                    'type' => 'clearCache',
                    'settings' => [
                        'targets' => ['template', 'compiledTemplates'],
                        'tags' => [' tag-{{ manual.data.key }} ', 'tag-alpha'],
                    ],
                ],
            ],
        ]);

        $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
        $run = app(Runner::class)->dryRun($trigger, triggerPayload: ['key' => 'alpha']);
        $step = $run->steps()->firstOrFail();

        expect($run->status)
            ->toBe(RunStatus::Succeeded)
            ->and($step->output)
            ->toBe([
                'dryRun' => true,
                'targets' => ['template', 'compiledTemplates'],
                'tags' => ['tag-alpha'],
                'cleared' => false,
            ])
            ->and($invalidated)
            ->toBe([])
            ->and(file_exists($keptFile))
            ->toBeTrue();
    } finally {
        if (file_exists($keptFile)) {
            unlink($keptFile);
        }
    }
});

it('rejects empty config, disallowed targets, excessive tag counts and oversized tags', function (
    array $settings,
    string $expectedError,
): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Invalid clear cache',
        'enabled' => true,
        'steps' => [
            ['handle' => 'purge', 'type' => 'clearCache', 'settings' => $settings],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->dryRun($trigger);

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toContain($expectedError);
})->with([
    'no targets or tags' => [[], 'Select at least one cache target or provide at least one cache tag'],
    'data target blocked' => [['targets' => ['data']], 'Unsupported cache target: "data"'],
    'too many tags' => [
        ['tags' => array_map(static fn(int $i): string => "tag-{$i}", range(1, CacheTargets::MAX_TAGS + 1))],
        'Cache tags cannot exceed 50 items',
    ],
    'tag too long' => [
        ['tags' => [str_repeat('a', times: CacheTargets::MAX_TAG_LENGTH + 1)]],
        'Cache tag exceeds maximum length of 255 characters',
    ],
    'invalid tags type' => [['tags' => 123], 'Cache tags must be a string or list of strings'],
]);
