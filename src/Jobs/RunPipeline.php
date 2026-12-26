<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Jobs;

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Queue\Job;
use CraftCms\Cms\Support\Env;
use Override;
use Throwable;

/**
 * Runs the pipeline of one trigger in the queue.
 */
final class RunPipeline extends Job
{
    public int $tries = 1;

    public function __construct(
        public readonly int $triggerId,
        public readonly ?int $entryId = null,
        public readonly ?int $runId = null,
        public readonly ?int $resumeFromRunId = null,
        public readonly ?int $siteId = null,
    ) {
        parent::__construct();

        $queueName = trim((string) Env::parse(Settings::current()->queueName));

        if ($queueName !== '') {
            $this->queue = $queueName;
        }
    }

    public function handle(Runner $runner): void
    {
        $run = $this->runId !== null ? $this->claimQueuedRun($this->runId) : null;

        if ($this->runId !== null && $run === null) {
            return;
        }

        $trigger = Trigger::query()->with('pipeline')->find($this->triggerId);
        $pipeline = $trigger?->pipeline;

        if ($trigger === null || $pipeline === null || !$pipeline->enabled || $pipeline->pausedAt !== null) {
            $run?->update([
                'status' => RunStatus::Failed,
                'error' => $pipeline->pausedReason ?? 'Pipeline is disabled or missing.',
                'finishedAt' => now(),
            ]);

            return;
        }

        $resumeFrom = null;

        if ($this->resumeFromRunId !== null) {
            $resumeFrom = Run::query()->find($this->resumeFromRunId);

            if ($resumeFrom?->pipelineId !== $trigger->pipelineId) {
                $run?->update([
                    'status' => RunStatus::Failed,
                    'error' => 'Original run to resume from was not found.',
                    'finishedAt' => now(),
                ]);

                return;
            }
        }

        $runner->run($trigger, $this->entryId, $run, $resumeFrom, $this->siteId ?? $run?->siteId);
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->runId === null) {
            return;
        }

        Run::query()
            ->where('id', $this->runId)
            ->whereIn('status', [RunStatus::Queued->value, RunStatus::Running->value])
            ->update([
                'status' => RunStatus::Failed->value,
                'error' => $exception?->getMessage() ?? 'Pipeline job failed.',
                'finishedAt' => now(),
            ]);
    }

    #[Override]
    protected function defaultDescription(): string
    {
        return 'Running pipeline';
    }

    private function claimQueuedRun(int $runId): ?Run
    {
        $claimed = Run::query()
            ->where('id', $runId)
            ->where('status', RunStatus::Queued->value)
            ->update([
                'status' => RunStatus::Running->value,
                'startedAt' => now(),
            ]);

        return $claimed === 1 ? Run::query()->find($runId) : null;
    }
}
