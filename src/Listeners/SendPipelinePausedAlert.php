<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Listeners;

use aodihis\craftpipeline\Events\PipelinePaused;
use aodihis\craftpipeline\Services\AlertNotifier;

/**
 * Forwards automatic pipeline pauses to the alert notifier.
 */
final class SendPipelinePausedAlert
{
    public function __construct(
        private readonly AlertNotifier $notifier,
    ) {}

    public function handle(PipelinePaused $event): void
    {
        $this->notifier->forPipelinePaused($event);
    }
}
