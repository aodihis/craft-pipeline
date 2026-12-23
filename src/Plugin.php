<?php

declare(strict_types=1);

namespace aodihis\craftpipeline;

use aodihis\craftpipeline\Listeners\HandleEntryDeleted;
use aodihis\craftpipeline\Listeners\HandleEntrySaved;
use aodihis\craftpipeline\Services\Scheduler;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Steps\AgentStep;
use aodihis\craftpipeline\Steps\ContinueIfStep;
use aodihis\craftpipeline\Steps\CreateEntryStep;
use aodihis\craftpipeline\Steps\FindEntriesStep;
use aodihis\craftpipeline\Steps\HttpRequestStep;
use aodihis\craftpipeline\Steps\LoopEndStep;
use aodihis\craftpipeline\Steps\LoopStartStep;
use aodihis\craftpipeline\Steps\SendEmailStep;
use aodihis\craftpipeline\Steps\TransformStep;
use aodihis\craftpipeline\Steps\UpdateEntryStep;
use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Element\Events\ElementDeleted;
use CraftCms\Cms\Element\Events\ElementSaved;
use CraftCms\Cms\Plugin\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use Override;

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
        $steps->register(ContinueIfStep::class);
        $steps->register(LoopStartStep::class);
        $steps->register(LoopEndStep::class);
        $steps->register(TransformStep::class);
        $steps->register(FindEntriesStep::class);
        $steps->register(CreateEntryStep::class);
        $steps->register(UpdateEntryStep::class);
        $steps->register(AgentStep::class);
        $steps->register(HttpRequestStep::class);
        $steps->register(SendEmailStep::class);
    }

    #[Override]
    protected function schedule(Schedule $schedule): void
    {
        $schedule
            ->call(function (): void {
                $this->app->make(Scheduler::class)->dispatchDue();
            })
            ->everyMinute()
            ->name('pipeline:dispatch-due-schedules');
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
