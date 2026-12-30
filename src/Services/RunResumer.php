<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\LoopStructure;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Data\RunStepHydrator;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\RunStep;
use Illuminate\Container\Attributes\Scoped;
use RuntimeException;

/**
 * Seeds a resumed run with prior step outputs and skipped step records.
 */
#[Scoped]
final class RunResumer
{
    /**
     * Resolves the starting step index and run-step position for normal, retry or delayed runs.
     *
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
     * @return array{0: int, 1: int}
     */
    public function resolveStart(Run $run, RunContext $context, array $steps, Run|string|null $resume = null): array
    {
        if (is_string($resume)) {
            $seeded = $this->seedWaiting($run, $context, $steps, $resume) ?? throw new RuntimeException(
                'Delay step no longer exists in the pipeline.',
            );

            return [$seeded['stepIndex'], $seeded['position']];
        }

        if ($resume instanceof Run) {
            $startIndex = $this->seed($run, $context, $steps, $resume) ?? throw new RuntimeException(
                'Failed step no longer exists in the pipeline.',
            );

            return [$startIndex, $startIndex];
        }

        return [0, 0];
    }

    /**
     * Copies prior succeeded outputs into the run context and records skipped steps.
     *
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
     */
    public function seed(Run $run, RunContext $context, array $steps, Run $resumeFrom): ?int
    {
        $previousSteps = $resumeFrom->steps()->orderBy('position')->orderBy('id')->get();
        $failed = $previousSteps->first(static fn(RunStep $step): bool => $step->status === RunStatus::Failed->value);
        $startIndex = $failed instanceof RunStep ? LoopStructure::resumeStartIndex($steps, $failed->handle) : null;

        if (!$failed instanceof RunStep || $startIndex === null) {
            return null;
        }

        [$priorOutputs, $priorInputs] = RunStepHydrator::collectBeforeFailure($previousSteps, $failed->id);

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
     * Hydrates prior outputs from a waiting run and marks its delay step succeeded.
     *
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
     * @return array{stepIndex: int, position: int}|null
     */
    public function seedWaiting(Run $run, RunContext $context, array $steps, string $resumeAfterHandle): ?array
    {
        $delayIndex = array_search($resumeAfterHandle, array_column($steps, 'handle'), strict: true);

        if (!is_int($delayIndex)) {
            return null;
        }

        $typesByHandle = array_column($steps, 'type', 'handle');
        $existingSteps = $run->steps()->orderBy('position')->orderBy('id')->get();

        foreach ($existingSteps as $step) {
            RunStepHydrator::hydrateWaitingStep(
                $step,
                $resumeAfterHandle,
                $typesByHandle[$step->handle] ?? null,
                $context,
            );
        }

        $maxPosition = $existingSteps->max('position');

        return [
            'stepIndex' => $delayIndex + 1,
            'position' => is_numeric($maxPosition) ? (int) $maxPosition + 1 : 0,
        ];
    }
}
