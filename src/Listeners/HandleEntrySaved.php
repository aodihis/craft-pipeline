<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Listeners;

use aodihis\craftpipeline\Services\TriggerDispatcher;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Element\Events\ElementSaved;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\User\Elements\User;

/**
 * Forwards entry, asset and user saves to the trigger dispatcher.
 */
final class HandleEntrySaved
{
    public function __construct(
        private readonly TriggerDispatcher $dispatcher,
    ) {}

    public function __invoke(ElementSaved $event): void
    {
        if ($event->element instanceof Entry) {
            $this->dispatcher->forEntrySaved($event->element);

            return;
        }

        if ($event->element instanceof Asset) {
            $this->dispatcher->forAssetSaved($event->element);

            return;
        }

        if ($event->element instanceof User) {
            $this->dispatcher->forUserSaved($event->element);
        }
    }
}
