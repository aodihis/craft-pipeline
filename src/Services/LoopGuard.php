<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Data\TargetLock;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use Illuminate\Container\Attributes\Scoped;

/**
 * Enforces chain tracking, locks, debounce and schedule overlap before a run.
 */
#[Scoped]
final class LoopGuard
{
    public function __construct(
        private readonly CircuitBreaker $breaker,
    ) {}

    public function allow(Trigger $trigger, ?int $entryId = null, ?string $targetKey = null): bool
    {
        $pipeline = $trigger->pipeline;

        if (!$pipeline->enabled || $pipeline->pausedAt !== null) {
            return false;
        }

        if (Chain::fromContext() !== null || $this->hasActiveRun($trigger, $entryId, $targetKey)) {
            return false;
        }

        if (
            !$this->breaker->withinCaps($pipeline)
            || !TargetLock::claimDebounce((int) $pipeline->id, $entryId, $targetKey)
        ) {
            return false;
        }

        return $entryId !== null || TargetLock::claimActive((int) $pipeline->id, $targetKey);
    }

    public function allowSubPipeline(Pipeline $target, Chain $chain): ?string
    {
        $reason = $chain->blockReason($target);

        if ($reason !== null) {
            return $reason;
        }

        if ($this->breaker->withinCaps($target)) {
            return null;
        }

        $target->refresh();

        return $target->pausedReason ?? "Target pipeline \"{$target->name}\" reached its run or token cap.";
    }

    private function hasActiveRun(Trigger $trigger, ?int $entryId, ?string $targetKey): bool
    {
        if ($trigger->type !== TriggerType::Schedule && $entryId === null) {
            return TargetLock::isActive((int) $trigger->pipeline->id, $targetKey);
        }

        $query = $trigger
            ->pipeline
            ->runs()
            ->where('dryRun', false)
            ->whereIn('status', [RunStatus::Queued->value, RunStatus::Running->value]);

        if ($trigger->type !== TriggerType::Schedule) {
            $query->where('entryId', $entryId);
        }

        return $query->exists();
    }
}
