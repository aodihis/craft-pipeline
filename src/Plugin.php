<?php

declare(strict_types=1);

namespace aodihis\craftpipeline;

use aodihis\craftpipeline\Listeners\HandleEntryDeleted;
use aodihis\craftpipeline\Listeners\HandleEntrySaved;
use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Element\Events\ElementDeleted;
use CraftCms\Cms\Element\Events\ElementSaved;
use CraftCms\Cms\Plugin\Plugin as BasePlugin;

/**
 * Registers triggers, steps and listeners.
 */
class Plugin extends BasePlugin
{
    public bool $hasCpSection = true;

    protected array $vite = ['input' => ['resources/js/pipeline.ts']];

    protected array $events = [
        ElementSaved::class => HandleEntrySaved::class,
        ElementDeleted::class => HandleEntryDeleted::class,
    ];

    public function getCpNavItem(): NavItem
    {
        return new NavItem()
            ->label('Pipeline')
            ->href('pipeline')
            ->icon($this->cpNavIconPath())
            ->subnav([
                'pipelines' => new NavItem()
                    ->label('Pipelines')
                    ->href('pipeline'),
                'runs' => new NavItem()
                    ->label('Runs')
                    ->href('pipeline/runs'),
                'settings' => new NavItem()
                    ->label('Settings')
                    ->href('pipeline/settings'),
            ]);
    }
}
