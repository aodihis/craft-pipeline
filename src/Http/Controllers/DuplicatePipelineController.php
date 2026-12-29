<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Services\PipelinePortability;
use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\RedirectResponse;

/**
 * Duplicates a pipeline as a disabled copy and redirects to its editor.
 */
final class DuplicatePipelineController
{
    public function __invoke(Pipelines $pipelines, PipelinePortability $portability, int $id): RedirectResponse
    {
        $pipeline = $pipelines->find($id);

        if ($pipeline === null) {
            abort(404);
        }

        $copy = $portability->duplicate($pipeline);

        Flash::success('Pipeline “' . $copy->name . '” created.');

        return redirect(Url::cpUrl('pipeline/' . $copy->id));
    }
}
