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
 * Resumes a paused pipeline.
 */
final class ResumePipelineController
{
    public function __invoke(Request $request, Pipelines $pipelines, CircuitBreaker $breaker, int $id): Response
    {
        $pipeline = $pipelines->find($id);

        if ($pipeline === null) {
            abort(404);
        }

        if ($pipeline->pausedAt !== null) {
            $breaker->resume($pipeline);
        }

        if ($request->expectsJson()) {
            return new JsonResponse([
                'pausedAt' => null,
                'pausedReason' => null,
            ]);
        }

        Flash::success('Pipeline “' . $pipeline->name . '” resumed.');

        return redirect(Url::cpUrl('pipeline'));
    }
}
