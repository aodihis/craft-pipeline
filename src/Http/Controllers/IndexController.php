<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

final class IndexController
{
    public function __invoke(): Response
    {
        return Inertia::render('pipeline/Index', ['title' => 'Pipeline']);
    }
}
