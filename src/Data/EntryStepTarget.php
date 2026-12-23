<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;

/**
 * Resolves optional section, entry type and site IDs from entry-write step settings.
 */
final readonly class EntryStepTarget
{
    /**
     * @param list<int> $sections
     * @param list<int> $entryTypes
     * @param list<int> $sites
     */
    public function __construct(
        public array $sections,
        public array $entryTypes,
        public array $sites,
    ) {}

    /** @param array<string, mixed> $settings */
    public static function forCreate(array $settings): self
    {
        $section = self::section($settings['section'] ?? null);

        return self::build($settings, $section, self::firstEntryTypeId($section));
    }

    /** @param array<string, mixed> $settings */
    public static function forUpdate(array $settings): self
    {
        $section = self::section($settings['section'] ?? null);

        return self::build($settings, $section, null);
    }

    /** @param array<string, mixed> $settings */
    private static function build(array $settings, ?Section $section, ?int $fallbackEntryTypeId): self
    {
        $sectionId = $section->id ?? FieldValueCast::positiveInt($settings['section'] ?? null);
        $entryTypeId = self::entryTypeId($settings['entryType'] ?? null) ?? $fallbackEntryTypeId;
        $siteId = FieldValueCast::positiveInt($settings['siteId'] ?? null);

        return new self(
            sections: array_values(array_filter([$sectionId])),
            entryTypes: array_values(array_filter([$entryTypeId])),
            sites: array_values(array_filter([$siteId])),
        );
    }

    private static function section(mixed $value): ?Section
    {
        $id = FieldValueCast::positiveInt($value);

        if ($id !== null) {
            return Sections::getSectionById($id);
        }

        return is_string($value) ? Sections::getSectionByHandle(trim($value)) : null;
    }

    private static function entryTypeId(mixed $value): ?int
    {
        $id = FieldValueCast::positiveInt($value);

        if ($id !== null) {
            return $id;
        }

        return is_string($value) ? EntryTypes::getEntryTypeByHandle(trim($value))?->id : null;
    }

    private static function firstEntryTypeId(?Section $section): ?int
    {
        if ($section?->id === null) {
            return null;
        }

        $first = EntryTypes::getEntryTypesBySectionId($section->id)->first();

        return $first instanceof EntryType ? $first->id : null;
    }
}
