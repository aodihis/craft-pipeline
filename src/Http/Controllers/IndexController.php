<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Support\Url;
use Inertia\Inertia;
use Inertia\Response;

final class IndexController
{
    public function __invoke(Pipelines $pipelines): Response
    {
        return Inertia::render('pipeline/Index', [
            'title' => 'Pipelines',
            'newUrl' => Url::cpUrl('pipeline/new'),
            'pipelines' => $pipelines->all()->map(static fn(Pipeline $pipeline): array => [
                'id' => $pipeline->id,
                'name' => $pipeline->name,
                'enabled' => $pipeline->enabled,
                'paused' => $pipeline->pausedAt !== null,
                'pausedReason' => $pipeline->pausedReason,
                'lastRunStatus' => $pipeline->latestRun?->status->value,
                'trigger' => $pipeline
                    ->triggers
                    ->map(static fn(Trigger $trigger): string => $trigger->type->value)
                    ->implode(', '),
                'url' => Url::cpUrl('pipeline/' . $pipeline->id),
            ])->all(),
        ]);
    }
}
