<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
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
        return Pipeline::query()->orderBy('name')->get();
    }

    /** @return Collection<int, Pipeline> */
    public function enabledFor(TriggerType $trigger): Collection
    {
        return Pipeline::query()->where('enabled', true)->where('trigger', $trigger->value)->get();
    }
}
