<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Trigger;
use CraftCms\Cms\Entry\Elements\Entry;

/**
 * Extracts and matches dirty attributes and custom field handles on a saved entry.
 */
final class ChangedFields
{
    /** @return list<string> */
    public static function of(Entry $entry): array
    {
        $fields = [...$entry->getDirtyAttributes(), ...$entry->getDirtyFields()];

        if ($entry->firstSave) {
            if ((string) $entry->title !== '') {
                $fields[] = 'title';
            }

            if ((string) $entry->slug !== '') {
                $fields[] = 'slug';
            }
        }

        return array_values(array_unique($fields));
    }

    public static function matchesTrigger(Trigger $trigger, Entry $entry): bool
    {
        if ($trigger->type !== TriggerType::EntrySaved) {
            return true;
        }

        $required = self::normalize($trigger->settings['changedFields'] ?? null);

        if ($required === []) {
            return true;
        }

        $changed = self::of($entry);

        return array_any(
            $required,
            static fn(string $handle): bool => (
                in_array($handle, $changed, strict: true)
                || $entry->isAttributeDirty($handle)
                || $entry->isFieldDirty($handle)
            ),
        );
    }

    /** @return list<string> */
    public static function normalize(mixed $value): array
    {
        $raw = match (true) {
            is_string($value) => explode(',', $value),
            is_array($value) => $value,
            default => [],
        };

        $handles = [];

        foreach ($raw as $item) {
            $handle = is_string($item) ? trim($item) : '';

            if ($handle !== '') {
                $handles[$handle] = $handle;
            }
        }

        return array_values($handles);
    }
}
