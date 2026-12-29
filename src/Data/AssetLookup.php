<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Asset\Elements\Asset;
use InvalidArgumentException;

/**
 * Resolves a target Craft asset from a step setting or the triggering asset payload.
 */
final class AssetLookup
{
    public static function resolveOptional(mixed $value, RunContext $context, Twig $twig): ?Asset
    {
        $raw = is_string($value) ? trim($value) : $value;

        return in_array($raw, [null, ''], strict: true) ? null : self::resolveTarget($raw, $context, $twig);
    }

    public static function resolveTarget(mixed $value, RunContext $context, Twig $twig): Asset
    {
        $raw = is_string($value) ? trim($value) : $value;

        if (in_array($raw, [null, ''], strict: true)) {
            $fallback = $context->triggerData['asset'] ?? null;

            return $fallback instanceof Asset
                ? $fallback
                : throw new InvalidArgumentException('Target asset ID is required.');
        }

        $rendered = is_string($raw) ? trim($twig->render($raw, $context)) : $raw;

        $id = FieldValueCast::positiveInt($rendered) ?? throw new InvalidArgumentException(
            'Target asset ID must be a positive integer.',
        );

        $asset = Asset::find()->id($id)->status(null)->one();

        return $asset instanceof Asset ? $asset : throw new InvalidArgumentException("Asset #{$id} was not found.");
    }
}
