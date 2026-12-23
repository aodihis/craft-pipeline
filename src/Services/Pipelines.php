<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\PipelineDefinition;
use aodihis\craftpipeline\Data\ScheduleExpression;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Trigger;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds and persists pipelines.
 */
#[Scoped]
final class Pipelines
{
    public const string HANDLE_PATTERN = PipelineDefinition::HANDLE_PATTERN;

    /** @return Collection<int, Pipeline> */
    public function all(): Collection
    {
        return Pipeline::query()->with(['triggers', 'latestRun'])->orderBy('name')->get();
    }

    public function find(int $id): ?Pipeline
    {
        return Pipeline::query()->with('triggers')->find($id);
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

    /**
     * Creates or updates a pipeline and syncs its triggers.
     *
     * @param array{
     *     name: string,
     *     enabled?: bool,
     *     triggers: list<array{id?: int|null, type: string, settings?: array<string, mixed>|null}>,
     *     steps: list<array{handle: string, type: string, settings?: array<string, mixed>|null}>,
     * } $data
     */
    public function save(?Pipeline $pipeline, array $data): Pipeline
    {
        $definition = PipelineDefinition::fromArray($data);

        $attributes = [
            'name' => $definition->name,
            'enabled' => $definition->enabled,
            'steps' => $definition->steps,
        ];

        return DB::transaction(function () use ($pipeline, $attributes, $definition): Pipeline {
            $saved = $pipeline ?? Pipeline::query()->create($attributes);

            if ($pipeline !== null) {
                $saved->update($attributes);
            }

            $this->syncTriggers($saved, $definition->triggers);

            return $saved->load('triggers');
        });
    }

    public function delete(Pipeline $pipeline): void
    {
        $pipeline->delete();
    }

    /** @return Collection<int, Run> */
    public function recentRuns(int $limit = 50): Collection
    {
        return Run::query()
            ->with(['pipeline', 'steps' => static fn($query) => $query->orderBy('position')->orderBy('id')])
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function pruneRuns(int $days): int
    {
        if ($days <= 0) {
            return 0;
        }

        return Run::query()->where('dateCreated', '<', now()->subDays($days))->delete();
    }

    /** @param list<array{id: int|null, type: TriggerType, settings: array<string, mixed>}> $triggers */
    private function syncTriggers(Pipeline $pipeline, array $triggers): void
    {
        $existing = $pipeline->triggers()->get()->keyBy('id');
        $keptIds = [];

        foreach ($triggers as $triggerData) {
            $keptIds[] = $this->upsertTrigger($pipeline, $existing, $triggerData);
        }

        $pipeline->triggers()->whereNotIn('id', $keptIds)->delete();
    }

    /**
     * @param Collection<int, Trigger> $existing
     * @param array{id: int|null, type: TriggerType, settings: array<string, mixed>} $triggerData
     */
    private function upsertTrigger(Pipeline $pipeline, Collection $existing, array $triggerData): int
    {
        $current = $triggerData['id'] !== null ? $existing->get($triggerData['id']) : null;
        $nextRunAt = $this->nextRunAtFor($current, $triggerData['type'], $triggerData['settings']);

        if ($current instanceof Trigger) {
            $current->update([
                'type' => $triggerData['type'],
                'settings' => $triggerData['settings'],
                'nextRunAt' => $nextRunAt,
            ]);

            return $current->id;
        }

        return $pipeline
            ->triggers()
            ->create([
                'type' => $triggerData['type'],
                'settings' => $triggerData['settings'],
                'nextRunAt' => $nextRunAt,
            ])->id;
    }

    /** @param array<string, mixed> $settings */
    private function nextRunAtFor(?Trigger $current, TriggerType $type, array $settings): ?CarbonImmutable
    {
        if ($type !== TriggerType::Schedule) {
            return null;
        }

        if (
            $current instanceof Trigger
            && $current->type === TriggerType::Schedule
            && ($current->settings ?? []) === $settings
        ) {
            return $current->nextRunAt !== null ? CarbonImmutable::instance($current->nextRunAt) : null;
        }

        return ScheduleExpression::nextRunAt($settings);
    }
}
