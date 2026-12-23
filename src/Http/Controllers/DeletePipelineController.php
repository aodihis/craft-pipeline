<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Support\Url;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deletes a pipeline and redirects to the list.
 */
final class DeletePipelineController
{
    use RespondsWithFlash;

    public function __invoke(Pipelines $pipelines, int $id): Response
    {
        $pipeline = $pipelines->find($id);

        if ($pipeline === null) {
            abort(404);
        }

        $pipelines->delete($pipeline);

        return $this->asSuccess('Pipeline deleted.', redirect: Url::cpUrl('pipeline'));
    }
}
