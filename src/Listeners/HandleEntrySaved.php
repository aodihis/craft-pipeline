<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Listeners;

use aodihis\craftpipeline\Services\TriggerDispatcher;
use CraftCms\Cms\Element\Events\ElementSaved;
use CraftCms\Cms\Entry\Elements\Entry;

/**
 * Forwards entry saves to the trigger dispatcher.
 */
final class HandleEntrySaved
{
    public function __construct(
        private readonly TriggerDispatcher $dispatcher,
    ) {}

    public function __invoke(ElementSaved $event): void
    {
        if (!$event->element instanceof Entry) {
            return;
        }

        $this->dispatcher->forEntrySaved($event->element);
    }
}
