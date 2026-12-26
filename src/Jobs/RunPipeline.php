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

/**
 * Runs the pipeline of one trigger in the queue.
 */
final class RunPipeline extends Job
{
    public function __construct(
        public readonly int $triggerId,
        public readonly ?int $entryId = null,
        public readonly ?int $runId = null,
        public readonly ?int $resumeFromRunId = null,
    ) {
        parent::__construct();

        $queueName = trim((string) Env::parse(Settings::current()->queueName));

        if ($queueName !== '') {
            $this->queue = $queueName;
        }
    }

    public function handle(Runner $runner): void
    {
        $run = $this->runId !== null ? Run::query()->find($this->runId) : null;

        if ($this->runId !== null && ($run === null || $run->status !== RunStatus::Queued)) {
            return;
        }

        $trigger = Trigger::query()->with('pipeline')->find($this->triggerId);

        if ($trigger === null || !$trigger->pipeline->enabled || $trigger->pipeline->pausedAt !== null) {
            $run?->update([
                'status' => RunStatus::Failed,
                'error' => $trigger?->pipeline->pausedReason ?? 'Pipeline is disabled or missing.',
                'finishedAt' => now(),
            ]);

            return;
        }

        $resumeFrom = $this->resumeFromRunId !== null ? Run::query()->find($this->resumeFromRunId) : null;

        if (
            $this->resumeFromRunId !== null
            && ($resumeFrom === null || $resumeFrom->pipelineId !== $trigger->pipelineId)
        ) {
            $run?->update([
                'status' => RunStatus::Failed,
                'error' => 'Original run to resume from was not found.',
                'finishedAt' => now(),
            ]);

            return;
        }

        $runner->run($trigger, $this->entryId, $run, $resumeFrom);
    }

    #[Override]
    protected function defaultDescription(): string
    {
        return 'Running pipeline';
    }
}
