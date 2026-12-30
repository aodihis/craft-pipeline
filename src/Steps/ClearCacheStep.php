<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\CacheTargets;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Cache\CacheInvalidator;
use CraftCms\Cms\Database\Table as CraftTable;
use CraftCms\Cms\Element\ElementCaches;
use CraftCms\Cms\Image\ImageTransformer;
use CraftCms\Cms\Image\PreloadedTransformIndexes;
use CraftCms\Cms\Support\File;
use CraftCms\Cms\Support\Path;
use CraftCms\Cms\View\CompiledViews;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Clears allowlisted Craft caches and invalidates optional custom cache tags.
 */
final class ClearCacheStep extends BaseStep
{
    public function __construct(
        private readonly Twig $twig,
    ) {}

    public static function type(): string
    {
        return 'clearCache';
    }

    public static function label(): string
    {
        return 'Clear cache';
    }

    public function run(RunContext $context, array $settings): array
    {
        $targets = CacheTargets::parseTargets($settings['targets'] ?? null);
        $tags = CacheTargets::parseTags($settings['tags'] ?? null, $context, $this->twig);

        if ($targets === [] && $tags === []) {
            throw new InvalidArgumentException('Select at least one cache target or provide at least one cache tag.');
        }

        if ($context->dryRun) {
            return [
                'dryRun' => true,
                'targets' => $targets,
                'tags' => $tags,
                'cleared' => false,
            ];
        }

        $this->clearAll($targets, $tags);

        return [
            'targets' => $targets,
            'tags' => $tags,
            'cleared' => true,
        ];
    }

    /**
     * @param list<string> $targets
     * @param list<string> $tags
     */
    private function clearAll(array $targets, array $tags): void
    {
        $invalidator = app(CacheInvalidator::class);

        $invalidationTags = array_values(array_unique([
            ...array_intersect(['template', 'graphql'], $targets),
            ...$tags,
        ]));

        if ($invalidationTags !== []) {
            $invalidator->invalidateTagsOrFail($invalidationTags);
        }

        if (in_array('elements', $targets, strict: true)) {
            app(ElementCaches::class)->invalidateAll();
        }

        if (in_array('transformIndexes', $targets, strict: true)) {
            DB::table(CraftTable::IMAGETRANSFORMINDEX)->delete();
            app(PreloadedTransformIndexes::class)->clear();
            $invalidator->invalidateTagsOrFail(ImageTransformer::INDEX_CACHE_TAG);
        }

        if (in_array('compiledTemplates', $targets, strict: true)) {
            $directory = app(Path::class)->compiledTemplates(create: false);

            if (File::isDirectory($directory)) {
                File::cleanDirectory($directory);
            }
        }

        if (in_array('compiledViews', $targets, strict: true)) {
            CompiledViews::clear();
        }
    }
}
