<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Triggers;
use aodihis\craftpipeline\Triggers\CustomTrigger;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Element\ElementHelper;

/**
 * Hydrates, samples and filters trigger payloads before execution.
 */
final class RunTriggerPayload
{
    /** @return array<string, mixed> */
    public static function hydrate(Run $run, Trigger $trigger): array
    {
        $registry = app(Triggers::class);
        $type = $trigger->typeValue();
        $custom = $registry->isCustom($type) ? $registry->make($type) : null;

        if ($custom instanceof CustomTrigger) {
            $settings = $trigger->settings ?? [];

            return $run->dryRun && $run->triggerPayload === []
                ? $custom->samplePayload($settings)
                : $custom->hydratePayload($run->triggerPayload, $settings);
        }

        return match ($trigger->type) {
            TriggerType::AssetSaved => self::hydrateAsset($run->triggerPayload),
            TriggerType::UserCreated, TriggerType::UserSaved => UserPayload::hydrate(
                $run->triggerPayload,
                $trigger->type,
            ),
            default => $run->triggerPayload,
        };
    }

    public static function shouldIgnoreAsset(Asset $asset): bool
    {
        return in_array(
            true,
            [
                ElementHelper::isDraftOrRevision($asset),
                $asset->propagating,
                $asset->resaving,
                $asset->id === null,
            ],
            strict: true,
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

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function hydrateAsset(array $payload): array
    {
        $assetId = FieldValueCast::positiveInt($payload['assetId'] ?? null);

        if ($assetId === null || ($payload['asset'] ?? null) !== null) {
            return $payload;
        }

        $asset = Asset::find()->id($assetId)->status(null)->one();

        if ($asset instanceof Asset) {
            $payload['asset'] = $asset;
        }

        return $payload;
    }
}
