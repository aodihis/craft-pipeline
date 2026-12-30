<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Mcp;

use aodihis\craftpipeline\Data\RunFilters;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\RunStep;
use aodihis\craftpipeline\Models\Trigger;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Serializes pipeline and run models for MCP tool responses.
 */
final class McpSerializer
{
    /** @return array<string, mixed> */
    public static function pipelineSummary(Pipeline $pipeline): array
    {
        $latestRun = $pipeline->latestRun;

        return [
            'id' => $pipeline->id,
            'uid' => $pipeline->uid,
            'name' => $pipeline->name,
            'enabled' => $pipeline->enabled,
            'pausedAt' => $pipeline->pausedAt?->toIso8601String(),
            'pausedReason' => $pipeline->pausedReason,
            'triggers' => $pipeline
                ->triggers
                ->map(static fn(Trigger $trigger): array => [
                    'id' => $trigger->id,
                    'handle' => $trigger->handle,
                    'type' => $trigger->typeValue(),
                ])
                ->values()
                ->all(),
            'stepCount' => count($pipeline->steps),
            'latestRun' => $latestRun instanceof Run
                ? [
                    'id' => $latestRun->id,
                    'status' => $latestRun->status->value,
                    'dryRun' => $latestRun->dryRun,
                    'startedAt' => $latestRun->startedAt?->toIso8601String(),
                    'finishedAt' => $latestRun->finishedAt?->toIso8601String(),
                ]
                : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function pipelineDetail(Pipeline $pipeline): array
    {
        return [
            'id' => $pipeline->id,
            'uid' => $pipeline->uid,
            'name' => $pipeline->name,
            'enabled' => $pipeline->enabled,
            'pausedAt' => $pipeline->pausedAt?->toIso8601String(),
            'pausedReason' => $pipeline->pausedReason,
            'triggers' => $pipeline
                ->triggers
                ->map(static fn(Trigger $trigger): array => [
                    'id' => $trigger->id,
                    'handle' => $trigger->handle,
                    'type' => $trigger->typeValue(),
                    'settings' => (object) ($trigger->settings ?? []),
                    'nextRunAt' => $trigger->nextRunAt?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'steps' => array_map(static fn(array $step): array => [
                ...$step,
                'settings' => (object) $step['settings'],
            ], $pipeline->steps),
        ];
    }

    /** @return array<string, mixed> */
    public static function runSummary(Run $run): array
    {
        return [
            'id' => $run->id,
            'uid' => $run->uid,
            'pipelineId' => $run->pipelineId,
            'pipelineName' => $run->pipeline?->name,
            'triggerId' => $run->triggerId,
            'triggerHandle' => $run->trigger?->handle,
            'triggerType' => $run->trigger?->typeValue(),
            'entryId' => $run->entryId,
            'status' => $run->status->value,
            'dryRun' => $run->dryRun,
            'error' => $run->error,
            'stepsCount' => (int) ($run->steps_count ?? $run->steps->count()),
            'startedAt' => $run->startedAt?->toIso8601String(),
            'finishedAt' => $run->finishedAt?->toIso8601String(),
            'dateCreated' => $run->dateCreated?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function runDetail(Run $run): array
    {
        return [
            ...self::runSummary($run),
            'chainId' => $run->chainId,
            'depth' => $run->depth,
            'scheduledFor' => $run->scheduledFor?->toIso8601String(),
            'steps' => $run
                ->steps
                ->map(static fn(RunStep $step): array => [
                    'position' => $step->position,
                    'handle' => $step->handle,
                    'status' => $step->status,
                    'input' => $step->input,
                    'output' => $step->output,
                    'error' => $step->error,
                    'tokens' => $step->tokens,
                    'durationMs' => $step->durationMs,
                ])
                ->values()
                ->all(),
        ];
    }

    /** @param array<string, mixed> $filters */
    public static function runFilters(array $filters): RunFilters
    {
        $pipelineId = filter_var($filters['pipelineId'] ?? null, FILTER_VALIDATE_INT, ['options' => [
            'min_range' => 1,
        ]]);

        $rawStatus = $filters['status'] ?? null;
        $status = null;

        if (is_string($rawStatus) && $rawStatus !== '') {
            $status = RunStatus::tryFrom($rawStatus) ?? throw new InvalidArgumentException(
                "Invalid run status: {$rawStatus}.",
            );
        }

        return new RunFilters(
            pipelineId: is_int($pipelineId) ? $pipelineId : null,
            status: $status,
            from: self::parseDate($filters['from'] ?? null, 'from'),
            to: self::parseDate($filters['to'] ?? null, 'to'),
        );
    }

    private static function parseDate(mixed $value, string $field): ?string
    {
        $trimmed = is_string($value) ? trim($value) : '';

        if ($trimmed === '') {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);

        if (!$parsed instanceof DateTimeImmutable || $parsed->format('Y-m-d') !== $trimmed) {
            throw new InvalidArgumentException("The {$field} date must be a valid YYYY-MM-DD date.");
        }

        return $trimmed;
    }
}
