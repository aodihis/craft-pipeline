<?php

declare(strict_types=1);

namespace aodihis\craftpipeline;

use aodihis\craftpipeline\Listeners\HandleEntryDeleted;
use aodihis\craftpipeline\Listeners\HandleEntrySaved;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Steps\AgentStep;
use aodihis\craftpipeline\Steps\ConditionStep;
use aodihis\craftpipeline\Steps\CreateEntryStep;
use aodihis\craftpipeline\Steps\TransformStep;
use aodihis\craftpipeline\Steps\UpdateEntryStep;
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

    public function boot(): void
    {
        $steps = $this->app->make(Steps::class);
        $steps->register(ConditionStep::class);
        $steps->register(TransformStep::class);
        $steps->register(CreateEntryStep::class);
        $steps->register(UpdateEntryStep::class);
        $steps->register(AgentStep::class);
    }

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
