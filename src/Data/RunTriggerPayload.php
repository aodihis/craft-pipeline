<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Trigger;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Element\ElementHelper;

/**
 * Hydrates and filters asset trigger payloads before execution.
 */
final class RunTriggerPayload
{
    /** @return array<string, mixed> */
    public static function hydrate(Run $run): array
    {
        $payload = $run->triggerPayload;
        $assetId = FieldValueCast::positiveInt($payload['assetId'] ?? null);

        if ($assetId !== null && ($payload['asset'] ?? null) === null) {
            $asset = Asset::find()->id($assetId)->status(null)->one();

            if ($asset instanceof Asset) {
                $payload['asset'] = $asset;
            }
        }

        return $payload;
    }

    public static function shouldIgnoreAsset(Asset $asset): bool
    {
        return (
            ElementHelper::isDraftOrRevision($asset)
            || $asset->propagating
            || $asset->resaving
            || $asset->id === null
        );
    }

    public static function matchesAssetVolume(Trigger $trigger, Asset $asset): bool
    {
        $allowed = $trigger->settings['volumes'] ?? [];

        if (!is_array($allowed) || $allowed === []) {
            return true;
        }

        return in_array($asset->getVolumeId(), array_map(intval(...), $allowed), strict: true);
    }
}
