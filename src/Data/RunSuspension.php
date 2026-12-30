<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\DryRunMode;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Runner;

/**
 * Handles chain resolution, run claiming, context creation and delayed run suspension.
 */
final class RunSuspension
{
    public static function resolveChain(?Run $run): Chain
    {
        $contextChain = Chain::fromContext();

        if ($contextChain !== null) {
            return $run !== null && $run->chainId === $contextChain->id && $run->depth === $contextChain->depth
                ? $contextChain
                : $contextChain->next();
        }

        $depth = $run !== null ? max(1, (int) $run->depth) : 1;

        return Chain::start($run?->chainId, $depth);
    }

    public static function createContext(Trigger $trigger, Run $run, DryRunMode $mode): RunContext
    {
        $entry = $run->entryId !== null ? CraftLookup::runEntry($run->entryId, $run->siteId) : null;

        $context = new RunContext(
            $trigger->type,
            $run->entryId,
            $entry,
            $run->startedAt,
            (bool) $run->dryRun,
        )->withTriggerHandle($trigger->handle);

        $context->skipAi = $mode === DryRunMode::SkipAi;

        return $context;
    }

    public static function claimRun(int $runId, ?string $resumeAfterHandle): ?Run
    {
        $isWaiting = $resumeAfterHandle !== null;
        $attributes = ['status' => RunStatus::Running->value];

        if (!$isWaiting) {
            $attributes['startedAt'] = now();
        }

        $claimed = Run::query()
            ->where('id', $runId)
            ->where('status', $isWaiting ? RunStatus::Waiting->value : RunStatus::Queued->value)
            ->update($attributes);

        return $claimed === 1 ? Run::query()->find($runId) : null;
    }

    public static function suspend(
        Trigger $trigger,
        Run $run,
        Chain $chain,
        string $resumeAfterHandle,
        int $seconds,
    ): Run {
        $run->update(['status' => RunStatus::Waiting, 'finishedAt' => null]);
        TargetLock::releaseForRun($run);

        $job = new RunPipeline($trigger->id, $run->entryId, $run->id, null, $run->siteId)
            ->withTriggerData($run->triggerPayload)
            ->withPipelineChain($chain)
            ->withResumeAfter($resumeAfterHandle);

        dispatch($job)->delay($seconds)->afterCommit();

        return $run->refresh();
    }

    public static function executeJob(
        Runner $runner,
        Trigger $trigger,
        RunPipeline $job,
        ?Run $run,
        ?Run $resumeFrom,
    ): void {
        $previous = Chain::fromContext();
        $job->pipelineChain?->writeToContext();

        try {
            if ($job->resumeAfterHandle !== null && $run !== null) {
                $runner->resumeWaiting($trigger, $run, $job->resumeAfterHandle);

                return;
            }

            $runner->run($trigger, $job->entryId, $run, $resumeFrom, $job->siteId ?? $run?->siteId);
        } finally {
            Chain::restoreContext($previous);
        }
    }
}
