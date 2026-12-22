<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\FieldValueCast;
use aodihis\craftpipeline\Data\RunContext;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Drafts;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Container\Attributes\Singleton;
use RuntimeException;

/**
 * Applies rendered fields to an entry and saves it as a draft or published.
 */
#[Singleton]
final class EntryWriter
{
    public function __construct(
        private readonly Twig $twig,
        private readonly FieldNormalizer $normalizer,
    ) {}

    /**
     * Renders title, enabled state and custom field templates once against the run context.
     *
     * @param array<string, mixed> $settings
     * @return array{title: ?string, enabled: ?bool, fields: array<string, mixed>}
     */
    public function render(array $settings, RunContext $context): array
    {
        return [
            'title' => is_string($settings['title'] ?? null) ? $this->twig->render($settings['title'], $context) : null,
            'enabled' => is_bool($settings['enabled'] ?? null) ? $settings['enabled'] : null,
            'fields' => is_array($settings['fields'] ?? null)
                ? $this->twig->renderValues($settings['fields'], $context)
                : [],
        ];
    }

    /** @param array{title: ?string, enabled: ?bool, fields: array<string, mixed>} $rendered */
    public function apply(Entry $entry, array $rendered): void
    {
        if ($rendered['title'] !== null) {
            $entry->title = $rendered['title'];
        }

        if ($rendered['enabled'] !== null) {
            $entry->enabled = $rendered['enabled'];
        }

        if ($rendered['fields'] !== []) {
            $entry->setFieldValues($this->normalizer->forEntry($entry, $rendered['fields']));
        }
    }

    /** @return array{entryId: int|null, draftId: int|null} */
    public function saveDraft(Entry $entry, ?int $authorId = null): array
    {
        if (!Drafts::saveElementAsDraft($entry, $authorId)) {
            $this->failSave($entry);
        }

        return ['entryId' => $entry->id, 'draftId' => $entry->draftId];
    }

    /** @return array{entryId: int|null, draftId: int|null} */
    public function save(Entry $entry): array
    {
        if (!Elements::saveElement($entry)) {
            $this->failSave($entry);
        }

        return ['entryId' => $entry->id, 'draftId' => $entry->draftId];
    }

    /**
     * @param array<string, mixed> $settings
     * @param array{title: ?string, enabled: ?bool, fields: array<string, mixed>} $rendered
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public function dryRunPayload(?int $entryId, array $settings, array $rendered, array $extra = []): array
    {
        $payload = [
            'entryId' => $entryId,
            'draftId' => null,
            'dryRun' => true,
            'action' => (bool) ($settings['publish'] ?? false) ? 'publish' : 'draft',
            ...$extra,
            'title' => $rendered['title'],
            'fields' => $rendered['fields'],
        ];

        if ($rendered['enabled'] !== null) {
            $payload['enabled'] = $rendered['enabled'];
        }

        return $payload;
    }

    public function positiveInt(mixed $value): ?int
    {
        return FieldValueCast::positiveInt($value);
    }

    private function failSave(Entry $entry): never
    {
        $errors = implode(' ', $entry->errors()->all());

        throw new RuntimeException($errors !== '' ? $errors : 'Could not save entry.');
    }
}
