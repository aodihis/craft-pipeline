<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Mcp;

use aodihis\craftpipeline\Data\NodeDefinition;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\AiOptions;
use aodihis\craftpipeline\Services\EditorOptions;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\Steps;
use CraftCms\Cms\Ai\Enums\Modality;
use CraftCms\Cms\Mcp\Attributes\RequiresPermission;
use InvalidArgumentException;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;
use Mcp\Server\Exception\ToolCallException;

/**
 * Exposes pipeline management tools to Craft MCP and AI.
 */
final readonly class PipelineCapabilities
{
    private const array TRIGGERS_SCHEMA = [
        'type' => 'array',
        'minItems' => 1,
        'description' => 'One or more triggers that start the pipeline.',
        'items' => [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'description' => 'Existing trigger ID when updating.'],
                'handle' => [
                    'type' => 'string',
                    'description' => 'Unique node handle (letters, numbers, underscores; optional, auto-generated if omitted).',
                ],
                'type' => [
                    'type' => 'string',
                    'enum' => ['entryCreated', 'entrySaved', 'entryRemoved', 'schedule', 'manual'],
                ],
                'settings' => ['type' => 'object', 'additionalProperties' => true],
            ],
            'required' => ['type'],
            'additionalProperties' => false,
        ],
    ];

    private const array STEPS_SCHEMA = [
        'type' => 'array',
        'description' => 'Ordered list of steps to execute.',
        'items' => [
            'type' => 'object',
            'properties' => [
                'handle' => [
                    'type' => 'string',
                    'description' => 'Unique node handle (letters, numbers, underscores; cannot start with a number or be reserved).',
                ],
                'type' => ['type' => 'string', 'description' => 'Registered step type from pipeline_schema.'],
                'settings' => ['type' => 'object', 'additionalProperties' => true],
            ],
            'required' => ['handle', 'type'],
            'additionalProperties' => false,
        ],
    ];

    private const array NULLABLE_TRIGGERS_SCHEMA = [
        ...self::TRIGGERS_SCHEMA,
        'type' => ['array', 'null'],
    ];

    private const array NULLABLE_STEPS_SCHEMA = [
        ...self::STEPS_SCHEMA,
        'type' => ['array', 'null'],
    ];

    public function __construct(
        private Pipelines $pipelines,
        private Steps $steps,
        private EditorOptions $editorOptions,
        private AiOptions $aiOptions,
        private Runner $runner,
    ) {}

    /** @return array<string, mixed> */
    #[McpTool(
        name: 'pipeline_schema',
        description: 'Returns trigger types, registered step types (built-in and custom), and Craft context (sections, entry types with fields, sites, volumes, authors, AI providers) needed to create or update a pipeline.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function schema(): array
    {
        $triggers = array_map(static fn(TriggerType $type): array => [
            'type' => $type->value,
            'label' => $type->label(),
            'defaultHandle' => $type->defaultHandle(),
        ], TriggerType::cases());

        $stepTypes = array_map(fn(string $type): array => [
            'type' => $type,
            'label' => $this->steps->make($type)::label(),
        ], $this->steps->types());

        return [
            'triggers' => $triggers,
            'steps' => $stepTypes,
            'customSteps' => $this->steps->customDefinitions(),
            'reservedHandles' => NodeDefinition::RESERVED_HANDLES,
            'sections' => $this->editorOptions->sections(),
            'entryTypes' => $this->editorOptions->entryTypes(),
            'sites' => $this->editorOptions->sites(),
            'volumes' => $this->editorOptions->volumes(),
            'authors' => $this->editorOptions->authors(),
            'ai' => [
                'text' => $this->aiOptions->forEditor(Modality::Text),
                'image' => $this->aiOptions->forEditor(Modality::Image),
            ],
        ];
    }

    /** @return array{count: int, pipelines: list<array<string, mixed>>} */
    #[McpTool(
        name: 'pipeline_list',
        description: 'Lists pipelines with their status, triggers, step count, and latest run summary.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function list(?bool $enabled = null): array
    {
        $items = $this->pipelines->all();

        if ($enabled !== null) {
            $items = $items->filter(static fn(Pipeline $pipeline): bool => $pipeline->enabled === $enabled);
        }

        $pipelines = $items
            ->map(McpSerializer::pipelineSummary(...))
            ->values()
            ->all();

        return ['count' => count($pipelines), 'pipelines' => $pipelines];
    }

    /** @return array{pipeline: array<string, mixed>} */
    #[McpTool(
        name: 'pipeline_get',
        description: 'Gets a pipeline definition, including its triggers and ordered steps, by ID or UID.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function get(?int $id = null, #[Schema(format: 'uuid')] ?string $uid = null): array
    {
        return ['pipeline' => McpSerializer::pipelineDetail($this->findPipeline($id, $uid))];
    }

    /**
     * @param list<array{id?: int|null, handle?: string|null, type: string, settings?: array<string, mixed>|null}> $triggers
     * @param list<array{handle: string, type: string, settings?: array<string, mixed>|null}> $steps
     * @return array{pipeline: array<string, mixed>}
     */
    #[McpTool(
        name: 'pipeline_create',
        description: 'Creates a new pipeline. New pipelines default to disabled (enabled: false) so they can be reviewed or dry-run before enabling. Call pipeline_schema first to inspect valid trigger types, step types, and Craft IDs.',
        annotations: new ToolAnnotations(destructiveHint: false, idempotentHint: false),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function create(
        #[Schema(minLength: 1, maxLength: 255)]
        string $name,
        #[Schema(definition: self::TRIGGERS_SCHEMA)]
        array $triggers,
        #[Schema(definition: self::STEPS_SCHEMA)]
        array $steps = [],
        bool $enabled = false,
    ): array {
        return $this->persist(null, [
            'name' => $name,
            'enabled' => $enabled,
            'triggers' => $triggers,
            'steps' => $steps,
        ]);
    }

    /**
     * @param list<array{id?: int|null, handle?: string|null, type: string, settings?: array<string, mixed>|null}>|null $triggers
     * @param list<array{handle: string, type: string, settings?: array<string, mixed>|null}>|null $steps
     * @return array{pipeline: array<string, mixed>}
     */
    #[McpTool(
        name: 'pipeline_update',
        description: 'Updates an existing pipeline by ID. Omitted fields keep their current values.',
        annotations: new ToolAnnotations(destructiveHint: false, idempotentHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function update(
        #[Schema(minimum: 1)]
        int $id,
        #[Schema(minLength: 1, maxLength: 255)]
        ?string $name = null,
        ?bool $enabled = null,
        #[Schema(definition: self::NULLABLE_TRIGGERS_SCHEMA)]
        ?array $triggers = null,
        #[Schema(definition: self::NULLABLE_STEPS_SCHEMA)]
        ?array $steps = null,
    ): array {
        $pipeline = $this->findPipeline($id, null);

        $resolvedTriggers = $triggers ?? $pipeline
            ->triggers
            ->map(static fn(Trigger $trigger): array => [
                'id' => $trigger->id,
                'handle' => $trigger->handle,
                'type' => $trigger->type->value,
                'settings' => $trigger->settings ?? [],
            ])
            ->values()
            ->all();

        return $this->persist($pipeline, [
            'name' => $name ?? $pipeline->name,
            'enabled' => $enabled ?? $pipeline->enabled,
            'triggers' => $resolvedTriggers,
            'steps' => $steps ?? $pipeline->steps,
        ]);
    }

    /** @return array{deleted: true, id: int, uid: string} */
    #[McpTool(
        name: 'pipeline_delete',
        description: 'Permanently deletes a pipeline, its triggers, and its run history by ID or UID.',
        annotations: new ToolAnnotations(destructiveHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function delete(?int $id = null, #[Schema(format: 'uuid')] ?string $uid = null): array
    {
        $pipeline = $this->findPipeline($id, $uid);
        $deletedId = (int) $pipeline->id;
        $deletedUid = (string) $pipeline->uid;
        $this->pipelines->delete($pipeline);

        return ['deleted' => true, 'id' => $deletedId, 'uid' => $deletedUid];
    }

    /** @return array{run: array<string, mixed>} */
    #[McpTool(
        name: 'pipeline_dry_run',
        description: 'Executes a pipeline in dry-run mode without entry writes, asset saves, emails, or HTTP requests (AI text steps still call the configured provider), and returns per-step results.',
        annotations: new ToolAnnotations(destructiveHint: false),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function dryRun(
        ?int $id = null,
        #[Schema(format: 'uuid')]
        ?string $uid = null,
        #[Schema(minimum: 1, description: 'Optional Craft entry ID to supply as trigger payload.')]
        ?int $entryId = null,
    ): array {
        $pipeline = $this->findPipeline($id, $uid);
        $trigger = $pipeline->triggers->first();

        if ($trigger === null) {
            throw new ToolCallException('Pipeline has no triggers.');
        }

        $trigger->setRelation('pipeline', $pipeline);
        $run = $this->runner->dryRun($trigger, $entryId);
        $run->setRelation('pipeline', $pipeline);
        $run->setRelation('trigger', $trigger);
        $run->load(['steps' => static fn($query) => $query->orderBy('position')->orderBy('id')]);

        return ['run' => McpSerializer::runDetail($run)];
    }

    /**
     * @param array{
     *     name: string,
     *     enabled: bool,
     *     triggers: list<array{id?: int|null, handle?: string|null, type: string, settings?: array<string, mixed>|null}>,
     *     steps: list<array{handle: string, type: string, settings?: array<string, mixed>|null}>,
     * } $data
     * @return array{pipeline: array<string, mixed>}
     */
    private function persist(?Pipeline $pipeline, array $data): array
    {
        $validTypes = $this->steps->types();

        foreach ($data['steps'] as $step) {
            if (!in_array($step['type'], $validTypes, strict: true)) {
                throw new ToolCallException("Unknown step type: {$step['type']}.");
            }
        }

        try {
            $saved = $this->pipelines->save($pipeline, $data);
        } catch (InvalidArgumentException $exception) {
            throw new ToolCallException($exception->getMessage(), previous: $exception);
        }

        return ['pipeline' => McpSerializer::pipelineDetail($saved)];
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
