<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\RunStep;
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

        return match (true) {
            $run->status === RunStatus::Waiting => self::waitingProgress($run, $completed, $total),
            $total !== null => self::linearProgress($completed, $total, $runningHandle),
            default => self::indeterminateProgress($completed, $runningHandle),
        };
    }

    /** @return array{0: int, 1: ?string} */
    private static function stepSummary(Run $run): array
    {
        $running = $run->steps->first(static fn(RunStep $step): bool => $step->status === RunStatus::Running->value);

        $completed = $run
            ->steps
            ->filter(static fn(RunStep $step): bool => !in_array(
                $step->status,
                [RunStatus::Running->value, RunStatus::Waiting->value],
                strict: true,
            ))
            ->count();

        return [$completed, $running?->handle];
    }

    /** @return array{label: string, percent: ?int} */
    private static function waitingProgress(Run $run, int $completed, ?int $total): array
    {
        $waiting = $run->steps->first(static fn(RunStep $step): bool => $step->status === RunStatus::Waiting->value);
        $resumeAt = is_string($waiting?->output['resumeAt'] ?? null) ? $waiting->output['resumeAt'] : null;

        return [
            'label' => $resumeAt !== null ? "Waiting until {$resumeAt}…" : 'Waiting to resume…',
            'percent' => $total !== null ? (int) min(100, round(($completed / $total) * 100)) : null,
        ];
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
