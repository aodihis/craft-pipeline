<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\CraftLookup;
use aodihis\craftpipeline\Data\EntryTargets;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\EntryWriter;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Support\Facades\Elements;
use RuntimeException;

/**
 * Soft-deletes or permanently deletes an existing Craft entry.
 */
final class DeleteEntryStep extends BaseStep
{
    public function __construct(
        private readonly Twig $twig,
        private readonly EntryWriter $writer,
    ) {}

    public static function type(): string
    {
        return 'deleteEntry';
    }

    public static function label(): string
    {
        return 'Delete entry';
    }

    public function run(RunContext $context, array $settings): array
    {
        $siteId = $this->writer->positiveInt($settings['siteId'] ?? null) ?? $context->entry?->siteId;
        $entryId = CraftLookup::targetEntryId($settings['entry'] ?? null, $context, $this->twig, $this->writer);
        $entry = EntryTargets::load($entryId, $siteId);
        $hardDelete = (bool) ($settings['hardDelete'] ?? false);

        if ($context->dryRun) {
            return [
                'dryRun' => true,
                'entryId' => $entry->id,
                'hardDelete' => $hardDelete,
                'deleted' => false,
            ];
        }

        if (!Elements::deleteElement($entry, $hardDelete)) {
            throw new RuntimeException("Failed to delete entry #{$entry->id}.");
        }

        return [
            'entryId' => $entry->id,
            'hardDelete' => $hardDelete,
            'deleted' => true,
        ];
    }
}
