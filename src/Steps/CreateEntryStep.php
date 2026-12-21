<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\EntryWriter;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use InvalidArgumentException;

/**
 * Writes mapped fields to a new entry, saved as a draft by default.
 */
final class CreateEntryStep implements Step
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
        $authorId = $this->resolveAuthorId($settings['authorId'] ?? null, $context);
        $siteId = $this->resolveSiteId($settings['siteId'] ?? null, $context);
        $rendered = $this->writer->render($settings, $context);
        $publish = (bool) ($settings['publish'] ?? false);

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
        $entry->setAuthorId($authorId);

        $this->writer->apply($entry, $rendered);

        if ($publish) {
            return $this->writer->save($entry);
        }

        return $this->writer->saveDraft($entry, $authorId);
    }

    private function resolveSiteId(mixed $value, RunContext $context): int
    {
        return $this->writer->positiveInt($value) ?? $context->entry->siteId ?? Sites::getPrimarySite()->id;
    }

    private function resolveSection(mixed $value): Section
    {
        $id = $this->writer->positiveInt($value);

        $section = match (true) {
            $id !== null => Sections::getSectionById($id),
            is_string($value) && $value !== '' => Sections::getSectionByHandle($value),
            default => null,
        };

        if ($section === null) {
            throw new InvalidArgumentException('Section is required and must exist.');
        }

        return $section;
    }

    private function resolveEntryType(Section $section, mixed $value): EntryType
    {
        $id = $this->writer->positiveInt($value);

        $entryType = match (true) {
            $id !== null => EntryTypes::getEntryTypeById($id),
            is_string($value) && $value !== '' => EntryTypes::getEntryTypeByHandle($value),
            default => EntryTypes::getEntryTypesBySectionId($section->id)->first(),
        };

        if (!$entryType instanceof EntryType) {
            throw new InvalidArgumentException('Entry type could not be resolved for section.');
        }

        return $entryType;
    }

    private function resolveAuthorId(mixed $value, RunContext $context): int
    {
        return (
            $this->writer->positiveInt($value)
            ?? $this->writer->positiveInt($context->entry?->getAuthorId())
            ?? throw new InvalidArgumentException('Author is required when creating an entry.')
        );
    }
}
