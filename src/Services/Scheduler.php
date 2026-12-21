<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\ScheduleExpression;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Trigger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use CraftCms\Cms\Support\Query;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\DB;

/**
 * Atomically claims due schedule triggers and dispatches their runs.
 */
#[Scoped]
final class Scheduler
{
    public function __construct(
        private readonly TriggerDispatcher $dispatcher,
    ) {}

    /**
     * Claims every due schedule trigger and dispatches its run.
     */
    public function dispatchDue(?CarbonInterface $now = null): int
    {
        $reference = $now instanceof CarbonInterface ? CarbonImmutable::instance($now) : CarbonImmutable::now();

        $due = Trigger::query()
            ->where('type', TriggerType::Schedule->value)
            ->whereNotNull('nextRunAt')
            ->where('nextRunAt', '<=', Query::prepareDateForDb($reference))
            ->whereHas('pipeline', static fn($query) => $query->where('enabled', true)->whereNull('pausedAt'))
            ->with('pipeline')
            ->orderBy('nextRunAt')
            ->orderBy('id')
            ->get();

        $dispatched = 0;

        foreach ($due as $trigger) {
            if ($this->claim($trigger, $reference) === null) {
                continue;
            }

            $dispatched++;
        }

        return $dispatched;
    }

    private function claim(Trigger $trigger, CarbonImmutable $now): ?Run
    {
        $dueAt = $trigger->nextRunAt;

        if ($dueAt === null) {
            return null;
        }

        $nextRunAt = ScheduleExpression::nextRunAt($trigger->settings ?? [], $now);

        return DB::transaction(function () use ($trigger, $dueAt, $nextRunAt): ?Run {
            $claimed = Trigger::query()
                ->where('id', $trigger->id)
                ->where('nextRunAt', Query::prepareDateForDb($dueAt))
                ->update(['nextRunAt' => $nextRunAt !== null ? Query::prepareDateForDb($nextRunAt) : null]);

            if ($claimed !== 1) {
                return null;
            }

            return $this->dispatcher->dispatch($trigger, scheduledFor: $dueAt);
        });
    }
}
