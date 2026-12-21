<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Tests;

use CraftCms\Cms\Plugin\Testing\PluginTestCase;
use Laravel\Ai\AiServiceProvider;
use Override;

/**
 * Boots Craft with the plugin installed and a fresh database.
 */
abstract class IntegrationTestCase extends PluginTestCase
{
    #[Override]
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), AiServiceProvider::class];
    }
}
