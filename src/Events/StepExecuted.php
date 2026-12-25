<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Events;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Models\RunStep;
use aodihis\craftpipeline\Steps\BaseStep;

/**
 * Dispatched after a pipeline step executes successfully.
 */
final class StepExecuted
{
    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $output
     */
    public function __construct(
        public readonly RunStep $runStep,
        public readonly Step $step,
        public readonly RunContext $context,
        public readonly array $settings,
        public array $output,
    ) {}

    public function dispatch(): void
    {
        if ($this->step instanceof BaseStep) {
            $this->step->afterRun($this);
        }

        event($this);
    }
}
