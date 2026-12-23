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
    public const string HANDLE_PATTERN = '/^[A-Za-z_]\w*$/';

    /**
     * @param list<array{id: int|null, type: TriggerType, settings: array<string, mixed>}> $triggers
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
     *     triggers: list<array{id?: int|null, type: string, settings?: array<string, mixed>|null}>,
     *     steps: list<array{handle: string, type: string, settings?: array<string, mixed>|null}>,
     * } $data
     */
    public static function fromArray(array $data): self
    {
        $name = trim($data['name']);

        if ($name === '') {
            throw new InvalidArgumentException('Pipeline name is required.');
        }

        return new self(
            name: $name,
            enabled: (bool) ($data['enabled'] ?? true),
            triggers: self::normalizeTriggers($data['triggers']),
            steps: self::normalizeSteps($data['steps']),
        );
    }

    /**
     * @param list<array{id?: int|null, type: string, settings?: array<string, mixed>|null}> $triggers
     * @return list<array{id: int|null, type: TriggerType, settings: array<string, mixed>}>
     */
    private static function normalizeTriggers(array $triggers): array
    {
        if ($triggers === []) {
            throw new InvalidArgumentException('At least one trigger is required.');
        }

        return array_map(static function (array $trigger): array {
            $type = TriggerType::tryFrom($trigger['type']) ?? throw new InvalidArgumentException(
                "Unknown trigger type: {$trigger['type']}.",
            );

            $id = $trigger['id'] ?? null;

            return [
                'id' => is_int($id) ? $id : null,
                'type' => $type,
                'settings' => is_array($trigger['settings'] ?? null) ? $trigger['settings'] : [],
            ];
        }, $triggers);
    }

    /**
     * @param list<array{handle: string, type: string, settings?: array<string, mixed>|null}> $steps
     * @return list<array{handle: string, type: string, settings: array<string, mixed>}>
     */
    private static function normalizeSteps(array $steps): array
    {
        $seen = [];
        $normalized = [];

        foreach ($steps as $step) {
            $handle = $step['handle'];

            if (preg_match(self::HANDLE_PATTERN, $handle) !== 1) {
                throw new InvalidArgumentException("Invalid step handle: {$handle}.");
            }

            if (in_array($handle, $seen, strict: true)) {
                throw new InvalidArgumentException("Duplicate step handle: {$handle}.");
            }

            $seen[] = $handle;

            $normalized[] = [
                'handle' => $handle,
                'type' => $step['type'],
                'settings' => is_array($step['settings'] ?? null) ? $step['settings'] : [],
            ];
        }

        $loopError = LoopStructure::validate($normalized);

        if ($loopError !== null) {
            throw new InvalidArgumentException($loopError);
        }

        return $normalized;
    }
}
