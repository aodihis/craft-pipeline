<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Mcp;

use aodihis\craftpipeline\Data\FieldValueCast;
use aodihis\craftpipeline\Data\TriggerSelector;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\CircuitBreaker;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\TriggerDispatcher;
use CraftCms\Cms\Mcp\Attributes\RequiresPermission;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;
use Mcp\Server\Exception\ToolCallException;

/**
 * Exposes pipeline pause, resume, and manual-run tools to Craft MCP and AI.
 */
final readonly class PipelineOperationCapabilities
{
    private const array RUN_OPTIONS_SCHEMA = [
        'type' => 'object',
        'description' => 'Optional manual-run controls for multi-trigger or multi-site pipelines.',
        'properties' => [
            'siteId' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'Optional Craft site ID used when loading the entry on multi-site installs.',
            ],
            'triggerHandle' => [
                'type' => 'string',
                'description' => 'Optional manual trigger handle when a pipeline has multiple manual triggers.',
            ],
        ],
        'additionalProperties' => false,
    ];

    public function __construct(
        private Pipelines $pipelines,
        private CircuitBreaker $breaker,
        private TriggerDispatcher $dispatcher,
    ) {}

    /** @return array{pipeline: array<string, mixed>} */
    #[McpTool(
        name: 'pipeline_pause',
        description: 'Use when pausing an active pipeline so its triggers stop queueing runs until resumed.',
        annotations: new ToolAnnotations(destructiveHint: false, idempotentHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function pause(
        #[Schema(
            minimum: 1,
            description: 'Numeric pipeline ID from pipeline_list. Provide exactly one of id or uid, not both.',
        )]
        ?int $id = null,
        #[Schema(
            format: 'uuid',
            description: 'Pipeline UUID from pipeline_list. Provide exactly one of id or uid, not both.',
        )]
        ?string $uid = null,
        #[Schema(maxLength: 255, description: 'Optional human-readable pause reason recorded on the pipeline.')]
        ?string $reason = null,
    ): array {
        $pipeline = $this->findPipeline($id, $uid);
        $trimmed = $reason !== null ? trim($reason) : '';
        $nextReason = $trimmed !== '' ? $trimmed : 'Paused manually.';

        if ($pipeline->pausedAt === null || $trimmed !== '' && $pipeline->pausedReason !== $nextReason) {
            $this->breaker->pause($pipeline, $nextReason);
        }

        return ['pipeline' => McpSerializer::pipelineDetail($pipeline)];
    }

    /** @return array{pipeline: array<string, mixed>} */
    #[McpTool(
        name: 'pipeline_resume',
        description: 'Use when resuming a paused pipeline so its triggers can queue runs again.',
        annotations: new ToolAnnotations(destructiveHint: false, idempotentHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function resume(
        #[Schema(
            minimum: 1,
            description: 'Numeric pipeline ID from pipeline_list. Provide exactly one of id or uid, not both.',
        )]
        ?int $id = null,
        #[Schema(
            format: 'uuid',
            description: 'Pipeline UUID from pipeline_list. Provide exactly one of id or uid, not both.',
        )]
        ?string $uid = null,
    ): array {
        $pipeline = $this->findPipeline($id, $uid);

        if ($pipeline->pausedAt !== null) {
            $this->breaker->resume($pipeline);
        }

        return ['pipeline' => McpSerializer::pipelineDetail($pipeline)];
    }

    /**
     * @param array{siteId?: int|null, triggerHandle?: string|null} $options
     * @return array{run: array<string, mixed>}
     */
    #[McpTool(
        name: 'pipeline_run',
        description: 'Use when queueing a live execution for an enabled, unpaused pipeline that has a manual trigger. Unlike pipeline_dry_run, this queues a real run that performs entry writes, asset saves, HTTP requests, and emails.',
        annotations: new ToolAnnotations(destructiveHint: false, idempotentHint: false),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function run(
        #[Schema(
            minimum: 1,
            description: 'Numeric pipeline ID from pipeline_list. Provide exactly one of id or uid, not both.',
        )]
        ?int $id = null,
        #[Schema(
            format: 'uuid',
            description: 'Pipeline UUID from pipeline_list. Provide exactly one of id or uid, not both.',
        )]
        ?string $uid = null,
        #[Schema(minimum: 1, description: 'Optional Craft entry ID to supply as the manual trigger payload.')]
        ?int $entryId = null,
        #[Schema(definition: self::RUN_OPTIONS_SCHEMA)]
        array $options = [],
    ): array {
        $pipeline = $this->findPipeline($id, $uid);
        $trigger = TriggerSelector::forManualRun($pipeline, $options);

        if ($trigger === null) {
            throw new ToolCallException('Pipeline has no matching manual trigger.');
        }

        $trigger->setRelation('pipeline', $pipeline);
        $siteId = FieldValueCast::positiveInt($options['siteId'] ?? null);
        $run = $this->dispatcher->dispatch($trigger, $entryId, siteId: $siteId);

        if ($run === null) {
            throw new ToolCallException(TriggerSelector::blockedReason($pipeline));
        }

        $run->setRelation('pipeline', $pipeline);
        $run->setRelation('trigger', $trigger);

        return ['run' => McpSerializer::runSummary($run)];
    }

    private function findPipeline(?int $id, ?string $uid): Pipeline
    {
        if (($id === null) === ($uid === null)) {
            throw new ToolCallException('Provide exactly one of: id, uid.');
        }

        $pipeline = $id !== null ? $this->pipelines->find($id) : $this->pipelines->findByUid((string) $uid);

        if ($pipeline === null) {
            throw new ToolCallException('Pipeline not found.');
        }

        return $pipeline;
    }
}
