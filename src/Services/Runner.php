<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Events\StepExecuted;
use aodihis\craftpipeline\Events\StepExecuting;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Trigger;
use CraftCms\Cms\Entry\Elements\Entry;
use Illuminate\Container\Attributes\Scoped;
use RuntimeException;
use Throwable;

/**
 * Runs a pipeline's steps in order and records each one.
 */
#[Scoped]
final class Runner
{
    public function __construct(
        private readonly Steps $steps,
        private readonly CircuitBreaker $breaker,
        private readonly LoopRunner $loops,
        private readonly RunResumer $resumer,
    ) {}

    public function run(Trigger $trigger, ?int $entryId = null, ?Run $run = null, ?Run $resumeFrom = null): Run
    {
        $pipeline = $trigger->pipeline;
        $previous = Chain::fromContext();
        $chain = $this->nextChain($previous, $pipeline->id, $entryId, $run?->chainId);
        $started = $this->startRun($trigger, $chain, $entryId, $run);

        return $this->execute($trigger, $started, $chain, $previous, $resumeFrom);
    }

    public function dryRun(Trigger $trigger, ?int $entryId = null): Run
    {
        $pipeline = $trigger->pipeline;
        $previous = Chain::fromContext();
        $chain = $this->nextChain($previous, $pipeline->id, $entryId, null);

        $started = $pipeline
            ->runs()
            ->create([
                'triggerId' => $trigger->id,
                'dryRun' => true,
                'status' => RunStatus::Running,
                'entryId' => $entryId,
                'chainId' => $chain->id,
                'depth' => $chain->depth,
                'startedAt' => now(),
            ]);

        return $this->execute($trigger, $started, $chain, $previous);
    }

    private function execute(Trigger $trigger, Run $run, Chain $chain, ?Chain $previous, ?Run $resumeFrom = null): Run
    {
        $pipeline = $trigger->pipeline;
        $entry = $this->loadEntry($run->entryId);
        $context = new RunContext($trigger->type, $run->entryId, $entry, $run->startedAt, $run->dryRun);
        $chain->writeToContext();

        try {
            $sequence = 0;
            $stepsToRun = $pipeline->steps;

            if ($resumeFrom !== null) {
                $startIndex = $this->resumer->seed($run, $context, $pipeline->steps, $resumeFrom);

                if ($startIndex === null) {
                    throw new RuntimeException('Failed step no longer exists in the pipeline.');
                }

                $stepsToRun = array_slice($pipeline->steps, $startIndex);
                $sequence = $startIndex;
            }

            $this->loops->runSteps($context, $stepsToRun, function (array $definition) use (
                $run,
                $context,
                &$sequence,
            ): array {
                $output = $this->runStep($run, $context, $definition, $sequence);
                $sequence++;

                return $output;
            });

            $run->update(['status' => RunStatus::Succeeded, 'finishedAt' => now()]);
        } catch (Throwable $exception) {
            $run->update(['status' => RunStatus::Failed, 'error' => $exception->getMessage(), 'finishedAt' => now()]);

            if (!$run->dryRun) {
                $this->breaker->recordFailure($pipeline);
            }
        } finally {
            Chain::restoreContext($previous);
        }

        return $run;
    }

    private function nextChain(?Chain $previous, int $pipelineId, ?int $entryId, ?string $chainId): Chain
    {
        return $previous !== null
            ? $previous->next($pipelineId, $entryId)
            : Chain::start($pipelineId, $entryId, $chainId);
    }

    private function startRun(Trigger $trigger, Chain $chain, ?int $entryId, ?Run $run): Run
    {
        if ($run === null) {
            return $trigger
                ->pipeline
                ->runs()
                ->create([
                    'triggerId' => $trigger->id,
                    'dryRun' => false,
                    'status' => RunStatus::Running,
                    'entryId' => $entryId,
                    'chainId' => $chain->id,
                    'depth' => $chain->depth,
                    'startedAt' => now(),
                ]);
        }

        $run->update([
            'status' => RunStatus::Running,
            'chainId' => $run->chainId ?? $chain->id,
            'depth' => $run->depth > 0 ? $run->depth : $chain->depth,
            'startedAt' => now(),
        ]);

        return $run;
    }

    /**
     * @param array{handle: string, type: string, settings: array<string, mixed>} $definition
     * @return array<string, mixed>
     */
    private function runStep(Run $run, RunContext $context, array $definition, int $position): array
    {
        $input = $definition['settings'];

        $record = $run->steps()->create([
            'handle' => $definition['handle'],
            'position' => $position,
            'status' => RunStatus::Running->value,
            'input' => $input,
        ]);

        $record->setRelation('run', $run);
        $started = hrtime(true);

        try {
            $step = $this->steps->make($definition['type']);
            $executing = new StepExecuting($record, $step, $context, $input);
            $shouldRun = $executing->dispatch();
            $input = $executing->settings;
            $output = ['skipped' => true];

            if ($shouldRun) {
                $executed = new StepExecuted($record, $step, $context, $input, $step->run($context, $input));
                $executed->dispatch();
                $output = $executed->output;
            }
        } catch (Throwable $exception) {
            $record->update($this->stepResult([
                'status' => RunStatus::Failed->value,
                'durationMs' => $this->elapsedMs($started),
                'input' => $input,
                'error' => $exception->getMessage(),
            ], $context));

            throw $exception;
        }

        $context->setOutput($definition['handle'], $output);
        $record->update($this->stepResult([
            'status' => $shouldRun ? RunStatus::Succeeded->value : 'skipped',
            'durationMs' => $this->elapsedMs($started),
            'input' => $input,
            'output' => $output,
        ], $context));

        return $output;
    }

    private function elapsedMs(int $startedNs): int
    {
        return (int) max(0, round((hrtime(true) - $startedNs) / 1_000_000));
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function stepResult(array $attributes, RunContext $context): array
    {
        $tokens = $context->takeTokens();

        if ($tokens !== null) {
            $attributes['tokens'] = $tokens;
        }

        return $attributes;
    }

    private function loadEntry(?int $entryId): ?Entry
    {
        if ($entryId === null) {
            return null;
        }

        $entry = Entry::find()->id($entryId)->status(null)->trashed(null)->one();

        return $entry instanceof Entry ? $entry : null;
    }
}
