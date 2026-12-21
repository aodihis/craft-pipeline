<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\EntryTargets;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\EntryWriter;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Drafts;
use InvalidArgumentException;
use Throwable;

/**
 * Writes mapped fields to one or more entries, saved as drafts by default.
 */
final class UpdateEntryStep implements Step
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
        $entries = $settings['entries'] ?? null;

        if (!in_array($entries, [null, ''], strict: true)) {
            return $this->updateMany($entries, $context, $settings);
        }

        $entry = EntryTargets::load($this->resolveEntryId($settings['entry'] ?? null, $context));

        return $this->writeEntry($entry, $context, $settings);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function updateMany(mixed $target, RunContext $context, array $settings): array
    {
        $results = [];

        foreach (EntryTargets::entryIds($target, $context, $this->writer) as $entryId) {
            $entry = EntryTargets::load($entryId);
            $results[] = $this->writeEntry($entry, $context->withEntry($entry), $settings);
        }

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

    private function resolveEntryId(mixed $value, RunContext $context): int
    {
        $trimmed = is_string($value) ? trim($value) : $value;

        if (in_array($trimmed, [null, ''], strict: true)) {
            return $context->entryId ?? throw new InvalidArgumentException('Target entry ID is required.');
        }

        $rendered = is_string($value) ? trim($this->twig->render($value, $context)) : $value;

        return (
            $this->writer->positiveInt($rendered) ?? throw new InvalidArgumentException(
                'Target entry ID must be a positive integer.',
            )
        );
    }
}
