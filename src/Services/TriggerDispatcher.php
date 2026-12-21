<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\Chain;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Trigger;
use Carbon\CarbonInterface;
use CraftCms\Cms\Entry\Elements\Entry;
use Illuminate\Container\Attributes\Scoped;

/**
 * Matches entry events to triggers, checks loop guards and queues runs.
 */
#[Scoped]
final class TriggerDispatcher
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LoopGuard $guard,
        private readonly EntryTriggerFilter $filter,
    ) {}

    public function forEntrySaved(Entry $entry): void
    {
        if ($this->filter->shouldIgnore($entry)) {
            return;
        }

        if ($entry->firstSave) {
            $this->dispatchMatching(TriggerType::EntryCreated, $entry);
        }

        $this->dispatchMatching(TriggerType::EntrySaved, $entry);

        if ($this->filter->wasDisabled($entry)) {
            $this->dispatchMatching(TriggerType::EntryRemoved, $entry);
        }
    }

    public function forEntryDeleted(Entry $entry): void
    {
        if ($this->filter->shouldIgnore($entry)) {
            return;
        }

        $this->dispatchMatching(TriggerType::EntryRemoved, $entry);
    }

    public function dispatch(Trigger $trigger, ?int $entryId = null, ?CarbonInterface $scheduledFor = null): ?Run
    {
        if (!$this->guard->allow($trigger, $entryId)) {
            return null;
        }

        $pipeline = $trigger->pipeline;
        $parent = Chain::fromContext();

        $chain = $parent !== null ? $parent->next($pipeline->id, $entryId) : Chain::start($pipeline->id, $entryId);

        $run = $pipeline
            ->runs()
            ->create([
                'triggerId' => $trigger->id,
                'scheduledFor' => $scheduledFor,
                'status' => RunStatus::Queued,
                'entryId' => $entryId,
                'chainId' => $chain->id,
                'depth' => $chain->depth,
            ]);

        RunPipeline::dispatch($trigger->id, $entryId, $run->id)->afterCommit();

        return $run;
    }

    private function dispatchMatching(TriggerType $type, Entry $entry): void
    {
        foreach ($this->pipelines->enabledFor($type) as $trigger) {
            if (!$this->filter->matches($trigger, $entry)) {
                continue;
            }

            $this->dispatch($trigger, $entry->id);
        }
    }
}
