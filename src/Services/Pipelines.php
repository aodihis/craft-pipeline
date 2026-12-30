<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\PipelineDefinition;
use aodihis\craftpipeline\Data\ScheduleExpression;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Exceptions\PipelineConflict;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Trigger;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Finds and persists pipelines.
 */
#[Scoped]
final class Pipelines
{
    public const string HANDLE_PATTERN = PipelineDefinition::HANDLE_PATTERN;

    private const int PRUNE_CHUNK_SIZE = 500;

    public function __construct(
        private readonly TriggerConflictGuard $conflicts,
        private readonly Steps $steps,
        private readonly Triggers $triggers,
    ) {}

    /** @return Collection<int, Pipeline> */
    public function all(): Collection
    {
        return Pipeline::query()
            ->with([
                'triggers:id,pipelineId,handle,type',
                'latestRun:id,pipelineId,status,dryRun,startedAt,finishedAt',
            ])
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, Pipeline> */
    public function listNames(): Collection
    {
        return Pipeline::query()->select(['id', 'name'])->orderBy('name')->get();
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
     * Loads triggers of the given type(s) belonging to active, unpaused pipelines.
     *
     * @param TriggerType|string|list<TriggerType|string> $type
     * @return Collection<int, Trigger>
     */
    public function enabledFor(TriggerType|string|array $type): Collection
    {
        $values = array_map(static fn(TriggerType|string $item): string => $item instanceof TriggerType
            ? $item->value
            : $item, Arr::wrap($type));

        return Trigger::query()
            ->whereIn('type', $values)
            ->whereHas('pipeline', static fn($query) => $query->where('enabled', true)->whereNull('pausedAt'))
            ->with('pipeline')
            ->get();
    }

    /**
     * Validates conflicts and persists a pipeline and its triggers.
     *
     * @param array{
     *     name: string,
     *     enabled?: bool,
     *     triggers: list<array{id?: int|string|null, handle?: string|null, type: string, settings?: array<string, mixed>|null}>,
     *     steps: list<array{handle: string, type: string, settings?: array<string, mixed>|null}>,
     * }|PipelineDefinition $data
     */
    public function save(?Pipeline $pipeline, array|PipelineDefinition $data): Pipeline
    {
        $definition = $data instanceof PipelineDefinition
            ? $data
            : PipelineDefinition::fromArray($data, $this->triggers->types(), $this->triggers->defaultHandle(...));

        $this->triggers->validateAll($definition->triggers);
        $this->steps->validateAll($definition->steps);
        $conflict = $this->conflicts->findConflict($definition, $pipeline?->id);

        if ($conflict !== null) {
            throw new PipelineConflict($conflict['key'], $conflict['message']);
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

        $cutoff = now()->subDays($days);
        $deleted = 0;

        do {
            $ids = Run::query()
                ->where('dateCreated', '<', $cutoff)
                ->orderBy('id')
                ->limit(self::PRUNE_CHUNK_SIZE)
                ->pluck('id')
                ->all();

            $deleted += $ids !== [] ? Run::query()->whereIn('id', $ids)->delete() : 0;
        } while (count($ids) === self::PRUNE_CHUNK_SIZE);

        return $deleted;
    }

    /** @param list<array{id: int|null, handle: string, type: TriggerType|string, settings: array<string, mixed>}> $triggers */
    private function syncTriggers(Pipeline $pipeline, array $triggers): void
    {
        $incomingIds = array_values(array_filter(array_column($triggers, 'id'), is_int(...)));

        $pipeline->triggers()->whereNotIn('id', $incomingIds)->delete();
        $existing = $pipeline->triggers()->get()->keyBy('id');

        $existing->each(static function (Trigger $current): void {
            $current->update(['handle' => '-swap-' . $current->id]);
        });

        foreach ($triggers as $triggerData) {
            $current = $existing->get($triggerData['id'] ?? -1);
            $type = $triggerData['type'];
            $settings = $triggerData['settings'];

            $unchanged =
                $current instanceof Trigger && $current->type === $type && ($current->settings ?? []) === $settings;

            $nextRunAt = match (true) {
                $type !== TriggerType::Schedule => null,
                $unchanged => $current->nextRunAt !== null ? CarbonImmutable::instance($current->nextRunAt) : null,
                default => ScheduleExpression::nextRunAt($settings),
            };

            $attributes = [
                'handle' => $triggerData['handle'],
                'type' => $type,
                'settings' => $settings,
                'nextRunAt' => $nextRunAt,
            ];

            $current instanceof Trigger ? $current->update($attributes) : $pipeline->triggers()->create($attributes);
        }
    }
}
