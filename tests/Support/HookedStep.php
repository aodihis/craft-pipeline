<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Tests\Support;

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Events\StepExecuted;
use aodihis\craftpipeline\Events\StepExecuting;
use aodihis\craftpipeline\Steps\BaseStep;

/**
 * Step extending BaseStep that records lifecycle hook execution order.
 */
final class HookedStep extends BaseStep
{
    /** @var list<string> */
    public array $log = [];

    public static function type(): string
    {
        return 'hooked';
    }

    public static function label(): string
    {
        return 'Hooked';
    }

    public function beforeRun(StepExecuting $event): void
    {
        $this->log[] = 'beforeRun';

        if (($event->settings['cancelInHook'] ?? false) === true) {
            $event->isValid = false;

            return;
        }

        $event->settings['fromBeforeHook'] = true;
    }

    public function run(RunContext $context, array $settings): array
    {
        $this->log[] = 'run';

        return $settings;
    }

    public function afterRun(StepExecuted $event): void
    {
        $this->log[] = 'afterRun';
        $event->output['fromAfterHook'] = true;
    }
}
