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
    public function retryBlockedReason(Run $run): ?string
    {
        $run->loadMissing(['pipeline.triggers', 'trigger']);

        if ($run->status === RunStatus::Queued || $run->status === RunStatus::Running) {
            return 'Cannot retry a run that is still in progress.';
        }

        if (!$run->pipeline->enabled) {
            return 'Pipeline is disabled.';
        }

        if ($run->pipeline->pausedAt !== null) {
            return $run->pipeline->pausedReason ?? 'Pipeline is paused.';
        }

        if ($run->trigger === null && $run->pipeline->triggers->isEmpty()) {
            return 'Pipeline has no trigger to retry with.';
        }

        return null;
    }

    public function canRetryFromFailed(Run $run): bool
    {
        if ($run->status !== RunStatus::Failed) {
            return false;
        }

        $failed = $run->steps->first(static fn(RunStep $step): bool => $step->status === RunStatus::Failed->value);

        if (!$failed instanceof RunStep) {
            return false;
        }

        return LoopStructure::resumeStartIndex($run->pipeline->steps, $failed->handle) !== null;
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

        $blocked = $this->retryBlockedReason($source);

        if ($blocked !== null) {
            throw new InvalidArgumentException($blocked);
        }

        if (!$this->canRetryFromFailed($source)) {
            throw new InvalidArgumentException(
                'Cannot retry from failed step because no matching failed step exists in the pipeline.',
            );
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
        $trigger = $source->trigger ?? $pipeline->triggers->first();
        $chain = Chain::start($pipeline->id, $source->entryId);

        $run = $pipeline
            ->runs()
            ->create([
                'triggerId' => $trigger->id,
                'dryRun' => false,
                'status' => RunStatus::Queued,
                'entryId' => $source->entryId,
                'chainId' => $chain->id,
                'depth' => $chain->depth,
            ]);

        RunPipeline::dispatch($trigger->id, $source->entryId, $run->id, $resumeFromRunId)->afterCommit();

        return $run;
    }
}
