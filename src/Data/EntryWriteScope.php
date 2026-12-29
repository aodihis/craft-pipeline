<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Steps\CreateEntryStep;
use aodihis\craftpipeline\Steps\UpdateEntryStep;

/**
 * Normalized entry-write step target used to detect pipeline trigger overlap.
 */
final readonly class EntryWriteScope
{
    /**
     * @param list<TriggerType> $triggerTypes
     */
    public function __construct(
        public int $stepIndex,
        public string $handle,
        public array $triggerTypes,
        public EntryStepTarget $target,
    ) {}

    /**
     * @param list<array{handle: string, type: string, settings?: array<string, mixed>}> $steps
     * @param list<EntryTriggerScope> $ownTriggers
     * @return list<self>
     */
    public static function forSteps(array $steps, array $ownTriggers): array
    {
        $writes = [];

        foreach ($steps as $index => $step) {
            $settings = $step['settings'] ?? [];

            if (!(bool) ($settings['publish'] ?? false)) {
                continue;
            }

            $scopes = match ($step['type']) {
                CreateEntryStep::type() => [self::forCreate($index, $step['handle'], $settings)],
                UpdateEntryStep::type() => self::forUpdate($index, $step['handle'], $settings, $ownTriggers),
                default => [],
            };

            array_push($writes, ...$scopes);
        }

        return $writes;
    }

    public function overlaps(EntryTriggerScope $trigger): bool
    {
        return (
            in_array($trigger->type, $this->triggerTypes, strict: true)
            && $trigger->matchesIds($this->target->sections, $this->target->entryTypes, $this->target->sites)
        );
    }

    /** @param array<string, mixed> $settings */
    private static function forCreate(int $stepIndex, string $handle, array $settings): self
    {
        return new self(
            stepIndex: $stepIndex,
            handle: $handle,
            triggerTypes: [TriggerType::EntryCreated, TriggerType::EntrySaved],
            target: EntryStepTarget::forCreate($settings),
        );
    }

    /**
     * @param array<string, mixed> $settings
     * @param list<EntryTriggerScope> $ownTriggers
     * @return list<self>
     */
    private static function forUpdate(int $stepIndex, string $handle, array $settings, array $ownTriggers): array
    {
        $triggerTypes = ($settings['enabled'] ?? null) === false
            ? [TriggerType::EntrySaved, TriggerType::EntryRemoved]
            : [TriggerType::EntrySaved];

        $target = EntryStepTarget::forUpdate($settings);

        if (!self::inheritsOwnTriggers($target, $settings, $ownTriggers)) {
            return [new self($stepIndex, $handle, $triggerTypes, $target)];
        }

        return array_map(
            static fn(EntryTriggerScope $trigger): self => new self(
                stepIndex: $stepIndex,
                handle: $handle,
                triggerTypes: $triggerTypes,
                target: new EntryStepTarget(
                    sections: $trigger->sections,
                    entryTypes: $trigger->entryTypes,
                    sites: $target->sites !== [] ? $target->sites : $trigger->sites,
                ),
            ),
            $ownTriggers,
        );
    }

    /**
     * @param array<string, mixed> $settings
     * @param list<EntryTriggerScope> $ownTriggers
     */
    private static function inheritsOwnTriggers(EntryStepTarget $target, array $settings, array $ownTriggers): bool
    {
        $targets = [$target->sections, $target->entryTypes, $settings['entry'] ?? null, $settings['entries'] ?? null];

        return $ownTriggers !== [] && array_all($targets, self::isBlank(...));
    }

    private static function isBlank(mixed $value): bool
    {
        return is_string($value) ? trim($value) === '' : in_array($value, [null, []], strict: true);
    }
}
