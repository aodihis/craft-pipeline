<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\AssetLookup;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\FieldNormalizer;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Support\Facades\Elements;
use RuntimeException;

/**
 * Updates an existing Craft asset's title, alt text and custom fields.
 */
final class UpdateAssetStep extends BaseStep
{
    public function __construct(
        private readonly Twig $twig,
        private readonly FieldNormalizer $normalizer,
    ) {}

    public static function type(): string
    {
        return 'updateAsset';
    }

    public static function label(): string
    {
        return 'Update asset';
    }

    public function run(RunContext $context, array $settings): array
    {
        $asset = AssetLookup::resolveTarget($settings['asset'] ?? null, $context, $this->twig);
        $title = $this->renderOptional($settings['title'] ?? null, $context);
        $alt = $this->renderOptional($settings['alt'] ?? null, $context);
        $fields = is_array($settings['fields'] ?? null) ? $this->twig->renderValues($settings['fields'], $context) : [];

        if ($context->dryRun) {
            return [
                'dryRun' => true,
                'assetId' => $asset->id,
                'title' => $title ?? $asset->title,
                'alt' => $alt ?? $asset->alt,
                'fields' => $fields,
            ];
        }

        if ($title !== null) {
            $asset->title = $title;
        }

        if ($alt !== null) {
            $asset->alt = $alt;
        }

        if ($fields !== []) {
            $asset->setFieldValues($this->normalizer->forElement($asset, $fields));
        }

        if (!Elements::saveElement($asset)) {
            $errors = implode(separator: ' ', array: $asset->errors()->all());

            throw new RuntimeException($errors !== '' ? "Failed to save asset: {$errors}" : 'Failed to save asset.');
        }

        return [
            'assetId' => $asset->id,
            'title' => $asset->title,
            'alt' => $asset->alt,
            'filename' => $asset->filename,
            'url' => $asset->getUrl(),
        ];
    }

    private function renderOptional(mixed $value, RunContext $context): ?string
    {
        return is_string($value) && $value !== '' ? $this->twig->render($value, $context) : null;
    }
}
