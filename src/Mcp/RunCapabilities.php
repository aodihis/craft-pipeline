<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Mcp;

use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\RunRetrier;
use aodihis\craftpipeline\Services\Runs;
use CraftCms\Cms\Mcp\Attributes\RequiresPermission;
use InvalidArgumentException;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;
use Mcp\Server\Exception\ToolCallException;

/**
 * Exposes pipeline run query tools to Craft MCP and AI.
 */
final readonly class RunCapabilities
{
    private const int DEFAULT_RUN_LIMIT = 25;

    private const int MAX_RUN_LIMIT = 100;

    private const array FILTERS_SCHEMA = [
        'type' => 'object',
        'description' => 'Optional filter criteria to narrow returned runs. Omit or pass {} to query all runs.',
        'properties' => [
            'pipelineId' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'Filter to runs belonging to this numeric pipeline ID (from pipeline_list).',
            ],
            'status' => [
                'type' => 'string',
                'enum' => ['queued', 'running', 'succeeded', 'failed'],
                'description' => 'Filter by run status: queued, running, succeeded, or failed.',
            ],
            'from' => [
                'type' => 'string',
                'description' => 'Inclusive start date in YYYY-MM-DD format (e.g. 2026-01-01).',
            ],
            'to' => [
                'type' => 'string',
                'description' => 'Inclusive end date in YYYY-MM-DD format (e.g. 2026-01-31).',
            ],
        ],
        'additionalProperties' => false,
    ];

    public function __construct(
        private Runs $runs,
        private RunRetrier $retrier,
    ) {}

    /**
     * @param array{pipelineId?: int, status?: string, from?: string, to?: string} $filters
     * @return array{count: int, total: int, limit: int, offset: int, nextOffset: int|null, runs: list<array<string, mixed>>}
     */
    #[McpTool(
        name: 'pipeline_runs_list',
        description: 'Use when auditing pipeline execution history, checking recent failures, or finding a run ID or UID to inspect. Returns runs newest first with optional filters and pagination.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_VIEW_RUNS)]
    public function listRuns(
        #[Schema(definition: self::FILTERS_SCHEMA)]
        array $filters = [],
        #[Schema(
            minimum: 1,
            maximum: self::MAX_RUN_LIMIT,
            description: 'Maximum number of runs to return per page (1–100; defaults to 25).',
        )]
        int $limit = self::DEFAULT_RUN_LIMIT,
        #[Schema(
            minimum: 0,
            description: 'Zero-based number of runs to skip for pagination (pass nextOffset from the previous response; defaults to 0).',
        )]
        int $offset = 0,
    ): array {
        try {
            $runFilters = McpSerializer::runFilters($filters);
        } catch (InvalidArgumentException $exception) {
            throw new ToolCallException($exception->getMessage(), previous: $exception);
        }

        $clampedLimit = max(1, min($limit, self::MAX_RUN_LIMIT));
        $clampedOffset = max(0, $offset);

        ['runs' => $runs, 'total' => $total] = $this->runs->search($runFilters, $clampedLimit, $clampedOffset);
        $count = $runs->count();
        $nextOffset = ($clampedOffset + $count) < $total ? $clampedOffset + $count : null;

        return [
            'count' => $count,
            'total' => $total,
            'limit' => $clampedLimit,
            'offset' => $clampedOffset,
            'nextOffset' => $nextOffset,
            'runs' => $runs->map(McpSerializer::runSummary(...))->values()->all(),
        ];
    }

    /** @return array{run: array<string, mixed>} */
    #[McpTool(
        name: 'pipeline_runs_get',
        description: 'Use when debugging or inspecting a specific pipeline run by ID or UID to view every executed step\'s input, output, error message, token count, and duration.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_VIEW_RUNS)]
    public function getRun(
        #[Schema(
            minimum: 1,
            description: 'Numeric run ID from pipeline_runs_list or pipeline_dry_run. Provide exactly one of id or uid, not both.',
        )]
        ?int $id = null,
        #[Schema(
            format: 'uuid',
            description: 'Run UUID from pipeline_runs_list or pipeline_dry_run. Provide exactly one of id or uid, not both.',
        )]
        ?string $uid = null,
    ): array {
        if (($id === null) === ($uid === null)) {
            throw new ToolCallException('Provide exactly one of: id, uid.');
        }

        $run = $id !== null ? $this->runs->find($id) : $this->runs->findByUid((string) $uid);

        if ($run === null) {
            throw new ToolCallException('Run not found.');
        }

        return ['run' => McpSerializer::runDetail($run)];
    }

    /** @return array{run: array<string, mixed>} */
    #[McpTool(
        name: 'pipeline_runs_retry',
        description: 'Use when queueing a retry of a finished live pipeline run by ID or UID. Choose mode "all" (default) to re-run from the first step or "fromFailed" to resume from the failed step.',
        annotations: new ToolAnnotations(destructiveHint: false, idempotentHint: false),
    )]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE_PIPELINES)]
    public function retryRun(
        #[Schema(
            minimum: 1,
            description: 'Numeric run ID from pipeline_runs_list. Provide exactly one of id or uid, not both.',
        )]
        ?int $id = null,
        #[Schema(
            format: 'uuid',
            description: 'Run UUID from pipeline_runs_list. Provide exactly one of id or uid, not both.',
        )]
        ?string $uid = null,
        #[Schema(
            enum: ['all', 'fromFailed'],
            description: 'Retry mode: "all" re-runs every step from the beginning; "fromFailed" resumes from the failed step.',
        )]
        string $mode = 'all',
    ): array {
        if (($id === null) === ($uid === null)) {
            throw new ToolCallException('Provide exactly one of: id, uid.');
        }

        $source = $id !== null ? $this->runs->find($id) : $this->runs->findByUid((string) $uid);

        if ($source === null) {
            throw new ToolCallException('Run not found.');
        }

        try {
            $retried = match ($mode) {
                'all' => $this->retrier->retryAll($source),
                'fromFailed' => $this->retrier->retryFromFailed($source),
                default => throw new InvalidArgumentException("Invalid retry mode: {$mode}."),
            };
        } catch (InvalidArgumentException $exception) {
            throw new ToolCallException($exception->getMessage(), previous: $exception);
        }

        $retried->setRelation('pipeline', $source->pipeline);
        $retried->setRelation('trigger', $source->trigger ?? $source->pipeline->triggers->first());

        return ['run' => McpSerializer::runSummary($retried)];
    }
}
