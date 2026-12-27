<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\RunFilters;
use aodihis\craftpipeline\Models\Run;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * Filters and loads pipeline runs.
 */
#[Scoped]
final class Runs
{
    /** @return LengthAwarePaginator<int, Run> */
    public function filter(RunFilters $filters, int $perPage = 25): LengthAwarePaginator
    {
        return $this->buildQuery($filters)->paginate($perPage)->withQueryString();
    }

    /**
     * Queries runs with offset pagination for API and MCP consumers.
     *
     * @return array{runs: Collection<int, Run>, total: int}
     */
    public function search(RunFilters $filters, int $limit = 25, int $offset = 0): array
    {
        $query = $this->buildQuery($filters);
        $total = (clone $query)->count();
        $runs = $query->limit($limit)->offset($offset)->get();

        return ['runs' => $runs, 'total' => $total];
    }

    public function find(int $id): ?Run
    {
        return $this->detailQuery()->find($id);
    }

    public function findForRetry(int $id): ?Run
    {
        return Run::query()->with(['pipeline.triggers', 'trigger'])->find($id);
    }

    public function findByUid(string $uid): ?Run
    {
        return $this->detailQuery()->where('uid', $uid)->first();
    }

    /**
     * Computes an ETag for a run's live status using scalar columns only.
     */
    public function statusTag(int $id, string $scope = ''): ?string
    {
        $run = Run::query()
            ->with([
                'pipeline:id,enabled,pausedAt,dateUpdated',
                'steps' => static fn($query) => $query
                    ->select(['id', 'runId', 'status', 'durationMs', 'tokens', 'dateUpdated'])
                    ->orderBy('position')
                    ->orderBy('id'),
            ])
            ->find($id, ['id', 'pipelineId', 'status', 'error', 'startedAt', 'finishedAt', 'dateUpdated']);

        if ($run === null) {
            return null;
        }

        return $this->etagFor($run, $scope);
    }

    /**
     * Computes a deterministic quoted ETag for a loaded run and its steps.
     */
    public function etagFor(Run $run, string $scope = ''): string
    {
        $parts = [
            (string) $run->id,
            $run->status->value,
            (string) $run->error,
            (string) $run->startedAt?->getTimestamp(),
            (string) $run->finishedAt?->getTimestamp(),
            (string) $run->dateUpdated?->getTimestamp(),
            $scope,
            $run->pipeline?->enabled ? '1' : '0',
            (string) $run->pipeline?->pausedAt?->getTimestamp(),
            (string) $run->pipeline?->dateUpdated?->getTimestamp(),
        ];

        foreach ($run->steps as $step) {
            $parts[] = implode(':', [
                (string) $step->id,
                (string) $step->status,
                (string) $step->durationMs,
                (string) $step->tokens,
                (string) $step->dateUpdated?->getTimestamp(),
            ]);
        }

        return '"' . substr(hash('sha256', implode('|', $parts)), offset: 0, length: 24) . '"';
    }

    /** @return Builder<Run> */
    private function buildQuery(RunFilters $filters): Builder
    {
        $query = Run::query()
            ->with(['pipeline:id,name', 'trigger:id,handle,type'])
            ->withCount('steps')
            ->orderByDesc('id');

        if ($filters->pipelineId !== null) {
            $query->where('pipelineId', $filters->pipelineId);
        }

        if ($filters->status !== null) {
            $query->where('status', $filters->status->value);
        }

        $fromDate = self::parseDate($filters->from);

        if ($fromDate !== null) {
            $query->where('dateCreated', '>=', $fromDate->startOfDay()->utc());
        }

        $toDate = self::parseDate($filters->to);

        if ($toDate !== null) {
            $query->where('dateCreated', '<=', $toDate->endOfDay()->utc());
        }

        return $query;
    }

    /** @return Builder<Run> */
    private function detailQuery(): Builder
    {
        return Run::query()->with([
            'pipeline.triggers',
            'trigger',
            'steps' => static fn($query) => $query->orderBy('position')->orderBy('id'),
        ]);
    }

    private static function parseDate(?string $value): ?CarbonImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $trimmed = trim($value);

        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $trimmed, now()->getTimezone());
        } catch (Throwable) {
            return null;
        }

        return $parsed instanceof CarbonImmutable && $parsed->format('Y-m-d') === $trimmed ? $parsed : null;
    }
}
