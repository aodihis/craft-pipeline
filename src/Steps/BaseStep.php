<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Events\StepExecuted;
use aodihis\craftpipeline\Events\StepExecuting;

/**
 * Base class for steps with before- and after-execution lifecycle hooks.
 */
abstract class BaseStep implements Step
{
    public function beforeRun(StepExecuting $event): void {}

    public function afterRun(StepExecuted $event): void {}
}
