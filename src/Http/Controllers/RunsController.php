<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the run log.
 */
final class RunsController
{
    public function __invoke(): Response
    {
        return Inertia::render('pipeline/Runs', ['title' => 'Runs', 'runs' => []]);
    }
}
