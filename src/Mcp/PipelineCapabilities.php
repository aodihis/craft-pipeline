<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Mcp;

use aodihis\craftpipeline\Data\FieldValueCast;
use aodihis\craftpipeline\Data\NodeDefinition;
use aodihis\craftpipeline\Data\TriggerSelector;
use aodihis\craftpipeline\Enums\DryRunMode;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\AiOptions;
use aodihis\craftpipeline\Services\EditorOptions;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Services\Triggers;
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
        'description' => 'One or more triggers that start the pipeline. Call pipeline_schema first and populate each trigger\'s settings object according to triggers[].settings for its type instead of guessing keys or leaving required settings empty.',
        'items' => [
            'type' => 'object',
            'properties' => [
                'id' => [
                    'type' => 'integer',
                    'description' => 'Existing trigger ID from pipeline_get when updating an existing trigger. Omit when creating a new trigger.',
                ],
                'handle' => [
                    'type' => 'string',
                    'description' => 'Unique node handle across all triggers and steps in the pipeline (letters, numbers, underscores; must start with a letter or underscore; cannot be reserved: loop, true, false, null). Optional—auto-generated from the trigger type if omitted. Referenced in Twig as {{ handle.data.entry }}.',
                ],
                'type' => [
                    'type' => 'string',
                    'description' => 'Registered built-in or custom trigger type from pipeline_schema (e.g. entryCreated, entrySaved, entryRemoved, assetSaved, userCreated, userSaved, schedule, manual, or a custom trigger type).',
                ],
                'settings' => [
                    'type' => 'object',
                    'additionalProperties' => true,
                    'description' => 'Trigger settings matching triggers[].settings from pipeline_schema. Required keys depend on type: schedule requires frequency (plus runAt, time, dayOfWeek, dayOfMonth, or cron depending on frequency); entryCreated/entrySaved/entryRemoved accept optional sections, entryTypes, and sites integer ID arrays; userSaved accepts optional groups integer IDs and changedFields handles; userCreated and manual use {}.',
                ],
            ],
            'required' => ['type'],
            'additionalProperties' => false,
        ],
    ];

    private const array STEPS_SCHEMA = [
        'type' => 'array',
        'description' => 'Ordered list of steps to execute. Call pipeline_schema first and populate each step\'s settings object using the exact keys in steps[].settings (or customSteps[].fields) for its type. Never send empty {} for steps that have required settings.',
        'items' => [
            'type' => 'object',
            'properties' => [
                'handle' => [
                    'type' => 'string',
                    'description' => 'Unique node handle across all triggers and steps in the pipeline (letters, numbers, underscores; must start with a letter or underscore; cannot be reserved: loop, true, false, null). Later steps read this step\'s outputs via {{ handle.data.<outputKey> }} (or {{ handle.data }} / {{ handle.data.<key> }} for transform steps).',
                ],
                'type' => [
                    'type' => 'string',
                    'description' => 'Registered built-in or custom step type from pipeline_schema (e.g. continueIf, loopStart, loopEnd, transform, delay, runPipeline, clearCache, findEntries, createEntry, updateEntry, deleteEntry, updateAsset, findUsers, updateUser, agent, aiImage, httpRequest, sendEmail, or a custom step type).',
                ],
                'settings' => [
                    'type' => 'object',
                    'additionalProperties' => true,
                    'description' => 'Step settings matching steps[].settings from pipeline_schema. Populate all required keys for the chosen step type (e.g. continueIf: expression; loopStart: items; transform: value; delay: amount/unit or until; runPipeline: pipeline; clearCache: targets or tags; findEntries/findUsers: limit; createEntry: section; agent: prompt; aiImage: prompt + volume; httpRequest: url; sendEmail: to + subject). Use {} only for steps with no settings (such as loopEnd).',
                ],
            ],
            'required' => ['handle', 'type'],
            'additionalProperties' => false,
        ],
    ];

    private const array UPDATE_TRIGGERS_SCHEMA = [
        ...self::TRIGGERS_SCHEMA,
        'type' => ['array', 'null'],
        'description' => 'Complete replacement list of triggers (at least one). Omit or pass null to keep the current triggers unchanged. When provided, this replaces every trigger on the pipeline—call pipeline_get first and include all unchanged triggers with only their previous id, handle, type, and full settings (omit read-only fields such as nextRunAt) so existing triggers are not deleted or reset.',
    ];

    private const array UPDATE_STEPS_SCHEMA = [
        ...self::STEPS_SCHEMA,
        'type' => ['array', 'null'],
        'description' => 'Complete replacement list of ordered steps. Omit or pass null to keep the current steps unchanged. When provided, this replaces the entire step list—call pipeline_get first and include every unchanged step with its previous handle, type, and full settings object, modifying only what needs to change.',
    ];

    private const array DRY_RUN_OPTIONS_SCHEMA = [
        'type' => 'object',
        'description' => 'Optional dry-run controls for multi-trigger or multi-site pipelines and AI preview mode.',
        'properties' => [
            'siteId' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'Optional Craft site ID used when loading the triggering entry on multi-site installs.',
            ],
            'userId' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'Optional Craft user ID to supply as the trigger payload ({{ <trigger_handle>.data.user }}) when testing userCreated or userSaved pipelines.',
            ],
            'triggerHandle' => [
                'type' => 'string',
                'description' => 'Optional trigger handle to execute when a pipeline has multiple triggers. Defaults to the first trigger.',
            ],
            'aiMode' => [
                'type' => 'string',
                'enum' => ['live', 'skip'],
                'description' => 'Whether AI text steps call the live provider ("live", default) or return rendered prompt previews without spending tokens ("skip").',
            ],
        ],
        'additionalProperties' => false,
    ];

    public function __construct(
        private Pipelines $pipelines,
        private Steps $steps,
        private Triggers $triggers,
        private EditorOptions $editorOptions,
        private Runner $runner,
    ) {}

    /** @return array<string, mixed> */
    #[McpTool(
        name: 'pipeline_schema',
        description: 'Use before calling pipeline_create or pipeline_update to inspect every trigger type, registered step type (built-in and custom), exact settings keys/types, step output keys, Twig variable syntax, and Craft IDs (sections, entry types with fields, sites, volumes, authors, user groups, user fields, AI providers). Always read the returned settings schemas instead of guessing keys or passing empty settings.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function schema(): array
    {
        $customTriggers = $this->triggers->customDefinitions();
        $customTriggersByType = array_column($customTriggers, column_key: null, index_key: 'type');
        $customSteps = $this->steps->customDefinitions();
        $customByType = array_column($customSteps, column_key: null, index_key: 'type');
        $aiOptions = app(AiOptions::class);

        $triggers = array_map(fn(string $type): array => [
            'type' => $type,
            'label' => $this->triggers->label($type),
            'defaultHandle' => $this->triggers->defaultHandle($type),
            ...NodeSchemas::trigger($type, $customTriggersByType[$type] ?? null),
        ], $this->triggers->types());

        $stepTypes = array_map(fn(string $type): array => [
            'type' => $type,
            'label' => $this->steps->make($type)::label(),
            ...NodeSchemas::step($type, $customByType[$type] ?? null),
        ], $this->steps->types());

        return [
            'triggers' => $triggers,
            'customTriggers' => $customTriggers,
            'steps' => $stepTypes,
            'customSteps' => $customSteps,
            'twig' => NodeSchemas::twigReference(),
            'reservedHandles' => NodeDefinition::RESERVED_HANDLES,
            'sections' => $this->editorOptions->sections(),
            'entryTypes' => $this->editorOptions->entryTypes(),
            'sites' => $this->editorOptions->sites(),
            'volumes' => $this->editorOptions->volumes(),
            'authors' => $this->editorOptions->authors(),
            'userGroups' => $this->editorOptions->userGroups(),
            'userFields' => $this->editorOptions->userFields(),
            'pipelines' => $this->editorOptions->pipelines(),
            'ai' => [
                'text' => $aiOptions->forEditor(Modality::Text),
                'image' => $aiOptions->forEditor(Modality::Image),
            ],
        ];
    }

    /** @return array{count: int, pipelines: list<array<string, mixed>>} */
    #[McpTool(
        name: 'pipeline_list',
        description: 'Use when discovering existing pipelines, finding a pipeline ID or UID, checking whether pipelines are enabled or paused, or viewing a quick summary of triggers, step counts, and latest run statuses.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function list(
        #[Schema(
            description: 'Optional status filter: pass true for enabled pipelines only, false for disabled pipelines only, or omit/null to list all pipelines.',
        )]
        ?bool $enabled = null,
    ): array {
        $items = $this->pipelines->all()->when($enabled !== null, static fn($collection) => $collection->filter(
            static fn(Pipeline $pipeline): bool => $pipeline->enabled === $enabled,
        ));

        $pipelines = $items
            ->map(McpSerializer::pipelineSummary(...))
            ->values()
            ->all();

        return ['count' => count($pipelines), 'pipelines' => $pipelines];
    }

    /** @return array{pipeline: array<string, mixed>} */
    #[McpTool(
        name: 'pipeline_get',
        description: 'Use when inspecting a pipeline\'s full configuration (triggers, ordered steps, and all settings) by ID or UID, and always call this before pipeline_update so you can preserve unchanged fields, triggers, and steps.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function get(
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
        return ['pipeline' => McpSerializer::pipelineDetail($this->findPipeline($id, $uid))];
    }

    /**
     * @param list<array{id?: int|null, handle?: string|null, type: string, settings?: array<string, mixed>|null}> $triggers
     * @param list<array{handle: string, type: string, settings?: array<string, mixed>|null}> $steps
     * @return array{pipeline: array<string, mixed>}
     */
    #[McpTool(
        name: 'pipeline_create',
        description: 'Use when creating a new pipeline after calling pipeline_schema to confirm valid trigger types, step types, required settings keys, and Craft IDs. New pipelines default to disabled (enabled: false) so you can review or test them with pipeline_dry_run before enabling.',
        annotations: new ToolAnnotations(destructiveHint: false, idempotentHint: false),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function create(
        #[Schema(
            minLength: 1,
            maxLength: 255,
            description: 'Non-empty human-readable pipeline name shown in the Craft control panel (1–255 characters).',
        )]
        string $name,
        #[Schema(definition: self::TRIGGERS_SCHEMA)]
        array $triggers,
        #[Schema(definition: self::STEPS_SCHEMA)]
        array $steps = [],
        #[Schema(
            description: 'Whether the pipeline activates immediately. Defaults to false so you can inspect or dry-run it before enabling live triggers.',
        )]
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
        description: 'Use when changing an existing pipeline\'s name, enabled state, triggers, or steps after reading the current pipeline with pipeline_get (and pipeline_schema for any new trigger/step settings). Pass the previous value from pipeline_get for any parameter you include without changing—or omit optional top-level fields. Passing triggers or steps replaces the entire list, so always include all unchanged triggers (with only id, handle, type, and settings—omit read-only fields like nextRunAt) and all unchanged steps with their full settings.',
        annotations: new ToolAnnotations(destructiveHint: false, idempotentHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function update(
        #[Schema(
            minimum: 1,
            description: 'Numeric ID of the existing pipeline to update (from pipeline_list or pipeline_get).',
        )]
        int $id,
        #[Schema(
            minLength: 1,
            maxLength: 255,
            description: 'Pipeline name (1–255 characters). Pass the previous name from pipeline_get if unchanged, or omit/pass null to keep the current name.',
        )]
        ?string $name = null,
        #[Schema(
            description: 'Whether the pipeline is enabled (true) or disabled (false). Pass the previous enabled value from pipeline_get if unchanged, or omit/pass null to keep the current state.',
        )]
        ?bool $enabled = null,
        #[Schema(definition: self::UPDATE_TRIGGERS_SCHEMA)]
        ?array $triggers = null,
        #[Schema(definition: self::UPDATE_STEPS_SCHEMA)]
        ?array $steps = null,
    ): array {
        $pipeline = $this->findPipeline($id, null);

        $resolvedTriggers = $triggers ?? $pipeline
            ->triggers
            ->map(static fn(Trigger $trigger): array => [
                'id' => $trigger->id,
                'handle' => $trigger->handle,
                'type' => $trigger->typeValue(),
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
        description: 'Use only when the user explicitly asks to permanently delete a pipeline, its triggers, and all of its run history by ID or UID. This action cannot be undone.',
        annotations: new ToolAnnotations(destructiveHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function delete(
        #[Schema(
            minimum: 1,
            description: 'Numeric ID of the pipeline to delete (from pipeline_list or pipeline_get). Provide exactly one of id or uid, not both.',
        )]
        ?int $id = null,
        #[Schema(
            format: 'uuid',
            description: 'UUID of the pipeline to delete (from pipeline_list or pipeline_get). Provide exactly one of id or uid, not both.',
        )]
        ?string $uid = null,
    ): array {
        $pipeline = $this->findPipeline($id, $uid);
        $deletedId = (int) $pipeline->id;
        $deletedUid = (string) $pipeline->uid;
        $this->pipelines->delete($pipeline);

        return ['deleted' => true, 'id' => $deletedId, 'uid' => $deletedUid];
    }

    /**
     * @param array{siteId?: int|null, userId?: int|null, triggerHandle?: string|null, aiMode?: string|null} $options
     * @return array{run: array<string, mixed>}
     */
    #[McpTool(
        name: 'pipeline_dry_run',
        description: 'Use after creating or updating a pipeline—or when debugging—to test execution safely without entry writes, asset saves, emails, or HTTP requests (AI text steps call the configured provider unless options.aiMode is "skip") and inspect per-step inputs, outputs, and errors.',
        annotations: new ToolAnnotations(destructiveHint: false),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function dryRun(
        #[Schema(
            minimum: 1,
            description: 'Numeric ID of the pipeline to dry-run. Provide exactly one of id or uid, not both.',
        )]
        ?int $id = null,
        #[Schema(
            format: 'uuid',
            description: 'UUID of the pipeline to dry-run. Provide exactly one of id or uid, not both.',
        )]
        ?string $uid = null,
        #[Schema(
            minimum: 1,
            description: 'Optional Craft entry ID to supply as the trigger payload ({{ <trigger_handle>.data.entry }}). Pass an existing entry ID when testing entry-triggered pipelines or steps that reference the triggering entry.',
        )]
        ?int $entryId = null,
        #[Schema(definition: self::DRY_RUN_OPTIONS_SCHEMA)]
        array $options = [],
    ): array {
        $pipeline = $this->findPipeline($id, $uid);

        try {
            $trigger = TriggerSelector::requireForDryRun($pipeline, $options);
        } catch (InvalidArgumentException $exception) {
            throw new ToolCallException($exception->getMessage(), previous: $exception);
        }

        $siteId = FieldValueCast::positiveInt($options['siteId'] ?? null);
        $trigger->setRelation('pipeline', $pipeline);

        $run = $this->runner->dryRun(
            $trigger,
            $entryId,
            $siteId,
            DryRunMode::fromInput($options),
            TriggerSelector::dryRunPayload($options),
        );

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
