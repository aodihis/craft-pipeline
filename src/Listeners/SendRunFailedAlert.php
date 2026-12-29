<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Listeners;

use aodihis\craftpipeline\Events\RunFailed;
use aodihis\craftpipeline\Services\AlertNotifier;

/**
 * Forwards live run failures to the alert notifier.
 */
final class SendRunFailedAlert
{
    public function __construct(
        private readonly AlertNotifier $notifier,
    ) {}

    public function handle(RunFailed $event): void
    {
        $this->notifier->forRunFailed($event);
    }
}
