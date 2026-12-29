<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Elements\Actions;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\TriggerDispatcher;
use CraftCms\Cms\Element\Actions\ElementAction;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use CraftCms\Cms\Entry\Elements\Entry;
use Override;

use function CraftCms\Cms\currentUser;

/**
 * Queues a manual pipeline run for each selected entry on the Craft Entries index.
 */
final class RunPipelineAction extends ElementAction
{
    public int $pipelineId = 0;

    public string $pipelineName = '';

    #[Override]
    public function getTriggerLabel(): string
    {
        return 'Run pipeline: ' . $this->pipelineName;
    }

    #[Override]
    public function performAction(ElementQueryInterface $query): bool
    {
        if (currentUser()?->can(Plugin::PERMISSION_MANAGE_PIPELINES) !== true) {
            $this->setMessage('You are not permitted to run pipelines.');

            return false;
        }

        $pipeline = app(Pipelines::class)->find($this->pipelineId);
        $trigger = $pipeline?->triggers->first(static fn(Trigger $item): bool => $item->type === TriggerType::Manual);

        if ($pipeline === null || $trigger === null || !$pipeline->enabled || $pipeline->pausedAt !== null) {
            $this->setMessage('Pipeline is unavailable or has no manual trigger.');

            return false;
        }

        $trigger->setRelation('pipeline', $pipeline);
        $dispatcher = app(TriggerDispatcher::class);
        $queued = 0;

        foreach ($query->cursor() as $element) {
            if (!$element instanceof Entry || $element->id === null) {
                continue;
            }

            if ($dispatcher->dispatch($trigger, $element->id, siteId: $element->siteId) !== null) {
                $queued++;
            }
        }

        $label = $queued === 1 ? '1 run' : "{$queued} runs";
        $this->setMessage("Queued {$label} for “{$pipeline->name}”.");

        return $queued > 0;
    }
}
