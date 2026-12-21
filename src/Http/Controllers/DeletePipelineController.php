<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\RedirectResponse;

/**
 * Deletes a pipeline and redirects to the list.
 */
final class DeletePipelineController
{
    public function __invoke(Pipelines $pipelines, int $id): RedirectResponse
    {
        $pipeline = $pipelines->find($id);

        if ($pipeline === null) {
            abort(404);
        }

        $pipelines->delete($pipeline);

        return redirect(Url::cpUrl('pipeline'));
    }
}
