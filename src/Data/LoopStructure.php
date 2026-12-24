<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Steps\LoopEndStep;
use aodihis\craftpipeline\Steps\LoopStartStep;
use RuntimeException;

/**
 * Validates and locates paired loopStart/loopEnd boundaries in a step list.
 */
final class LoopStructure
{
    /**
     * Returns an error message when loopStart/loopEnd steps are unpaired or nested.
     *
     * @param list<array{type?: mixed}> $steps
     */
    public static function validate(array $steps): ?string
    {
        $inLoop = false;

        foreach ($steps as $step) {
            $type = $step['type'] ?? null;

            if ($type === LoopStartStep::type()) {
                if ($inLoop) {
                    return 'Nested loops are not supported.';
                }

                $inLoop = true;

                continue;
            }

            if ($type !== LoopEndStep::type()) {
                continue;
            }

            if (!$inLoop) {
                return 'Loop end must follow a loop start.';
            }

            $inLoop = false;
        }

        return $inLoop ? 'Loop start must have a matching loop end.' : null;
    }

    /** @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps */
    public static function endPosition(array $steps, int $startPosition): int
    {
        $count = count($steps);

        for ($index = $startPosition + 1; $index < $count; $index++) {
            if ($steps[$index]['type'] === LoopEndStep::type()) {
                return $index;
            }
        }

        throw new RuntimeException('Loop start has no matching loop end.');
    }

    /**
     * Returns the top-level step index to resume from for a failed step handle,
     * backing up to the enclosing loopStart when the failed step is inside a loop.
     *
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
     */
    public static function resumeStartIndex(array $steps, string $failedHandle): ?int
    {
        $loopStart = null;

        foreach ($steps as $index => $step) {
            if ($step['type'] === LoopStartStep::type()) {
                $loopStart = $index;
            }

            if ($step['handle'] === $failedHandle) {
                return $loopStart ?? $index;
            }

            if ($step['type'] === LoopEndStep::type()) {
                $loopStart = null;
            }
        }

        return null;
    }
}
