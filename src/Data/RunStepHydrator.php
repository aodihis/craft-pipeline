<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\RunStep;

/**
 * Extracts and hydrates prior RunStep records when retrying or resuming runs.
 */
final class RunStepHydrator
{
    /**
     * @param iterable<RunStep> $steps
     * @return array{array<string, array<string, mixed>>, array<string, mixed>}
     */
    public static function collectBeforeFailure(iterable $steps, int $failedStepId): array
    {
        $outputs = [];
        $inputs = [];

        foreach ($steps as $step) {
            if ($step->id === $failedStepId) {
                break;
            }

            if (!in_array($step->status, [RunStatus::Succeeded->value, 'skipped'], strict: true)) {
                continue;
            }

            if (is_array($step->output)) {
                $outputs[$step->handle] = $step->output;
            }

            $inputs[$step->handle] = $step->input;
        }

        return [$outputs, $inputs];
    }

    public static function hydrateWaitingStep(
        RunStep $step,
        string $resumeAfterHandle,
        ?string $type,
        RunContext $context,
    ): void {
        if ($step->handle === $resumeAfterHandle && $step->status === RunStatus::Waiting->value) {
            $output = is_array($step->output) ? $step->output : [];
            $output['resumedAt'] = now()->toIso8601String();

            $step->update(['status' => RunStatus::Succeeded->value, 'output' => $output]);
            $context->setOutput($step->handle, $output, $type);

            return;
        }

        if (
            in_array($step->status, [RunStatus::Succeeded->value, 'skipped'], strict: true) && is_array($step->output)
        ) {
            $context->setOutput($step->handle, $step->output, $type);
        }
    }
}
