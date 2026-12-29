<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\ChangedFields;
use aodihis\craftpipeline\Models\Trigger;
use CraftCms\Cms\Element\ElementHelper;
use CraftCms\Cms\Entry\Elements\Entry;
use Illuminate\Container\Attributes\Scoped;

/**
 * Decides whether an entry event is eligible and matches a trigger's filters.
 */
#[Scoped]
final class EntryTriggerFilter
{
    public function shouldIgnore(Entry $entry): bool
    {
        return (
            ElementHelper::isDraftOrRevision($entry)
            || $entry->isProvisionalDraft
            || $entry->propagating
            || $entry->resaving
        );
    }

    public function wasDisabled(Entry $entry): bool
    {
        if ($entry->firstSave) {
            return false;
        }

        if (!$entry->enabled && $entry->isAttributeDirty('enabled')) {
            return true;
        }

        return $entry->getEnabledForSite() === false && $entry->isAttributeDirty('enabledForSite');
    }

    /** @return list<string> */
    public function changedFields(Entry $entry): array
    {
        return ChangedFields::of($entry);
    }

    public function matches(Trigger $trigger, Entry $entry): bool
    {
        $settings = $trigger->settings ?? [];

        $checks = [
            'sections' => $entry->sectionId,
            'entryTypes' => $entry->typeId,
            'sites' => $entry->siteId,
        ];

        foreach ($checks as $key => $actual) {
            if (!$this->matchesId($settings[$key] ?? null, $actual)) {
                return false;
            }
        }

        return ChangedFields::matchesTrigger($trigger, $entry);
    }

    private function matchesId(mixed $allowed, ?int $actual): bool
    {
        if (!is_array($allowed) || $allowed === []) {
            return true;
        }

        return $actual !== null && in_array($actual, array_map(intval(...), $allowed), strict: true);
    }
}
