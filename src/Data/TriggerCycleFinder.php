<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

/**
 * Finds directed trigger-write cycles across enabled pipelines.
 */
final class TriggerCycleFinder
{
    /**
     * @param list<EntryWriteScope> $writes
     * @param list<EntryTriggerScope> $triggers
     * @param array<int, array{name: string, triggers: list<EntryTriggerScope>, writes: list<EntryWriteScope>}> $nodes
     * @return array{step: EntryWriteScope, names: list<string>}|null
     */
    public static function findCycle(array $writes, array $triggers, array $nodes): ?array
    {
        [$queue, $parent, $firstStep] = self::seedQueue($writes, $nodes);
        $cursor = 0;

        while ($cursor < count($queue)) {
            $currentId = $queue[$cursor++];
            $current = $nodes[$currentId];

            if (self::firstOverlap($current['writes'], $triggers) !== null) {
                return [
                    'step' => $firstStep[$currentId],
                    'names' => self::traceNames($currentId, $parent, $nodes),
                ];
            }

            foreach ($nodes as $nextId => $next) {
                if (
                    array_key_exists($nextId, $parent)
                    || self::firstOverlap($current['writes'], $next['triggers']) === null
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
     * @param array<int, array{name: string, triggers: list<EntryTriggerScope>, writes: list<EntryWriteScope>}> $nodes
     * @return array{0: list<int>, 1: array<int, int|null>, 2: array<int, EntryWriteScope>}
     */
    private static function seedQueue(array $writes, array $nodes): array
    {
        $queue = [];
        $parent = [];
        $firstStep = [];

        foreach ($nodes as $id => $node) {
            $overlap = self::firstOverlap($writes, $node['triggers']);

            if ($overlap === null) {
                continue;
            }

            $parent[$id] = null;
            $firstStep[$id] = $overlap[0];
            $queue[] = $id;
        }

        return [$queue, $parent, $firstStep];
    }

    /**
     * @param array<int, int|null> $parent
     * @param array<int, array{name: string, triggers: list<EntryTriggerScope>, writes: list<EntryWriteScope>}> $nodes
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
