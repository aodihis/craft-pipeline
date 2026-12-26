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

    public function findByUid(string $uid): ?Run
    {
        return $this->detailQuery()->where('uid', $uid)->first();
    }

    /** @return Builder<Run> */
    private function buildQuery(RunFilters $filters): Builder
    {
        $query = Run::query()->with(['pipeline', 'trigger'])->withCount('steps')->orderByDesc('id');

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

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', trim($value), now()->getTimezone());

        return $parsed instanceof CarbonImmutable ? $parsed : null;
    }
}
