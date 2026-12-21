<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\EntryWriter;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Drafts;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Writes mapped fields to an existing entry, saved as a draft by default.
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
        $entryId = $this->resolveEntryId($settings['entry'] ?? null, $context);
        $entry = Entry::find()->id($entryId)->status(null)->one();

        if (!$entry instanceof Entry) {
            throw new RuntimeException("Entry {$entryId} was not found.");
        }

        $rendered = $this->writer->render($settings, $context);
        $publish = (bool) ($settings['publish'] ?? false);

        if ($context->dryRun) {
            return $this->writer->dryRunPayload($entry->id, $settings, $rendered);
        }

        if ($publish) {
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
        $hasExplicit = $value !== null && (!is_string($value) || trim($value) !== '');

        if (!$hasExplicit) {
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
