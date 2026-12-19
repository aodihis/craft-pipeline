<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use CraftCms\Cms\Support\Url;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the editor for a new pipeline, or an existing one by ID.
 */
final class EditController
{
    public function __invoke(?int $id = null): Response
    {
        return Inertia::render('pipeline/Edit', [
            'title' => $id === null ? 'New pipeline' : 'Edit pipeline',
            'id' => $id,
            'indexUrl' => Url::cpUrl('pipeline'),
        ]);
    }
}
