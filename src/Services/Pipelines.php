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
use InvalidArgumentException;

/**
 * Finds and persists pipelines.
 */
#[Scoped]
final class Pipelines
{
    public const string HANDLE_PATTERN = PipelineDefinition::HANDLE_PATTERN;

    public function __construct(
        private readonly TriggerConflictGuard $conflicts,
    ) {}

    /** @return Collection<int, Pipeline> */
    public function all(): Collection
    {
        return Pipeline::query()->with(['triggers', 'latestRun'])->orderBy('name')->get();
    }

    public function find(int $id): ?Pipeline
    {
        return Pipeline::query()->with('triggers')->find($id);
    }

    public function findByUid(string $uid): ?Pipeline
    {
        return Pipeline::query()->with('triggers')->where('uid', $uid)->first();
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
     *     triggers: list<array{id?: int|null, handle?: string|null, type: string, settings?: array<string, mixed>|null}>,
     *     steps: list<array{handle: string, type: string, settings?: array<string, mixed>|null}>,
     * } $data
     */
    public function save(?Pipeline $pipeline, array $data): Pipeline
    {
        $definition = PipelineDefinition::fromArray($data);
        $conflict = $this->conflicts->findConflict($definition, $pipeline?->id);

        if ($conflict !== null) {
            throw new InvalidArgumentException($conflict['message']);
        }

        $attributes = [
            'name' => $definition->name,
            'enabled' => $definition->enabled,
            'steps' => $definition->steps,
            'version' => Pipeline::SCHEMA_VERSION,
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

    public function pruneRuns(int $days): int
    {
        if ($days <= 0) {
            return 0;
        }

        return Run::query()->where('dateCreated', '<', now()->subDays($days))->delete();
    }

    /** @param list<array{id: int|null, handle: string, type: TriggerType, settings: array<string, mixed>}> $triggers */
    private function syncTriggers(Pipeline $pipeline, array $triggers): void
    {
        $incomingIds = array_values(array_filter(array_column($triggers, 'id'), is_int(...)));

        $pipeline->triggers()->whereNotIn('id', $incomingIds)->delete();
        $existing = $pipeline->triggers()->get()->keyBy('id');

        if ($existing->count() > 1) {
            foreach ($existing as $current) {
                $current->update(['handle' => "\0swap_" . $current->id]);
            }
        }

        foreach ($triggers as $triggerData) {
            $current = $triggerData['id'] !== null ? $existing->get($triggerData['id']) : null;

            $attributes = [
                'handle' => $triggerData['handle'],
                'type' => $triggerData['type'],
                'settings' => $triggerData['settings'],
                'nextRunAt' => $this->nextRunAtFor($current, $triggerData['type'], $triggerData['settings']),
            ];

            if ($current instanceof Trigger) {
                $current->update($attributes);

                continue;
            }

            $pipeline->triggers()->create($attributes);
        }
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
