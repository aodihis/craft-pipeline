<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\EntryWriter;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use InvalidArgumentException;
use RuntimeException;

/**
 * Resolves entry IDs, sections and entry types from step settings.
 */
final class EntryTargets
{
    public static function sectionId(mixed $value, ?int $id): int
    {
        $section = match (true) {
            $id !== null => Sections::getSectionById($id),
            is_string($value) => Sections::getSectionByHandle($value),
            default => null,
        };

        return $section->id ?? throw new InvalidArgumentException('Section must exist.');
    }

    public static function entryTypeId(mixed $value, ?int $id): int
    {
        $type = match (true) {
            $id !== null => EntryTypes::getEntryTypeById($id),
            is_string($value) => EntryTypes::getEntryTypeByHandle($value),
            default => null,
        };

        return $type->id ?? throw new InvalidArgumentException('Entry type must exist.');
    }

    public static function load(int $entryId): Entry
    {
        $entry = Entry::find()->id($entryId)->status(null)->one();

        return $entry instanceof Entry ? $entry : throw new RuntimeException("Entry {$entryId} was not found.");
    }

    /** @return list<int> */
    public static function entryIds(mixed $target, RunContext $context, EntryWriter $writer): array
    {
        $source = is_string($target) ? self::fromStep($target, $context) : $target;

        if (!is_array($source)) {
            throw new InvalidArgumentException('Target entries must be a list or an earlier step handle.');
        }

        return array_map(static function (mixed $item) use ($writer): int {
            $raw = is_array($item) ? $item['id'] ?? null : $item;

            return (
                $writer->positiveInt($raw) ?? throw new InvalidArgumentException(
                    'Each target entry must provide a positive integer ID.',
                )
            );
        }, array_values($source));
    }

    /** @return list<mixed>|null */
    private static function fromStep(string $handle, RunContext $context): ?array
    {
        $output = $context->outputs()[trim($handle)] ?? null;
        $list = is_array($output) ? $output['ids'] ?? $output['entries'] ?? null : null;

        return is_array($list) ? array_values($list) : null;
    }
}
