<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\EntryQueryCriteria;
use aodihis\craftpipeline\Data\FieldValueCast;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\EntryWriter;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Element\Queries\EntryQuery;
use CraftCms\Cms\Entry\Elements\Entry;
use InvalidArgumentException;

/**
 * Queries entries by section, type and criteria with a required limit.
 */
final class FindEntriesStep implements Step
{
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

        foreach (EntryQueryCriteria::resolve($settings, $this->twig, $context) as $key => $value) {
            $arg =
                $key === 'relatedTo' && (is_string($value) || is_int($value)) ? FieldValueCast::toIds($value) : $value;

            $query->{$key}($arg);
        }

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
        $sectionIds = EntryQueryCriteria::sectionIds($settings, $this->writer);

        if ($sectionIds !== []) {
            $query->sectionId($sectionIds);
        }

        $typeIds = EntryQueryCriteria::entryTypeIds($settings, $this->writer);

        if ($typeIds !== []) {
            $query->typeId($typeIds);
        }

        $siteId = $this->writer->positiveInt($settings['siteId'] ?? null);

        if ($siteId !== null) {
            $query->siteId($siteId);
        }

        $status = $settings['status'] ?? null;

        if ($status !== null && $status !== '') {
            $query->status($status === 'any' ? null : $status);
        }
    }
}
