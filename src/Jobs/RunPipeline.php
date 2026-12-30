<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Jobs;

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Data\RunSuspension;
use aodihis\craftpipeline\Data\TargetLock;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\AlertNotifier;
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

    /** @var array<string, mixed> */
    public array $triggerData = [];

    public ?Chain $pipelineChain = null;

    public ?string $resumeAfterHandle = null;

    public function __construct(
        public readonly int $triggerId,
        public readonly ?int $entryId = null,
        public readonly ?int $runId = null,
        public readonly ?int $resumeFromRunId = null,
        public readonly ?int $siteId = null,
    ) {
        parent::__construct();

        $settings = Settings::current();
        $this->timeout = $settings->jobTimeoutSeconds;

        $queueName = trim((string) Env::parse($settings->queueName));

        if ($queueName !== '') {
            $this->queue = $queueName;
        }
    }

    /** @param array<string, mixed> $triggerData */
    public function withTriggerData(array $triggerData): self
    {
        $this->triggerData = $triggerData;

        return $this;
    }

    public function withPipelineChain(Chain $chain): self
    {
        $this->pipelineChain = $chain;

        return $this;
    }

    public function withResumeAfter(string $handle): self
    {
        $this->resumeAfterHandle = $handle;

        return $this;
    }

    public function handle(Runner $runner): void
    {
        $run = $this->runId !== null ? RunSuspension::claimRun($this->runId, $this->resumeAfterHandle) : null;

        if ($this->runId !== null && $run === null) {
            return;
        }

        $trigger = Trigger::query()->with('pipeline')->find($this->triggerId);
        $pipeline = $trigger?->pipeline;

        if ($trigger === null || $pipeline === null || !$pipeline->enabled || $pipeline->pausedAt !== null) {
            $this->abortRun($run, $pipeline->pausedReason ?? 'Pipeline is disabled or missing.');

            return;
        }

        $resumeFrom = $this->resumeFromRunId !== null ? Run::query()->find($this->resumeFromRunId) : null;

        if ($this->resumeFromRunId !== null && $resumeFrom?->pipelineId !== $trigger->pipelineId) {
            $this->abortRun($run, 'Original run to resume from was not found.');

            return;
        }

        $run?->withTriggerPayload($this->triggerData);
        RunSuspension::executeJob($runner, $trigger, $this, $run, $resumeFrom);
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->runId === null) {
            return;
        }

        TargetLock::release(Run::query()->find($this->runId)?->pipelineId, $this->triggerData);

        app(AlertNotifier::class)->markJobFailed($this->runId, $exception?->getMessage() ?? 'Pipeline job failed.');
    }

    #[Override]
    protected function defaultDescription(): string
    {
        return 'Running pipeline';
    }

    private function abortRun(?Run $run, string $error): void
    {
        TargetLock::release($run?->pipelineId, $this->triggerData);

        $run?->update([
            'status' => RunStatus::Failed,
            'error' => $error,
            'finishedAt' => now(),
        ]);
    }
}
