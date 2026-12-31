<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Data\RunTriggerPayload;
use aodihis\craftpipeline\Data\TargetLock;
use aodihis\craftpipeline\Data\UserTriggerFilter;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Trigger;
use Carbon\CarbonInterface;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Container\Attributes\Scoped;
use RuntimeException;

/**
 * Matches element events to triggers, checks loop guards and queues runs.
 */
#[Scoped]
final class TriggerDispatcher
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LoopGuard $guard,
        private readonly EntryTriggerFilter $filter,
        private readonly Triggers $triggers,
    ) {}

    public function forEntrySaved(Entry $entry): void
    {
        if ($this->filter->shouldIgnore($entry)) {
            return;
        }

        $types = $entry->firstSave ? [TriggerType::EntryCreated, TriggerType::EntrySaved] : [TriggerType::EntrySaved];

        if ($this->filter->wasDisabled($entry)) {
            $types[] = TriggerType::EntryRemoved;
        }

        $this->dispatchMatchingTypes($types, $entry, ['changedFields' => $this->filter->changedFields($entry)]);
    }

    public function forEntryDeleted(Entry $entry): void
    {
        if ($this->filter->shouldIgnore($entry)) {
            return;
        }

        $this->dispatchMatchingTypes([TriggerType::EntryRemoved], $entry);
    }

    public function forAssetSaved(Asset $asset): void
    {
        if (RunTriggerPayload::shouldIgnoreAsset($asset)) {
            return;
        }

        $this->pipelines
            ->enabledFor(TriggerType::AssetSaved)
            ->filter(static fn(Trigger $trigger): bool => RunTriggerPayload::matchesAssetVolume($trigger, $asset))
            ->each(fn(Trigger $trigger) => $this->dispatch($trigger, siteId: $asset->siteId, triggerData: [
                'assetId' => $asset->id,
            ]));
    }

    public function forUserSaved(User $user): void
    {
        array_map(
            fn(array $item): ?Run => $this->dispatch($item['trigger'], triggerData: $item['payload']),
            UserTriggerFilter::dispatchesFor($this->pipelines, $user),
        );
    }

    /**
     * Fires enabled pipelines using a registered custom trigger when the trigger matches.
     *
     * @param array<string, mixed> $payload
     */
    public function fire(string $type, array $payload = [], ?int $entryId = null, ?int $siteId = null): int
    {
        $customTrigger = $this->triggers->make($type);

        if (Chain::fromContext() !== null) {
            return 0;
        }

        return $this->pipelines
            ->enabledFor($type)
            ->filter(static fn(Trigger $trigger): bool => $customTrigger->matches($trigger->settings ?? [], $payload))
            ->map(fn(Trigger $trigger): ?Run => $this->dispatch(
                $trigger,
                entryId: $entryId,
                siteId: $siteId,
                triggerData: $payload,
            ))
            ->filter()
            ->count();
    }

    /** @param array<string, mixed> $triggerData */
    public function dispatch(
        Trigger $trigger,
        ?int $entryId = null,
        ?CarbonInterface $scheduledFor = null,
        ?int $siteId = null,
        array $triggerData = [],
    ): ?Run {
        if (!$this->guard->allow($trigger, $entryId, TargetLock::fromPayload($triggerData))) {
            return null;
        }

        $chain = Chain::fromContext()?->next() ?? Chain::start();

        return $this->queueRun(
            $trigger,
            $chain,
            [
                'entryId' => $entryId,
                'siteId' => $siteId,
                'scheduledFor' => $scheduledFor,
            ],
            $triggerData,
        );
    }

    /** @param array<string, mixed> $triggerData */
    public function dispatchSubPipeline(
        Trigger $trigger,
        Chain $chain,
        ?int $entryId = null,
        ?int $siteId = null,
        array $triggerData = [],
    ): Run {
        $blocked = $this->guard->allowSubPipeline($trigger->pipeline, $chain);

        if ($blocked !== null) {
            throw new RuntimeException($blocked);
        }

        return $this->queueRun(
            $trigger,
            $chain,
            [
                'entryId' => $entryId,
                'siteId' => $siteId,
                'scheduledFor' => null,
            ],
            $triggerData,
        );
    }

    /**
     * @param array{entryId: ?int, siteId: ?int, scheduledFor: ?CarbonInterface} $meta
     * @param array<string, mixed> $triggerData
     */
    private function queueRun(Trigger $trigger, Chain $chain, array $meta, array $triggerData): Run
    {
        $run = $trigger
            ->pipeline
            ->runs()
            ->create([
                'triggerId' => $trigger->id,
                'scheduledFor' => $meta['scheduledFor'],
                'status' => RunStatus::Queued,
                'entryId' => $meta['entryId'],
                'siteId' => $meta['siteId'],
                'chainId' => $chain->id,
                'depth' => $chain->depth,
            ]);

        $job = new RunPipeline($trigger->id, $meta['entryId'], $run->id, null, $meta['siteId'])
            ->withTriggerData($triggerData)
            ->withPipelineChain($chain);

        dispatch($job)->afterCommit();

        return $run;
    }

    /**
     * @param list<TriggerType> $types
     * @param array<string, mixed> $triggerData
     */
    private function dispatchMatchingTypes(array $types, Entry $entry, array $triggerData = []): void
    {
        $byType = $this->pipelines
            ->enabledFor($types)
            ->groupBy(static fn(Trigger $trigger): string => $trigger->typeValue());

        foreach ($types as $type) {
            foreach ($byType->get($type->value, []) as $trigger) {
                if (!$this->filter->matches($trigger, $entry)) {
                    continue;
                }

                $payload = $type === TriggerType::EntrySaved ? $triggerData : [];
                $this->dispatch($trigger, $entry->id, siteId: $entry->siteId, triggerData: $payload);
            }
        }
    }
}
