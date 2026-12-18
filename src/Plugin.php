<?php

declare(strict_types=1);

namespace aodihis\craftpipeline;

use CraftCms\Cms\Plugin\Plugin as BasePlugin;

/**
 * Registers triggers, steps and listeners.
 */
class Plugin extends BasePlugin
{
    public bool $hasCpSection = true;

    protected array $vite = ['input' => ['resources/js/pipeline.ts']];
}
