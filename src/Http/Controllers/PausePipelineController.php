<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Services\CircuitBreaker;
use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pauses a pipeline manually.
 */
final class PausePipelineController
{
    public function __invoke(Request $request, Pipelines $pipelines, CircuitBreaker $breaker, int $id): Response
    {
        $pipeline = $pipelines->find($id);

        if ($pipeline === null) {
            abort(404);
        }

        if ($pipeline->pausedAt === null) {
            $breaker->pause($pipeline);
        }

        if ($request->expectsJson()) {
            return new JsonResponse([
                'pausedAt' => $pipeline->pausedAt?->toIso8601String(),
                'pausedReason' => $pipeline->pausedReason,
            ]);
        }

        Flash::success('Pipeline “' . $pipeline->name . '” paused.');

        return redirect(Url::cpUrl('pipeline'));
    }
}
