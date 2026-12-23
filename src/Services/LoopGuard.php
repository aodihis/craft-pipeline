<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Models\Trigger;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Enforces chain tracking, locks, debounce and schedule overlap before a run.
 */
#[Scoped]
final class LoopGuard
{
    public const int DEFAULT_MAX_DEPTH = 3;

    public function __construct(
        private readonly CircuitBreaker $breaker,
    ) {}

    public function allow(Trigger $trigger, ?int $entryId = null): bool
    {
        $pipeline = $trigger->pipeline;

        if (!$pipeline->enabled || $pipeline->pausedAt !== null) {
            return false;
        }

        if (!$this->withinChainLimits($pipeline, $entryId) || $this->hasActiveRun($trigger, $entryId)) {
            return false;
        }

        if (!$this->breaker->withinCaps($pipeline)) {
            return false;
        }

        return $this->claimDebounce($pipeline, $entryId);
    }

    private function withinChainLimits(Pipeline $pipeline, ?int $entryId): bool
    {
        $chain = Chain::fromContext();

        if ($chain === null) {
            return true;
        }

        $maxDepth = $this->limit($pipeline, 'maxDepth', self::DEFAULT_MAX_DEPTH);

        return $chain->depth < $maxDepth && !$chain->hasVisited($pipeline->id, $entryId);
    }

    private function hasActiveRun(Trigger $trigger, ?int $entryId): bool
    {
        if ($trigger->type !== TriggerType::Schedule && $entryId === null) {
            return false;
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

    private function claimDebounce(Pipeline $pipeline, ?int $entryId): bool
    {
        $default = $this->limit($pipeline, 'debounceSeconds', Settings::current()->entryCooldownSeconds);
        $seconds = $this->limit($pipeline, 'entryCooldownSeconds', $default);

        if ($entryId === null || $seconds <= 0) {
            return true;
        }

        $key = "pline:debounce:{$pipeline->id}:{$entryId}";

        if (Cache::has($key)) {
            return false;
        }

        DB::afterCommit(static function () use ($key, $seconds): void {
            Cache::put($key, true, $seconds);
        });

        return true;
    }

    private function limit(Pipeline $pipeline, string $key, int $default): int
    {
        $value = $pipeline->limits[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }
}
