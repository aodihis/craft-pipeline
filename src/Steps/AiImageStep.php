<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\ImageAssetSpec;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\AiOptions;
use aodihis\craftpipeline\Services\AssetWriter;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Ai\Enums\Modality;
use InvalidArgumentException;
use Laravel\Ai\Image;

/**
 * Generates an image through laravel/ai and saves it as a Craft asset.
 */
final class AiImageStep implements Step
{
    private const array QUALITIES = [
        'low' => 'low',
        'medium' => 'medium',
        'high' => 'high',
    ];

    public function __construct(
        private readonly Twig $twig,
        private readonly AiOptions $aiOptions,
        private readonly AssetWriter $assets,
    ) {}

    public static function type(): string
    {
        return 'aiImage';
    }

    public static function label(): string
    {
        return 'AI image';
    }

    public function run(RunContext $context, array $settings): array
    {
        $prompt = trim(
            is_string($settings['prompt'] ?? null) ? $this->twig->render($settings['prompt'], $context) : '',
        );

        if ($prompt === '') {
            throw new InvalidArgumentException('Image prompt cannot be empty.');
        }

        $volume = $this->assets->resolveVolume($settings['volume'] ?? null);
        $spec = ImageAssetSpec::fromSettings($settings, $this->twig, $context);
        $size = is_string($settings['size'] ?? null) ? trim($settings['size']) : '';
        $quality = $this->parseQuality($settings['quality'] ?? null);

        if ($context->dryRun) {
            return [
                'dryRun' => true,
                'prompt' => $prompt,
                'volume' => $volume->handle,
                'folder' => $spec->folder,
                'filename' => $spec->filenameFor($spec->format ?? 'png'),
                'assetId' => null,
                'url' => null,
            ];
        }

        [$provider, $model] = $this->aiOptions->resolve(
            $settings['provider'] ?? null,
            $settings['model'] ?? null,
            Modality::Image,
        );

        $response = Image::of($prompt)
            ->when($size !== '', static fn($pending) => $pending->size($size))
            ->when($quality !== null, static fn($pending) => $pending->quality($quality))
            ->generate(provider: $provider, model: $model);

        $context->recordTokens($response->usage->totalTokens());

        $asset = $this->assets->save($volume, $spec, $response->firstImage());

        return [
            'assetId' => $asset->id,
            'filename' => $asset->filename,
            'volume' => $volume->handle,
            'folder' => $asset->getFolder()->path ?? '',
            'url' => $asset->getUrl(),
        ];
    }

    private function parseQuality(mixed $value): ?string
    {
        $raw = is_string($value) ? trim($value) : '';

        if ($raw === '') {
            return null;
        }

        return (
            self::QUALITIES[strtolower($raw)] ?? throw new InvalidArgumentException(
                "Unsupported image quality: {$raw}.",
            )
        );
    }
}
