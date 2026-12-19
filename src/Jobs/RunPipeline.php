<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Jobs;

use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Queue\Job;
use Override;

/**
 * Runs the pipeline of one trigger in the queue.
 */
final class RunPipeline extends Job
{
    public function __construct(
        public readonly int $triggerId,
        public readonly ?int $entryId = null,
    ) {
        parent::__construct();
    }

    public function handle(Runner $runner): void
    {
        $runner->run(Trigger::query()->findOrFail($this->triggerId), $this->entryId);
    }

    #[Override]
    protected function defaultDescription(): string
    {
        return 'Running pipeline';
    }
}
