<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Listeners;

use aodihis\craftpipeline\Services\TriggerDispatcher;
use CraftCms\Cms\Element\Events\ElementDeleted;
use CraftCms\Cms\Entry\Elements\Entry;

/**
 * Forwards entry deletions to the trigger dispatcher.
 */
final class HandleEntryDeleted
{
    public function __construct(
        private readonly TriggerDispatcher $dispatcher,
    ) {}

    public function __invoke(ElementDeleted $event): void
    {
        if (!$event->element instanceof Entry || $event->element->hardDelete && $event->element->trashed) {
            return;
        }

        $this->dispatcher->forEntryDeleted($event->element);
    }
}
