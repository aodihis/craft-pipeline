<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Services\PipelinePortability;
use aodihis\craftpipeline\Services\Pipelines;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Downloads a pipeline as a portable JSON file.
 */
final class ExportPipelineController
{
    public function __invoke(Pipelines $pipelines, PipelinePortability $portability, int $id): JsonResponse
    {
        $pipeline = $pipelines->find($id);

        if ($pipeline === null) {
            abort(404);
        }

        $slug = Str::slug($pipeline->name);
        $filename = ($slug !== '' ? $slug : 'pipeline-' . $pipeline->id) . '.pipeline.json';

        return new JsonResponse(
            data: $portability->export($pipeline),
            headers: ['Content-Disposition' => 'attachment; filename="' . $filename . '"'],
            options: JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
        );
    }
}
