<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\LoopStructure;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Steps\LoopStartStep;
use Closure;
use Illuminate\Container\Attributes\Scoped;
use RuntimeException;

/**
 * Runs a pipeline's steps, repeating paired loopStart/loopEnd blocks over their items.
 */
#[Scoped]
final class LoopRunner
{
    /**
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
     * @param Closure(array{handle: string, type: string, settings: array<string, mixed>}): array<string, mixed> $executeStep
     */
    public function runSteps(RunContext $context, array $steps, Closure $executeStep): void
    {
        $error = LoopStructure::validate($steps);

        if ($error !== null) {
            throw new RuntimeException($error);
        }

        $count = count($steps);
        $position = 0;

        while ($position < $count) {
            $definition = $steps[$position];

            if ($definition['type'] === LoopStartStep::type()) {
                $endPosition = LoopStructure::endPosition($steps, $position);
                $body = array_slice($steps, $position + 1, $endPosition - $position - 1);

                $this->runLoop($context, $definition, $body, $steps[$endPosition], $executeStep);
                $position = $endPosition + 1;

                continue;
            }

            $executeStep($definition);

            if ($context->isStopped() || $context->isSuspended()) {
                break;
            }

            $position++;
        }
    }

    /**
     * @param array{handle: string, type: string, settings: array<string, mixed>} $startStep
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $bodySteps
     * @param array{handle: string, type: string, settings: array<string, mixed>} $endStep
     * @param Closure(array{handle: string, type: string, settings: array<string, mixed>}): array<string, mixed> $executeStep
     */
    private function runLoop(
        RunContext $context,
        array $startStep,
        array $bodySteps,
        array $endStep,
        Closure $executeStep,
    ): void {
        $startOutput = $executeStep($startStep);
        $items = is_array($startOutput['items'] ?? null) ? array_values($startOutput['items']) : [];
        $total = count($items);
        $completed = 0;
        $skipped = 0;

        try {
            foreach ($items as $index => $item) {
                $context->loop = [
                    'item' => $item,
                    'index' => $index,
                    'count' => $total,
                    'first' => $index === 0,
                    'last' => $index === ($total - 1),
                ];

                if ($this->runIteration($context, $bodySteps, $executeStep)) {
                    $skipped++;

                    continue;
                }

                $completed++;
            }
        } finally {
            $context->loop = null;
        }

        $context->loopResult = [
            'iterations' => $completed,
            'skipped' => $skipped,
        ];

        $executeStep($endStep);
    }

    /**
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $bodySteps
     * @param Closure(array{handle: string, type: string, settings: array<string, mixed>}): array<string, mixed> $executeStep
     */
    private function runIteration(RunContext $context, array $bodySteps, Closure $executeStep): bool
    {
        foreach ($bodySteps as $step) {
            $executeStep($step);

            if ($context->isStopped()) {
                $context->stop(false);

                return true;
            }
        }

        return false;
    }
}
