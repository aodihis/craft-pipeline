<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\EntryWriter;
use CraftCms\Cms\Entry\Elements\Entry;
use InvalidArgumentException;
use RuntimeException;

/**
 * Resolves entry IDs and loads entries from step settings.
 */
final class EntryTargets
{
    public static function load(int $entryId, ?int $siteId = null): Entry
    {
        return self::loadMany([$entryId], $siteId)[0];
    }

    /**
     * Batch-loads entries in the requested ID order and fails if any entry is missing.
     *
     * @param list<int> $entryIds
     * @return list<Entry>
     */
    public static function loadMany(array $entryIds, ?int $siteId = null): array
    {
        if ($entryIds === []) {
            return [];
        }

        $query = Entry::find()
            ->id(array_values(array_unique($entryIds)))
            ->siteId($siteId ?? '*')
            ->status(null);

        $byId = [];

        foreach ($query->all() as $entry) {
            $byId[(int) $entry->id] = $entry;
        }

        return array_map(
            static fn(int $id): Entry => $byId[$id] ?? throw new RuntimeException("Entry {$id} was not found."),
            $entryIds,
        );
    }

    /** @return list<int> */
    public static function entryIds(mixed $target, RunContext $context, EntryWriter $writer): array
    {
        $source = is_string($target) ? self::fromStep($target, $context) : $target;

        if (!is_array($source)) {
            throw new InvalidArgumentException('Target entries must be a list or an earlier step handle.');
        }

        return array_map(
            static fn(mixed $item): int => (
                $writer->positiveInt(
                    is_array($item) ? $item['id'] ?? null : $item,
                ) ?? throw new InvalidArgumentException('Each target entry must provide a positive integer ID.')
            ),
            array_values($source),
        );
    }

    /** @return list<mixed>|null */
    private static function fromStep(string $handle, RunContext $context): ?array
    {
        $output = $context->outputs()[trim($handle)] ?? [];
        $list = $output['ids'] ?? $output['entries'] ?? null;

        return is_array($list) ? array_values($list) : null;
    }
}
