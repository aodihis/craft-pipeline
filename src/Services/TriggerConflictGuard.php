<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\EntryTriggerScope;
use aodihis\craftpipeline\Data\EntryWriteScope;
use aodihis\craftpipeline\Data\PipelineDefinition;
use aodihis\craftpipeline\Data\SingleSectionGuard;
use aodihis\craftpipeline\Models\Pipeline;
use Illuminate\Container\Attributes\Scoped;

/**
 * Rejects pipelines whose entry-write steps overlap an entry trigger.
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
        $self = $this->firstOverlap($writes, $triggers);

        if ($self !== null) {
            return [
                'key' => 'steps.' . $self[0]->stepIndex,
                'message' => "Infinite loop detected: step \"{$self[0]->handle}\" can trigger this pipeline's \"{$self[1]->type->value}\" trigger.",
            ];
        }

        if (!$definition->enabled || $writes === [] && $triggers === []) {
            return null;
        }

        return $this->conflictWithEnabledPipelines($writes, $triggers, $ignorePipelineId);
    }

    /**
     * @param list<EntryWriteScope> $writes
     * @param list<EntryTriggerScope> $triggers
     * @return array{key: string, message: string}|null
     */
    private function conflictWithEnabledPipelines(array $writes, array $triggers, ?int $ignorePipelineId): ?array
    {
        $others = Pipeline::query()
            ->where('enabled', true)
            ->when($ignorePipelineId !== null, static fn($query) => $query->where('id', '!=', $ignorePipelineId))
            ->with('triggers')
            ->get();

        foreach ($others as $other) {
            $otherTriggers = EntryTriggerScope::fromPipeline($other);
            $outgoing = $this->firstOverlap($writes, $otherTriggers);

            if ($outgoing !== null) {
                return [
                    'key' => 'steps.' . $outgoing[0]->stepIndex,
                    'message' => "Infinite loop detected: step \"{$outgoing[0]->handle}\" can trigger pipeline \"{$other->name}\".",
                ];
            }

            $incoming = $this->firstOverlap(EntryWriteScope::forSteps($other->steps, $otherTriggers), $triggers);

            if ($incoming !== null) {
                return [
                    'key' => 'triggers.' . $incoming[1]->index,
                    'message' => "Infinite loop detected: trigger \"{$incoming[1]->type->value}\" can be triggered by step \"{$incoming[0]->handle}\" in pipeline \"{$other->name}\".",
                ];
            }
        }

        return null;
    }

    /**
     * @param list<EntryWriteScope> $writes
     * @param list<EntryTriggerScope> $triggers
     * @return array{0: EntryWriteScope, 1: EntryTriggerScope}|null
     */
    private function firstOverlap(array $writes, array $triggers): ?array
    {
        foreach ($writes as $write) {
            foreach ($triggers as $trigger) {
                if ($write->overlaps($trigger)) {
                    return [$write, $trigger];
                }
            }
        }

        return null;
    }
}
