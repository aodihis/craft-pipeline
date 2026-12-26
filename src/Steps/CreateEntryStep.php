<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\CraftLookup;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\EntryWriter;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sites;
use InvalidArgumentException;

/**
 * Writes mapped fields to a new entry, saved as a draft by default.
 */
final class CreateEntryStep extends BaseStep
{
    public function __construct(
        private readonly EntryWriter $writer,
    ) {}

    public static function type(): string
    {
        return 'createEntry';
    }

    public static function label(): string
    {
        return 'Create entry';
    }

    public function run(RunContext $context, array $settings): array
    {
        $section = $this->resolveSection($settings['section'] ?? null);
        $entryType = $this->resolveEntryType($section, $settings['entryType'] ?? null);
        $authorId = $this->writer->positiveInt($settings['authorId'] ?? null);

        $siteId =
            $this->writer->positiveInt($settings['siteId'] ?? null)
            ?? $context->entry->siteId
            ?? Sites::getPrimarySite()->id;

        $rendered = $this->writer->render($settings, $context);

        if ($context->dryRun) {
            return $this->writer->dryRunPayload(null, $settings, $rendered, [
                'section' => $section->handle,
                'entryType' => $entryType->handle,
                'siteId' => $siteId,
                'authorId' => $authorId,
            ]);
        }

        $entry = new Entry();
        $entry->sectionId = $section->id;
        $entry->typeId = $entryType->id;
        $entry->siteId = $siteId;

        if ($authorId !== null) {
            $entry->setAuthorId($authorId);
        }

        $this->writer->apply($entry, $rendered);

        return (bool) ($settings['publish'] ?? false)
            ? $this->writer->save($entry)
            : $this->writer->saveDraft($entry, $authorId);
    }

    private function resolveSection(mixed $value): Section
    {
        $section = CraftLookup::section($value) ?? throw new InvalidArgumentException(
            'Section is required and must exist.',
        );

        if ($section->type === SectionType::Single) {
            throw new InvalidArgumentException('Cannot create an entry in a Single section.');
        }

        return $section;
    }

    private function resolveEntryType(Section $section, mixed $value): EntryType
    {
        $allowed = EntryTypes::getEntryTypesBySectionId($section->id);
        $blank = in_array($value, [null, ''], strict: true);

        $entryType = $blank ? $allowed->first() : CraftLookup::entryType($value);

        if (!$entryType instanceof EntryType || !$allowed->contains('id', $entryType->id)) {
            throw new InvalidArgumentException('Entry type could not be resolved for section.');
        }

        return $entryType;
    }
}
