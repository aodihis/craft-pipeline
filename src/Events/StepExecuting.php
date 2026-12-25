<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Events;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Models\RunStep;
use aodihis\craftpipeline\Steps\BaseStep;
use CraftCms\Cms\Shared\Concerns\ValidatableEvent;

/**
 * Dispatched before a pipeline step executes.
 */
final class StepExecuting
{
    use ValidatableEvent;

    /** @param array<string, mixed> $settings */
    public function __construct(
        public readonly RunStep $runStep,
        public readonly Step $step,
        public readonly RunContext $context,
        public array $settings,
    ) {}

    public function dispatch(): bool
    {
        event($this);

        if ($this->isValid && $this->step instanceof BaseStep) {
            $this->step->beforeRun($this);
        }

        return $this->isValid;
    }
}
