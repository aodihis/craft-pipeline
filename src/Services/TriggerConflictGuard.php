<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\EntryTriggerScope;
use aodihis\craftpipeline\Data\EntryWriteScope;
use aodihis\craftpipeline\Data\PipelineCallScope;
use aodihis\craftpipeline\Data\PipelineDefinition;
use aodihis\craftpipeline\Data\SingleSectionGuard;
use aodihis\craftpipeline\Data\TriggerCycleFinder;
use aodihis\craftpipeline\Models\Pipeline;
use Illuminate\Container\Attributes\Scoped;

/**
 * Rejects pipelines whose publishing writes or runPipeline steps form a cycle.
 */
#[Scoped]
final class TriggerConflictGuard
{
    /** @return array{key: string, message: string}|null */
    public function findConflict(PipelineDefinition $definition, ?int $ignorePipelineId = null): ?array
    {
        $singleError = SingleSectionGuard::validate($definition);

        if ($singleError !== null) {
            return $singleError;
        }

        $triggers = EntryTriggerScope::fromArray($definition->triggers);
        $writes = EntryWriteScope::forSteps($definition->steps, $triggers);
        $uidToId = PipelineCallScope::uidMap();
        $calls = PipelineCallScope::forSteps($definition->steps, $uidToId);

        $selfConflict = self::selfConflict($writes, $triggers, $calls, $ignorePipelineId);

        if ($selfConflict !== null) {
            return $selfConflict;
        }

        if (
            !$definition->enabled
            || $writes === [] && $calls === []
            || $triggers === [] && $ignorePipelineId === null
        ) {
            return null;
        }

        $nodes = $this->enabledPipelineNodes($ignorePipelineId, $uidToId);
        $cycle = TriggerCycleFinder::findCycle($writes, $triggers, $nodes, $calls, $ignorePipelineId);

        return $cycle !== null ? $this->formatCycle($cycle['step'], $cycle['names']) : null;
    }

    /**
     * @param list<EntryWriteScope> $writes
     * @param list<EntryTriggerScope> $triggers
     * @param list<PipelineCallScope> $calls
     * @return array{key: string, message: string}|null
     */
    private static function selfConflict(array $writes, array $triggers, array $calls, ?int $ignorePipelineId): ?array
    {
        $self = TriggerCycleFinder::firstOverlap($writes, $triggers);

        if ($self !== null) {
            return [
                'key' => 'steps.' . $self[0]->stepIndex,
                'message' => "Infinite loop detected: step \"{$self[0]->handle}\" can trigger this pipeline's \"{$self[1]->type->value}\" trigger.",
            ];
        }

        $selfCall = PipelineCallScope::firstForTarget($calls, $ignorePipelineId);

        return (
            $selfCall !== null
                ? [
                    'key' => 'steps.' . $selfCall->stepIndex,
                    'message' => "Infinite loop detected: step \"{$selfCall->handle}\" cannot call its own pipeline.",
                ]
                : null
        );
    }

    /**
     * @param array<string, int> $uidToId
     * @return array<int, array{
     *     name: string,
     *     triggers: list<EntryTriggerScope>,
     *     writes: list<EntryWriteScope>,
     *     calls: list<PipelineCallScope>,
     * }>
     */
    private function enabledPipelineNodes(?int $ignorePipelineId, array $uidToId): array
    {
        $others = Pipeline::query()
            ->where('enabled', true)
            ->when($ignorePipelineId !== null, static fn($query) => $query->where('id', '!=', $ignorePipelineId))
            ->with('triggers')
            ->get();

        $nodes = [];

        foreach ($others as $other) {
            $otherTriggers = EntryTriggerScope::fromPipeline($other);
            $otherWrites = EntryWriteScope::forSteps($other->steps, $otherTriggers);
            $otherCalls = PipelineCallScope::forSteps($other->steps, $uidToId);

            if ($otherTriggers === [] && $otherWrites === [] && $otherCalls === []) {
                continue;
            }

            $nodes[(int) $other->id] = [
                'name' => $other->name,
                'triggers' => $otherTriggers,
                'writes' => $otherWrites,
                'calls' => $otherCalls,
            ];
        }

        return $nodes;
    }

    /**
     * @param array{stepIndex: int, handle: string} $step
     * @param list<string> $names
     * @return array{key: string, message: string}
     */
    private function formatCycle(array $step, array $names): array
    {
        if (count($names) === 1) {
            return [
                'key' => 'steps.' . $step['stepIndex'],
                'message' => "Infinite loop detected: step \"{$step['handle']}\" creates a loop with pipeline \"{$names[0]}\".",
            ];
        }

        $chain = implode(' → ', array_map(static fn(string $name): string => "\"{$name}\"", $names));

        return [
            'key' => 'steps.' . $step['stepIndex'],
            'message' => "Infinite loop detected: step \"{$step['handle']}\" creates a loop through pipelines {$chain}.",
        ];
    }
}
