<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\EntryWriter;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use InvalidArgumentException;

/**
 * Resolves Craft sections, entry types and trigger entries.
 */
final class CraftLookup
{
    public static function targetEntryId(mixed $value, RunContext $context, Twig $twig, EntryWriter $writer): int
    {
        $raw = is_string($value) ? trim($value) : $value;

        if (in_array($raw, [null, ''], strict: true)) {
            return $context->entryId ?? throw new InvalidArgumentException('Target entry ID is required.');
        }

        $rendered = is_string($raw) ? trim($twig->render($raw, $context)) : $raw;

        return (
            $writer->positiveInt($rendered) ?? throw new InvalidArgumentException(
                'Target entry ID must be a positive integer.',
            )
        );
    }

    public static function sectionId(mixed $value, ?int $id = null): int
    {
        return self::section($id ?? $value)->id ?? throw new InvalidArgumentException('Section must exist.');
    }

    public static function entryTypeId(mixed $value, ?int $id = null): int
    {
        return self::entryType($id ?? $value)->id ?? throw new InvalidArgumentException('Entry type must exist.');
    }

    public static function runEntry(int $entryId, ?int $siteId = null): ?Entry
    {
        $entry = Entry::find()
            ->id($entryId)
            ->siteId($siteId ?? '*')
            ->status(null)
            ->trashed(null)
            ->one();

        return $entry instanceof Entry ? $entry : null;
    }

    public static function section(mixed $value): ?Section
    {
        $id = FieldValueCast::positiveInt($value);

        return match (true) {
            $id !== null => Sections::getSectionById($id),
            is_string($value) && trim($value) !== '' => Sections::getSectionByHandle(trim($value)),
            default => null,
        };
    }

    public static function entryType(mixed $value): ?EntryType
    {
        $id = FieldValueCast::positiveInt($value);

        return match (true) {
            $id !== null => EntryTypes::getEntryTypeById($id),
            is_string($value) && trim($value) !== '' => EntryTypes::getEntryTypeByHandle(trim($value)),
            default => null,
        };
    }
}
