<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Steps\RunPipelineStep;

/**
 * Extracts static runPipeline targets for save-time cycle detection.
 */
final readonly class PipelineCallScope
{
    public function __construct(
        public int $stepIndex,
        public string $handle,
        public int $targetId,
    ) {}

    /** @return array<string, int> */
    public static function uidMap(): array
    {
        return Pipeline::query()
            ->pluck('id', 'uid')
            ->map(static fn(mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @param list<array{handle: string, type: string, settings?: array<string, mixed>}> $steps
     * @param array<string, int> $uidToId
     * @return list<self>
     */
    public static function forSteps(array $steps, array $uidToId): array
    {
        $calls = [];

        foreach ($steps as $index => $step) {
            if ($step['type'] !== RunPipelineStep::type()) {
                continue;
            }

            $targetId = self::resolveStaticTargetId($step['settings']['pipeline'] ?? null, $uidToId);

            if ($targetId !== null) {
                $calls[] = new self($index, $step['handle'], $targetId);
            }
        }

        return $calls;
    }

    /** @param list<self> $calls */
    public static function firstForTarget(array $calls, ?int $targetId): ?self
    {
        return $targetId !== null
            ? array_find($calls, static fn(self $call): bool => $call->targetId === $targetId)
            : null;
    }

    /** @param array<string, int> $uidToId */
    private static function resolveStaticTargetId(mixed $raw, array $uidToId): ?int
    {
        $id = FieldValueCast::positiveInt($raw);

        if ($id !== null) {
            return $id;
        }

        if (!is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return $trimmed !== '' && !PipelineRef::isTwig($trimmed) ? $uidToId[$trimmed] ?? null : null;
    }
}
