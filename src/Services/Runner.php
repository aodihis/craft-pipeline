<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Trigger;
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
    ) {}

    public function run(Trigger $trigger, ?int $entryId = null): Run
    {
        $pipeline = $trigger->pipeline;

        $run = $pipeline
            ->runs()
            ->create([
                'triggerId' => $trigger->id,
                'status' => RunStatus::Running,
                'entryId' => $entryId,
                'startedAt' => now(),
            ]);

        $context = new RunContext($trigger->type, $entryId);

        try {
            foreach ($pipeline->steps as $definition) {
                $this->runStep($run, $context, $definition);
            }

            $run->update(['status' => RunStatus::Succeeded, 'finishedAt' => now()]);
        } catch (Throwable $exception) {
            $run->update(['status' => RunStatus::Failed, 'error' => $exception->getMessage(), 'finishedAt' => now()]);
        }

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
            $record->update(['error' => $exception->getMessage()]);

            throw $exception;
        }

        $context->setOutput($definition['handle'], $output);
        $record->update(['output' => $output]);
    }
}
