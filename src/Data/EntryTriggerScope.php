<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;

/**
 * Normalized entry trigger filters used to detect pipeline trigger overlap.
 */
final readonly class EntryTriggerScope
{
    private const array ENTRY_TRIGGERS = [
        TriggerType::EntryCreated,
        TriggerType::EntrySaved,
        TriggerType::EntryRemoved,
    ];

    /**
     * @param list<int> $sections
     * @param list<int> $entryTypes
     * @param list<int> $sites
     */
    public function __construct(
        public int $index,
        public TriggerType $type,
        public array $sections,
        public array $entryTypes,
        public array $sites,
    ) {}

    /**
     * @param list<array{id?: int|null, type: TriggerType|string, settings: array<string, mixed>}> $triggers
     * @return list<self>
     */
    public static function fromArray(array $triggers): array
    {
        $scopes = [];

        foreach ($triggers as $index => $trigger) {
            $scope = self::make($index, $trigger['type'], $trigger['settings']);

            if ($scope !== null) {
                $scopes[] = $scope;
            }
        }

        return $scopes;
    }

    /** @return list<self> */
    public static function fromPipeline(Pipeline $pipeline): array
    {
        $triggers = $pipeline->triggers->map(static fn(Trigger $trigger): array => [
            'type' => $trigger->type,
            'settings' => $trigger->settings ?? [],
        ])->all();

        return self::fromArray(array_values($triggers));
    }

    /**
     * @param list<int> $sections
     * @param list<int> $entryTypes
     * @param list<int> $sites
     */
    public function matchesIds(array $sections, array $entryTypes, array $sites): bool
    {
        return (
            self::idsOverlap($sections, $this->sections)
            && self::idsOverlap($entryTypes, $this->entryTypes)
            && self::idsOverlap($sites, $this->sites)
        );
    }

    /**
     * @param list<int> $left
     * @param list<int> $right
     */
    private static function idsOverlap(array $left, array $right): bool
    {
        return $left === [] || $right === [] || array_intersect($left, $right) !== [];
    }

    /** @param array<string, mixed> $settings */
    private static function make(int $index, TriggerType|string $type, array $settings): ?self
    {
        if (!$type instanceof TriggerType || !in_array($type, self::ENTRY_TRIGGERS, strict: true)) {
            return null;
        }

        return new self(
            index: $index,
            type: $type,
            sections: self::intList($settings['sections'] ?? null),
            entryTypes: self::intList($settings['entryTypes'] ?? null),
            sites: self::intList($settings['sites'] ?? null),
        );
    }

    /** @return list<int> */
    private static function intList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $ids = [];

        foreach ($value as $item) {
            $id = FieldValueCast::positiveInt($item);

            if ($id !== null) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }
}
