<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Data\LoopStructure;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\RunStep;
use Illuminate\Container\Attributes\Scoped;
use InvalidArgumentException;

/**
 * Validates and queues manual retries for finished pipeline runs.
 */
#[Scoped]
final class RunRetrier
{
    public function __construct(
        private readonly CircuitBreaker $breaker,
    ) {}

    public function retryBlockedReason(Run $run): ?string
    {
        $run->loadMissing(['pipeline.triggers', 'trigger']);

        return match (true) {
            $run->dryRun => 'Dry runs cannot be retried.',
            in_array($run->status, [RunStatus::Queued, RunStatus::Running], strict: true)
                => 'Cannot retry a run that is still in progress.',
            !$run->pipeline->enabled => 'Pipeline is disabled.',
            $run->pipeline->pausedAt !== null => $run->pipeline->pausedReason ?? 'Pipeline is paused.',
            $run->trigger === null && $run->pipeline->triggers->isEmpty() => 'Pipeline has no trigger to retry with.',
            default => null,
        };
    }

    public function canRetryFromFailed(Run $run): bool
    {
        if ($run->dryRun || $run->status !== RunStatus::Failed) {
            return false;
        }

        $failed = $run->steps->first(static fn(RunStep $step): bool => $step->status === RunStatus::Failed->value);

        return (
            $failed instanceof RunStep
            && LoopStructure::resumeStartIndex($run->pipeline->steps, $failed->handle) !== null
        );
    }

    public function retryAll(Run $source): Run
    {
        return $this->queueRetry($source, null);
    }

    public function retryFromFailed(Run $source): Run
    {
        $source->loadMissing([
            'pipeline.triggers',
            'trigger',
            'steps' => static fn($query) => $query->orderBy('position')->orderBy('id'),
        ]);

        if (!$this->canRetryFromFailed($source)) {
            $blocked = $this->retryBlockedReason($source);

            throw new InvalidArgumentException($blocked
            ?? 'Cannot retry from failed step because no matching failed step exists in the pipeline.');
        }

        return $this->queueRetry($source, $source->id);
    }

    private function queueRetry(Run $source, ?int $resumeFromRunId): Run
    {
        $blocked = $this->retryBlockedReason($source);

        if ($blocked !== null) {
            throw new InvalidArgumentException($blocked);
        }

        $pipeline = $source->pipeline;

        if (!$this->breaker->withinCaps($pipeline)) {
            $pipeline->refresh();

            throw new InvalidArgumentException($pipeline->pausedReason ?? 'Pipeline run cap reached.');
        }

        $trigger = $source->trigger ?? $pipeline->triggers->first();
        $chain = Chain::start();

        $run = $pipeline
            ->runs()
            ->create([
                'triggerId' => $trigger->id,
                'dryRun' => false,
                'status' => RunStatus::Queued,
                'entryId' => $source->entryId,
                'siteId' => $source->siteId,
                'chainId' => $chain->id,
                'depth' => $chain->depth,
            ]);

        RunPipeline::dispatch(
            $trigger->id,
            $source->entryId,
            $run->id,
            $resumeFromRunId,
            $source->siteId,
        )->afterCommit();

        return $run;
    }
}
