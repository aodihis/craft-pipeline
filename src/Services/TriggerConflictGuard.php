<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\EntryTriggerScope;
use aodihis\craftpipeline\Data\EntryWriteScope;
use aodihis\craftpipeline\Data\PipelineDefinition;
use aodihis\craftpipeline\Data\SingleSectionGuard;
use aodihis\craftpipeline\Data\TriggerCycleFinder;
use aodihis\craftpipeline\Models\Pipeline;
use Illuminate\Container\Attributes\Scoped;

/**
 * Rejects pipelines whose publishing entry-write steps form a trigger cycle.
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
        $self = TriggerCycleFinder::firstOverlap($writes, $triggers);

        if ($self !== null) {
            return [
                'key' => 'steps.' . $self[0]->stepIndex,
                'message' => "Infinite loop detected: step \"{$self[0]->handle}\" can trigger this pipeline's \"{$self[1]->type->value}\" trigger.",
            ];
        }

        if (!$definition->enabled || $writes === [] || $triggers === []) {
            return null;
        }

        $cycle = TriggerCycleFinder::findCycle($writes, $triggers, $this->enabledPipelineNodes($ignorePipelineId));

        return $cycle !== null ? $this->formatCycle($cycle['step'], $cycle['names']) : null;
    }

    /**
     * @return array<int, array{name: string, triggers: list<EntryTriggerScope>, writes: list<EntryWriteScope>}>
     */
    private function enabledPipelineNodes(?int $ignorePipelineId): array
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

            if ($otherTriggers === [] || $otherWrites === []) {
                continue;
            }

            $nodes[(int) $other->id] = [
                'name' => $other->name,
                'triggers' => $otherTriggers,
                'writes' => $otherWrites,
            ];
        }

        return $nodes;
    }

    /**
     * @param list<string> $names
     * @return array{key: string, message: string}
     */
    private function formatCycle(EntryWriteScope $step, array $names): array
    {
        if (count($names) === 1) {
            return [
                'key' => 'steps.' . $step->stepIndex,
                'message' => "Infinite loop detected: step \"{$step->handle}\" creates a loop with pipeline \"{$names[0]}\".",
            ];
        }

        $chain = implode(' → ', array_map(static fn(string $name): string => "\"{$name}\"", $names));

        return [
            'key' => 'steps.' . $step->stepIndex,
            'message' => "Infinite loop detected: step \"{$step->handle}\" creates a loop through pipelines {$chain}.",
        ];
    }
}
