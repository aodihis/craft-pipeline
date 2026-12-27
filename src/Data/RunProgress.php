<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Steps\LoopStartStep;

/**
 * Summarizes live execution progress for in-progress runs.
 */
final class RunProgress
{
    /**
     * Builds a status label and optional completion percentage for active runs.
     *
     * @return array{label: string, percent: ?int}|null
     */
    public static function forRun(Run $run): ?array
    {
        if (!$run->status->isInProgress()) {
            return null;
        }

        if ($run->status === RunStatus::Queued) {
            return [
                'label' => 'Queued — waiting for the queue worker to start…',
                'percent' => null,
            ];
        }

        [$completed, $runningHandle] = self::stepSummary($run);
        $total = self::linearTotal($run);

        return $total !== null
            ? self::linearProgress($completed, $total, $runningHandle)
            : self::indeterminateProgress($completed, $runningHandle);
    }

    /** @return array{0: int, 1: ?string} */
    private static function stepSummary(Run $run): array
    {
        $completed = 0;
        $runningHandle = null;

        foreach ($run->steps as $step) {
            if ($step->status === RunStatus::Running->value) {
                $runningHandle = $step->handle;

                continue;
            }

            $completed++;
        }

        return [$completed, $runningHandle];
    }

    private static function linearTotal(Run $run): ?int
    {
        $steps = $run->pipeline?->steps;

        if (!is_array($steps) || $steps === []) {
            return null;
        }

        $hasLoops = array_any(
            $steps,
            static fn(array $step): bool => ($step['type'] ?? null) === LoopStartStep::type(),
        );

        return $hasLoops ? null : count($steps);
    }

    /** @return array{label: string, percent: int} */
    private static function linearProgress(int $completed, int $total, ?string $runningHandle): array
    {
        $percent = (int) min(100, round(($completed / $total) * 100));
        $stepNumber = min($completed + 1, $total);

        $label = $runningHandle !== null
            ? 'Running step ' . $stepNumber . ' of ' . $total . ' — ' . $runningHandle
            : 'Completed ' . $completed . ' of ' . $total . ' steps…';

        return ['label' => $label, 'percent' => $percent];
    }

    /** @return array{label: string, percent: null} */
    private static function indeterminateProgress(int $completed, ?string $runningHandle): array
    {
        $unit = $completed === 1 ? 'step' : 'steps';

        $label = $runningHandle !== null
            ? $completed . ' ' . $unit . ' completed — running ' . $runningHandle
            : 'Running… (' . $completed . ' ' . $unit . ' completed)';

        return ['label' => $label, 'percent' => null];
    }
}
