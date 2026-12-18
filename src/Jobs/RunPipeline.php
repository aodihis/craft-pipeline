<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Jobs;

use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Queue\Job;
use Override;

/**
 * Runs one pipeline in the queue.
 */
final class RunPipeline extends Job
{
    public function __construct(
        public readonly int $pipelineId,
        public readonly ?int $entryId = null,
    ) {
        parent::__construct();
    }

    public function handle(Runner $runner): void
    {
        $runner->run(Pipeline::query()->findOrFail($this->pipelineId), $this->entryId);
    }

    #[Override]
    protected function defaultDescription(): string
    {
        return 'Running pipeline';
    }
}
