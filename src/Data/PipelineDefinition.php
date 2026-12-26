<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use InvalidArgumentException;

/**
 * Validated pipeline name, triggers and steps ready for persistence.
 */
final readonly class PipelineDefinition
{
    public const string HANDLE_PATTERN = NodeDefinition::HANDLE_PATTERN;

    /**
     * @param list<array{id: int|null, handle: string, type: TriggerType, settings: array<string, mixed>}> $triggers
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
     */
    private function __construct(
        public string $name,
        public bool $enabled,
        public array $triggers,
        public array $steps,
    ) {}

    /**
     * @param array{
     *     name: string,
     *     enabled?: bool,
     *     triggers: list<array{id?: int|null, handle?: string|null, type: string, settings?: array<string, mixed>|null}>,
     *     steps: list<array{handle: string, type: string, settings?: array<string, mixed>|null}>,
     * } $data
     */
    public static function fromArray(array $data): self
    {
        $name = trim($data['name']);

        if ($name === '') {
            throw new InvalidArgumentException('Pipeline name is required.');
        }

        $seen = [];
        $triggers = self::normalizeTriggers($data['triggers'], $seen);
        $steps = self::normalizeSteps($data['steps'], $seen);

        return new self(
            name: $name,
            enabled: (bool) ($data['enabled'] ?? true),
            triggers: array_map(static fn(TriggerDefinition $trigger): array => $trigger->toArray(), $triggers),
            steps: array_map(static fn(StepDefinition $step): array => $step->toArray(), $steps),
        );
    }

    /**
     * @param list<array{id?: int|null, handle?: string|null, type: string, settings?: array<string, mixed>|null}> $triggers
     * @param list<string> $seen
     * @return list<TriggerDefinition>
     */
    private static function normalizeTriggers(array $triggers, array &$seen): array
    {
        if ($triggers === []) {
            throw new InvalidArgumentException('At least one trigger is required.');
        }

        $normalized = [];

        foreach ($triggers as $trigger) {
            $normalized[] = TriggerDefinition::fromArray($trigger, $seen);
        }

        return $normalized;
    }

    /**
     * @param list<array{handle: string, type: string, settings?: array<string, mixed>|null}> $steps
     * @param list<string> $seen
     * @return list<StepDefinition>
     */
    private static function normalizeSteps(array $steps, array &$seen): array
    {
        $normalized = [];

        foreach ($steps as $step) {
            $normalized[] = StepDefinition::fromArray($step, $seen);
        }

        $stepArrays = array_map(static fn(StepDefinition $step): array => $step->toArray(), $normalized);
        $loopError = LoopStructure::validate($stepArrays);

        if ($loopError !== null) {
            throw new InvalidArgumentException($loopError);
        }

        return $normalized;
    }
}
