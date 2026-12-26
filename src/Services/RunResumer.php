<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\LoopStructure;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\RunStep;
use Illuminate\Container\Attributes\Scoped;

/**
 * Seeds a resumed run with prior step outputs and skipped step records.
 */
#[Scoped]
final class RunResumer
{
    /**
     * Copies prior succeeded outputs into the run context and records skipped steps.
     *
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
     */
    public function seed(Run $run, RunContext $context, array $steps, Run $resumeFrom): ?int
    {
        $previousSteps = $resumeFrom->steps()->orderBy('position')->orderBy('id')->get();

        $failed = $previousSteps->first(static fn(RunStep $step): bool => $step->status === RunStatus::Failed->value);

        if (!$failed instanceof RunStep) {
            return null;
        }

        $startIndex = LoopStructure::resumeStartIndex($steps, $failed->handle);

        if ($startIndex === null) {
            return null;
        }

        [$priorOutputs, $priorInputs] = self::collectPriorStepData($previousSteps, $failed->id);

        for ($index = 0; $index < $startIndex; $index++) {
            $definition = $steps[$index];
            $handle = $definition['handle'];
            $output = $priorOutputs[$handle] ?? null;

            if (is_array($output)) {
                $context->setOutput($handle, $output, $definition['type']);
            }

            $run->steps()->create([
                'handle' => $handle,
                'position' => $index,
                'status' => 'skipped',
                'durationMs' => 0,
                'input' => $priorInputs[$handle] ?? $definition['settings'],
                'output' => $output,
            ]);
        }

        return $startIndex;
    }

    /**
     * @param iterable<RunStep> $steps
     * @return array{array<string, array<string, mixed>>, array<string, mixed>}
     */
    private static function collectPriorStepData(iterable $steps, int $failedStepId): array
    {
        $outputs = [];
        $inputs = [];

        foreach ($steps as $step) {
            if ($step->id === $failedStepId) {
                break;
            }

            if ($step->status !== RunStatus::Succeeded->value && $step->status !== 'skipped') {
                continue;
            }

            if (is_array($step->output)) {
                $outputs[$step->handle] = $step->output;
            }

            $inputs[$step->handle] = $step->input;
        }

        return [$outputs, $inputs];
    }
}
