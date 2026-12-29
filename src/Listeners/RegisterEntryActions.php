<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Listeners;

use aodihis\craftpipeline\Elements\Actions\RunPipelineAction;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Element\Events\ElementActionsResolving;
use CraftCms\Cms\Entry\Elements\Entry;

use function CraftCms\Cms\currentUser;

/**
 * Registers "Run pipeline" bulk element actions for enabled manual pipelines on the Entries index.
 */
final class RegisterEntryActions
{
    public function __construct(
        private readonly Pipelines $pipelines,
    ) {}

    public function __invoke(ElementActionsResolving $event): void
    {
        if ($event->elementType !== Entry::class || currentUser()?->can(Plugin::PERMISSION_MANAGE_PIPELINES) !== true) {
            return;
        }

        $seen = [];

        foreach ($this->pipelines->enabledFor(TriggerType::Manual) as $trigger) {
            $pipeline = $trigger->pipeline;

            if (array_key_exists($pipeline->id, $seen)) {
                continue;
            }

            $seen[$pipeline->id] = true;

            $event->actions[] = new RunPipelineAction([
                'pipelineId' => (int) $pipeline->id,
                'pipelineName' => $pipeline->name,
            ]);
        }
    }
}
