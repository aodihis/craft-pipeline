<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Database\Table;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\Pipeline;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\DB;

/**
 * Pauses a pipeline when run caps, token caps or consecutive failures trip.
 */
#[Scoped]
final class CircuitBreaker
{
    public const int DEFAULT_RUNS_PER_HOUR = 60;
    public const int DEFAULT_TOKENS_PER_DAY = 100_000;
    public const int DEFAULT_MAX_FAILURES = 5;

    public function withinCaps(Pipeline $pipeline): bool
    {
        return !$this->exceedsRunCap($pipeline) && !$this->exceedsTokenCap($pipeline);
    }

    public function recordFailure(Pipeline $pipeline): void
    {
        $maxFailures = $this->limit($pipeline, 'maxFailures', self::DEFAULT_MAX_FAILURES);

        if ($maxFailures <= 0) {
            return;
        }

        $recent = $pipeline
            ->runs()
            ->where('dryRun', false)
            ->whereIn('status', [RunStatus::Succeeded->value, RunStatus::Failed->value])
            ->orderByDesc('id')
            ->limit($maxFailures)
            ->pluck('status');

        if (
            $recent->count() < $maxFailures
            || $recent->contains(static fn($status): bool => $status !== RunStatus::Failed)
        ) {
            return;
        }

        $this->pause($pipeline, "Paused after {$maxFailures} consecutive failures.");
    }

    public function pause(Pipeline $pipeline, string $reason): void
    {
        $pipeline->update([
            'pausedAt' => now(),
            'pausedReason' => $reason,
        ]);
    }

    private function exceedsRunCap(Pipeline $pipeline): bool
    {
        $limit = $this->limit($pipeline, 'runsPerHour', self::DEFAULT_RUNS_PER_HOUR);

        if ($limit <= 0) {
            return false;
        }

        $count = $pipeline->runs()->where('dryRun', false)->where('dateCreated', '>=', now()->subHour())->count();

        if ($count < $limit) {
            return false;
        }

        $this->pause($pipeline, "Run cap reached ({$limit}/hour).");

        return true;
    }

    private function exceedsTokenCap(Pipeline $pipeline): bool
    {
        $limit = $this->limit($pipeline, 'tokensPerDay', self::DEFAULT_TOKENS_PER_DAY);

        if ($limit <= 0) {
            return false;
        }

        $tokens = (int) DB::table(Table::RUN_STEPS)
            ->join(Table::RUNS, Table::RUN_STEPS . '.runId', '=', Table::RUNS . '.id')
            ->where(Table::RUNS . '.pipelineId', $pipeline->id)
            ->where(Table::RUN_STEPS . '.dateCreated', '>=', now()->subDay())
            ->sum(Table::RUN_STEPS . '.tokens');

        if ($tokens < $limit) {
            return false;
        }

        $this->pause($pipeline, "Token cap reached ({$limit}/day).");

        return true;
    }

    private function limit(Pipeline $pipeline, string $key, int $default): int
    {
        $value = $pipeline->limits[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }
}
