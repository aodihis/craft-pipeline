<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\RunFilters;
use aodihis\craftpipeline\Models\Run;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Filters and loads pipeline runs.
 */
#[Scoped]
final class Runs
{
    /** @return LengthAwarePaginator<int, Run> */
    public function filter(RunFilters $filters, int $perPage = 25): LengthAwarePaginator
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

        if ($filters->search !== null) {
            $term = $filters->search;

            $query->where(static function ($nested) use ($term): void {
                $like = '%' . $term . '%';
                $nested->where('error', 'like', $like)->orWhereHas('pipeline', static fn($pipeline) => $pipeline->where(
                    'name',
                    'like',
                    $like,
                ));

                $numeric = ltrim($term, characters: '#');

                if (ctype_digit($numeric)) {
                    $nested->orWhere('id', (int) $numeric);
                }
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function find(int $id): ?Run
    {
        return Run::query()
            ->with([
                'pipeline.triggers',
                'trigger',
                'steps' => static fn($query) => $query->orderBy('position')->orderBy('id'),
            ])
            ->find($id);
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
