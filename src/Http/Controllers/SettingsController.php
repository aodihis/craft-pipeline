<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the plugin settings.
 */
final class SettingsController
{
    public function __invoke(): Response
    {
        return Inertia::render('pipeline/Settings', ['title' => 'Settings']);
    }
}
