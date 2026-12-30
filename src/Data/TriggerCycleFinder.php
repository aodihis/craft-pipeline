<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

/**
 * Finds directed trigger-write and runPipeline cycles across enabled pipelines.
 */
final class TriggerCycleFinder
{
    /**
     * @param list<EntryWriteScope> $writes
     * @param list<EntryTriggerScope> $triggers
     * @param array<int, array{
     *     name: string,
     *     triggers: list<EntryTriggerScope>,
     *     writes: list<EntryWriteScope>,
     *     calls: list<PipelineCallScope>,
     * }> $nodes
     * @param list<PipelineCallScope> $calls
     * @return array{step: array{stepIndex: int, handle: string}, names: list<string>}|null
     */
    public static function findCycle(
        array $writes,
        array $triggers,
        array $nodes,
        array $calls = [],
        ?int $selfId = null,
    ): ?array {
        [$queue, $parent, $firstStep] = self::seedQueue($writes, $calls, $nodes);
        $cursor = 0;

        while ($cursor < count($queue)) {
            $currentId = $queue[$cursor++];
            $current = $nodes[$currentId];

            if (self::firstEdge($current['writes'], $current['calls'], $triggers, $selfId) !== null) {
                return [
                    'step' => $firstStep[$currentId],
                    'names' => self::traceNames($currentId, $parent, $nodes),
                ];
            }

            foreach ($nodes as $nextId => $next) {
                if (
                    array_key_exists($nextId, $parent)
                    || self::firstEdge($current['writes'], $current['calls'], $next['triggers'], $nextId) === null
                ) {
                    continue;
                }

                $parent[$nextId] = $currentId;
                $firstStep[$nextId] = $firstStep[$currentId];
                $queue[] = $nextId;
            }
        }

        return null;
    }

    /**
     * @param list<EntryWriteScope> $writes
     * @param list<EntryTriggerScope> $triggers
     * @return array{0: EntryWriteScope, 1: EntryTriggerScope}|null
     */
    public static function firstOverlap(array $writes, array $triggers): ?array
    {
        foreach ($writes as $write) {
            $match = array_find($triggers, $write->overlaps(...));

            if ($match !== null) {
                return [$write, $match];
            }
        }

        return null;
    }

    /**
     * @param list<EntryWriteScope> $writes
     * @param list<PipelineCallScope> $calls
     * @param list<EntryTriggerScope> $targetTriggers
     * @return array{stepIndex: int, handle: string}|null
     */
    private static function firstEdge(array $writes, array $calls, array $targetTriggers, ?int $targetId): ?array
    {
        $overlap = self::firstOverlap($writes, $targetTriggers);

        if ($overlap !== null) {
            return ['stepIndex' => $overlap[0]->stepIndex, 'handle' => $overlap[0]->handle];
        }

        $call = PipelineCallScope::firstForTarget($calls, $targetId);

        return $call !== null ? ['stepIndex' => $call->stepIndex, 'handle' => $call->handle] : null;
    }

    /**
     * @param list<EntryWriteScope> $writes
     * @param list<PipelineCallScope> $calls
     * @param array<int, array{
     *     name: string,
     *     triggers: list<EntryTriggerScope>,
     *     writes: list<EntryWriteScope>,
     *     calls: list<PipelineCallScope>,
     * }> $nodes
     * @return array{0: list<int>, 1: array<int, int|null>, 2: array<int, array{stepIndex: int, handle: string}>}
     */
    private static function seedQueue(array $writes, array $calls, array $nodes): array
    {
        $queue = [];
        $parent = [];
        $firstStep = [];

        foreach ($nodes as $id => $node) {
            $edge = self::firstEdge($writes, $calls, $node['triggers'], $id);

            if ($edge === null) {
                continue;
            }

            $parent[$id] = null;
            $firstStep[$id] = $edge;
            $queue[] = $id;
        }

        return [$queue, $parent, $firstStep];
    }

    /**
     * @param array<int, int|null> $parent
     * @param array<int, array{
     *     name: string,
     *     triggers: list<EntryTriggerScope>,
     *     writes: list<EntryWriteScope>,
     *     calls: list<PipelineCallScope>,
     * }> $nodes
     * @return list<string>
     */
    private static function traceNames(int $endId, array $parent, array $nodes): array
    {
        $prev = $parent[$endId] ?? null;

        return (
            $prev === null
                ? [$nodes[$endId]['name']]
                : [...self::traceNames($prev, $parent, $nodes), $nodes[$endId]['name']]
        );
    }
}
