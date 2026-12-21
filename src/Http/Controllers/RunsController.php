<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\RunStep;
use aodihis\craftpipeline\Services\Pipelines;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the run log.
 */
final class RunsController
{
    public function __invoke(Pipelines $pipelines): Response
    {
        return Inertia::render('pipeline/Runs', [
            'title' => 'Runs',
            'runs' => $pipelines
                ->recentRuns()
                ->map(static fn(Run $run): array => [
                    'id' => $run->id,
                    'pipeline' => $run->pipeline->name ?? '',
                    'status' => $run->status->value,
                    'dryRun' => $run->dryRun,
                    'error' => $run->error,
                    'started' => $run->startedAt?->toIso8601String() ?? '',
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
                ])
                ->all(),
        ]);
    }
}
