<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\CraftLookup;
use aodihis\craftpipeline\Data\EntryTargets;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\EntryWriter;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Drafts;
use Throwable;

/**
 * Writes mapped fields to one or more entries, saved as drafts by default.
 */
final class UpdateEntryStep extends BaseStep
{
    public function __construct(
        private readonly Twig $twig,
        private readonly EntryWriter $writer,
    ) {}

    public static function type(): string
    {
        return 'updateEntry';
    }

    public static function label(): string
    {
        return 'Update entry';
    }

    public function run(RunContext $context, array $settings): array
    {
        $siteId = $this->writer->positiveInt($settings['siteId'] ?? null) ?? $context->entry?->siteId;
        $entries = $settings['entries'] ?? null;

        if ($entries !== null && $entries !== '') {
            return $this->updateMany($entries, $context, $settings, $siteId);
        }

        $entryId = CraftLookup::targetEntryId($settings['entry'] ?? null, $context, $this->twig, $this->writer);

        return $this->writeEntry(EntryTargets::load($entryId, $siteId), $context, $settings);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function updateMany(mixed $target, RunContext $context, array $settings, ?int $siteId): array
    {
        $entryIds = EntryTargets::entryIds($target, $context, $this->writer);

        $results = array_map(
            fn(Entry $entry): array => $this->writeEntry($entry, $context->withEntry($entry), $settings),
            EntryTargets::loadMany($entryIds, $siteId),
        );

        return [
            'entryIds' => array_column($results, 'entryId'),
            'draftIds' => array_column($results, 'draftId'),
            'count' => count($results),
            'results' => $results,
        ];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function writeEntry(Entry $entry, RunContext $context, array $settings): array
    {
        $rendered = $this->writer->render($settings, $context);

        if ($context->dryRun) {
            return $this->writer->dryRunPayload($entry->id, $settings, $rendered);
        }

        if ((bool) ($settings['publish'] ?? false)) {
            $this->writer->apply($entry, $rendered);

            return $this->writer->save($entry);
        }

        $authorId = $this->writer->positiveInt($settings['authorId'] ?? null) ?? $entry->getAuthorId();
        $draft = Drafts::createDraft($entry, $authorId);

        try {
            $this->writer->apply($draft, $rendered);

            return $this->writer->save($draft);
        } catch (Throwable $exception) {
            Drafts::discardDraft($draft);

            throw $exception;
        }
    }
}
