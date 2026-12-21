<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\EntryTargets;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\EntryWriter;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Element\Queries\EntryQuery;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Fields;
use InvalidArgumentException;

/**
 * Queries entries by section, type and criteria with a required limit.
 */
final class FindEntriesStep implements Step
{
    private const array ALLOWED_CRITERIA = ['search', 'slug', 'title', 'authorId'];

    public function __construct(
        private readonly Twig $twig,
        private readonly EntryWriter $writer,
    ) {}

    public static function type(): string
    {
        return 'findEntries';
    }

    public static function label(): string
    {
        return 'Find entries';
    }

    public function run(RunContext $context, array $settings): array
    {
        $limit = $this->writer->positiveInt($settings['limit'] ?? null);

        if ($limit === null) {
            throw new InvalidArgumentException('Limit is required and must be a positive integer.');
        }

        $query = Entry::find()->limit($limit);

        $this->applyScope($query, $settings);
        $this->applyCriteria($query, $settings['criteria'] ?? null, $context);

        /** @var list<Entry> $entries */
        $entries = $query->all();

        return [
            'entries' => array_map(static fn(Entry $entry): array => [
                'id' => $entry->id,
                'title' => $entry->title,
                'slug' => $entry->slug,
                'sectionId' => $entry->sectionId,
                'typeId' => $entry->typeId,
                'siteId' => $entry->siteId,
            ], $entries),
            'ids' => array_map(static fn(Entry $entry): int => (int) $entry->id, $entries),
            'count' => count($entries),
        ];
    }

    /**
     * @param EntryQuery<Entry> $query
     * @param array<string, mixed> $settings
     */
    private function applyScope(EntryQuery $query, array $settings): void
    {
        if ($this->hasSetting($settings, 'section')) {
            $query->sectionId(EntryTargets::sectionId(
                $settings['section'],
                $this->writer->positiveInt($settings['section']),
            ));
        }

        if ($this->hasSetting($settings, 'entryType')) {
            $query->typeId(EntryTargets::entryTypeId(
                $settings['entryType'],
                $this->writer->positiveInt($settings['entryType']),
            ));
        }

        $siteId = $this->writer->positiveInt($settings['siteId'] ?? null);

        if ($siteId !== null) {
            $query->siteId($siteId);
        }

        if ($this->hasSetting($settings, 'status')) {
            $query->status($settings['status'] === 'any' ? null : $settings['status']);
        }
    }

    /** @param array<string, mixed> $settings */
    private function hasSetting(array $settings, string $key): bool
    {
        return array_key_exists($key, $settings) && !in_array($settings[$key], [null, ''], strict: true);
    }

    /** @param EntryQuery<Entry> $query */
    private function applyCriteria(EntryQuery $query, mixed $criteria, RunContext $context): void
    {
        $values = is_array($criteria) ? $this->twig->renderValues($criteria, $context) : [];

        foreach ($values as $key => $value) {
            if (!$this->isAllowedCriterion((string) $key)) {
                throw new InvalidArgumentException("Unsupported entry query criterion: {$key}.");
            }

            $query->{$key}($value);
        }
    }

    private function isAllowedCriterion(string $key): bool
    {
        return in_array($key, self::ALLOWED_CRITERIA, strict: true) || Fields::getFieldByHandle($key) !== null;
    }
}
