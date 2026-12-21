<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Trigger;
use CraftCms\Cms\Entry\Elements\Entry;
use Illuminate\Container\Attributes\Scoped;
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
    ) {}

    public function run(Trigger $trigger, ?int $entryId = null, ?Run $run = null): Run
    {
        $pipeline = $trigger->pipeline;
        $previous = Chain::fromContext();

        $chain = $previous !== null
            ? $previous->next($pipeline->id, $entryId)
            : Chain::start($pipeline->id, $entryId, $run?->chainId);

        $run = $this->startRun($trigger, $chain, $entryId, $run);
        $entry = $this->loadEntry($entryId);
        $context = new RunContext($trigger->type, $entryId, $entry, $run->startedAt);
        $chain->writeToContext();

        try {
            foreach ($pipeline->steps as $definition) {
                $this->runStep($run, $context, $definition);

                if ($context->isStopped()) {
                    break;
                }
            }

            $run->update(['status' => RunStatus::Succeeded, 'finishedAt' => now()]);
        } catch (Throwable $exception) {
            $run->update(['status' => RunStatus::Failed, 'error' => $exception->getMessage(), 'finishedAt' => now()]);
            $this->breaker->recordFailure($pipeline);
        } finally {
            Chain::restoreContext($previous);
        }

        return $run;
    }

    private function startRun(Trigger $trigger, Chain $chain, ?int $entryId, ?Run $run): Run
    {
        if ($run === null) {
            return $trigger
                ->pipeline
                ->runs()
                ->create([
                    'triggerId' => $trigger->id,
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

    /** @param array{handle: string, type: string, settings: array<string, mixed>} $definition */
    private function runStep(Run $run, RunContext $context, array $definition): void
    {
        $record = $run->steps()->create([
            'handle' => $definition['handle'],
            'input' => $definition['settings'],
        ]);

        try {
            $output = $this->steps->make($definition['type'])->run($context, $definition['settings']);
        } catch (Throwable $exception) {
            $record->update($this->stepResult(['error' => $exception->getMessage()], $context));

            throw $exception;
        }

        $context->setOutput($definition['handle'], $output);
        $record->update($this->stepResult(['output' => $output], $context));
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
