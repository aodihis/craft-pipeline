<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds pipelines.
 */
#[Scoped]
final class Pipelines
{
    /** @return Collection<int, Pipeline> */
    public function all(): Collection
    {
        return Pipeline::query()->with('triggers')->orderBy('name')->get();
    }

    /**
     * One trigger per match, so a pipeline with two triggers of the type appears twice. Each trigger's settings filter on their own.
     *
     * @return Collection<int, Trigger>
     */
    public function enabledFor(TriggerType $type): Collection
    {
        return Trigger::query()
            ->where('type', $type->value)
            ->whereHas('pipeline', static fn($query) => $query->where('enabled', true)->whereNull('pausedAt'))
            ->with('pipeline')
            ->get();
    }
}
