<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Data\RunPipelineSpec;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\TriggerDispatcher;
use aodihis\craftpipeline\Services\Twig;
use RuntimeException;

/**
 * Queues another pipeline asynchronously while preserving chain tracking and loop guards.
 */
final class RunPipelineStep extends BaseStep
{
    public function __construct(
        private readonly Twig $twig,
        private readonly Pipelines $pipelines,
        private readonly TriggerDispatcher $dispatcher,
    ) {}

    public static function type(): string
    {
        return 'runPipeline';
    }

    public static function label(): string
    {
        return 'Run pipeline';
    }

    public function run(RunContext $context, array $settings): array
    {
        $spec = RunPipelineSpec::fromSettings($settings, $context, $this->twig, $this->pipelines);
        $childChain = (Chain::fromContext() ?? Chain::start())->next();

        if ($context->dryRun) {
            $blocked = $childChain->blockReason($spec->target);

            if ($blocked !== null) {
                throw new RuntimeException($blocked);
            }

            return [
                'dryRun' => true,
                'pipelineId' => (int) $spec->target->id,
                'pipelineName' => $spec->target->name,
                'triggerHandle' => $spec->trigger->handle,
                'runId' => null,
                'status' => 'dryRun',
                'dispatched' => false,
                'entryId' => $spec->entryId,
                'input' => $spec->input,
            ];
        }

        $spec->trigger->setRelation('pipeline', $spec->target);

        $run = $this->dispatcher->dispatchSubPipeline(
            $spec->trigger,
            $childChain,
            $spec->entryId,
            $spec->siteId,
            $spec->input,
        );

        return [
            'pipelineId' => (int) $spec->target->id,
            'pipelineName' => $spec->target->name,
            'triggerHandle' => $spec->trigger->handle,
            'runId' => (int) $run->id,
            'status' => RunStatus::Queued->value,
            'dispatched' => true,
        ];
    }
}
