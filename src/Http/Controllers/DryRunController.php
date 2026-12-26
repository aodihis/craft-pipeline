<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Models\RunStep;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Runner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Executes a pipeline in dry-run mode and returns per-step results.
 */
final class DryRunController
{
    public function __invoke(Request $request, Pipelines $pipelines, Runner $runner, int $id): JsonResponse
    {
        $pipeline = $pipelines->find($id);

        if ($pipeline === null) {
            abort(404);
        }

        $trigger = $pipeline->triggers->first();

        if ($trigger === null) {
            abort(422, message: 'Pipeline has no triggers.');
        }

        $validated = $request->validate([
            'entryId' => ['nullable', 'integer', 'min:1'],
        ]);

        $rawEntryId = $validated['entryId'] ?? null;
        $entryId = $rawEntryId !== null ? (int) $rawEntryId : null;
        $trigger->setRelation('pipeline', $pipeline);
        $run = $runner->dryRun($trigger, $entryId);
        $run->load(['steps' => static fn($query) => $query->orderBy('position')->orderBy('id')]);

        return new JsonResponse([
            'id' => $run->id,
            'status' => $run->status->value,
            'dryRun' => $run->dryRun,
            'error' => $run->error,
            'startedAt' => $run->startedAt?->toIso8601String(),
            'finishedAt' => $run->finishedAt?->toIso8601String(),
            'steps' => $run
                ->steps
                ->map(static fn(RunStep $step): array => [
                    'handle' => $step->handle,
                    'status' => $step->status,
                    'input' => $step->input,
                    'output' => $step->output,
                    'error' => $step->error,
                    'tokens' => $step->tokens,
                    'durationMs' => $step->durationMs,
                ])
                ->values()
                ->all(),
        ]);
    }
}
