<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Mcp;

use aodihis\craftpipeline\Plugin;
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
        'properties' => [
            'pipelineId' => ['type' => 'integer', 'minimum' => 1],
            'status' => ['type' => 'string', 'enum' => ['queued', 'running', 'succeeded', 'failed', 'skipped']],
            'from' => ['type' => 'string', 'description' => 'Inclusive start date in YYYY-MM-DD format.'],
            'to' => ['type' => 'string', 'description' => 'Inclusive end date in YYYY-MM-DD format.'],
        ],
        'additionalProperties' => false,
    ];

    public function __construct(
        private Runs $runs,
    ) {}

    /**
     * @param array{pipelineId?: int, status?: string, from?: string, to?: string} $filters
     * @return array{count: int, total: int, limit: int, offset: int, nextOffset: int|null, runs: list<array<string, mixed>>}
     */
    #[McpTool(
        name: 'pipeline_runs_list',
        description: 'Queries pipeline runs newest first, optionally filtered by pipelineId, status, and date range (YYYY-MM-DD).',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_VIEW_RUNS)]
    public function listRuns(
        #[Schema(definition: self::FILTERS_SCHEMA)]
        array $filters = [],
        #[Schema(minimum: 1, maximum: self::MAX_RUN_LIMIT)]
        int $limit = self::DEFAULT_RUN_LIMIT,
        #[Schema(minimum: 0)]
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
        description: 'Gets a single pipeline run by ID or UID, including all recorded step inputs, outputs, errors, token counts, and durations.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission(Plugin::PERMISSION_VIEW_RUNS)]
    public function getRun(?int $id = null, #[Schema(format: 'uuid')] ?string $uid = null): array
    {
        if (($id === null) === ($uid === null)) {
            throw new ToolCallException('Provide exactly one of: id, uid.');
        }

        $run = $id !== null ? $this->runs->find($id) : $this->runs->findByUid((string) $uid);

        if ($run === null) {
            throw new ToolCallException('Run not found.');
        }

        return ['run' => McpSerializer::runDetail($run)];
    }
}
