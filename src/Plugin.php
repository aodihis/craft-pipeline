<?php

declare(strict_types=1);

namespace aodihis\craftpipeline;

use aodihis\craftpipeline\Console\Commands\ExportPipelineCommand;
use aodihis\craftpipeline\Console\Commands\ImportPipelineCommand;
use aodihis\craftpipeline\Console\Commands\ListPipelinesCommand;
use aodihis\craftpipeline\Console\Commands\PruneRunsCommand;
use aodihis\craftpipeline\Console\Commands\RetryRunCommand;
use aodihis\craftpipeline\Console\Commands\RunPipelineCommand;
use aodihis\craftpipeline\Events\PipelinePaused;
use aodihis\craftpipeline\Events\RunFailed;
use aodihis\craftpipeline\Listeners\AddMcpInstructions;
use aodihis\craftpipeline\Listeners\FilterMcpCapabilities;
use aodihis\craftpipeline\Listeners\HandleEntryDeleted;
use aodihis\craftpipeline\Listeners\HandleEntrySaved;
use aodihis\craftpipeline\Listeners\RegisterEntryActions;
use aodihis\craftpipeline\Listeners\SendPipelinePausedAlert;
use aodihis\craftpipeline\Listeners\SendRunFailedAlert;
use aodihis\craftpipeline\Mcp\PipelineCapabilities;
use aodihis\craftpipeline\Mcp\PipelineOperationCapabilities;
use aodihis\craftpipeline\Mcp\RunCapabilities;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Scheduler;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Steps\AgentStep;
use aodihis\craftpipeline\Steps\AiImageStep;
use aodihis\craftpipeline\Steps\ClearCacheStep;
use aodihis\craftpipeline\Steps\ContinueIfStep;
use aodihis\craftpipeline\Steps\CreateEntryStep;
use aodihis\craftpipeline\Steps\DelayStep;
use aodihis\craftpipeline\Steps\DeleteEntryStep;
use aodihis\craftpipeline\Steps\FindEntriesStep;
use aodihis\craftpipeline\Steps\FindUsersStep;
use aodihis\craftpipeline\Steps\HttpRequestStep;
use aodihis\craftpipeline\Steps\LoopEndStep;
use aodihis\craftpipeline\Steps\LoopStartStep;
use aodihis\craftpipeline\Steps\RunPipelineStep;
use aodihis\craftpipeline\Steps\SendEmailStep;
use aodihis\craftpipeline\Steps\TransformStep;
use aodihis\craftpipeline\Steps\UpdateAssetStep;
use aodihis\craftpipeline\Steps\UpdateEntryStep;
use aodihis\craftpipeline\Steps\UpdateUserStep;
use CraftCms\Cms\Cms;
use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Element\Events\ElementActionsResolving;
use CraftCms\Cms\Element\Events\ElementDeleted;
use CraftCms\Cms\Element\Events\ElementSaved;
use CraftCms\Cms\Mcp\CapabilityRegistry;
use CraftCms\Cms\Mcp\Events\CollectingAdminInstructions;
use CraftCms\Cms\Mcp\Events\DiscoveringCapability;
use CraftCms\Cms\Plugin\Plugin as BasePlugin;
use CraftCms\Cms\Plugin\PluginSettings;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Number;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use CraftCms\Cms\User\Data\Permission;
use Illuminate\Console\Scheduling\Schedule;
use Override;

use function CraftCms\Cms\currentUser;

/**
 * Registers triggers, steps, settings and listeners.
 */
class Plugin extends BasePlugin
{
    public const string PERMISSION_MANAGE_PIPELINES = 'pipeline:managePipelines';

    public const string PERMISSION_VIEW_RUNS = 'pipeline:viewRuns';

    public bool $hasCpSection = true;

    public bool $hasCpSettings = true;

    public bool $hasReadOnlyCpSettings = true;

    protected array $vite = ['input' => ['resources/js/pipeline.ts']];

    protected array $commands = [
        ListPipelinesCommand::class,
        RunPipelineCommand::class,
        RetryRunCommand::class,
        PruneRunsCommand::class,
        ExportPipelineCommand::class,
        ImportPipelineCommand::class,
    ];

    protected array $events = [
        ElementSaved::class => HandleEntrySaved::class,
        ElementDeleted::class => HandleEntryDeleted::class,
        ElementActionsResolving::class => RegisterEntryActions::class,
        DiscoveringCapability::class => FilterMcpCapabilities::class,
        CollectingAdminInstructions::class => AddMcpInstructions::class,
        RunFailed::class => SendRunFailedAlert::class,
        PipelinePaused::class => SendPipelinePausedAlert::class,
    ];

    public function boot(): void
    {
        $registerSteps = static function (Steps $steps): void {
            $steps->registerBuiltIn(
                ContinueIfStep::class,
                LoopStartStep::class,
                LoopEndStep::class,
                TransformStep::class,
                DelayStep::class,
                RunPipelineStep::class,
                ClearCacheStep::class,
                FindEntriesStep::class,
                CreateEntryStep::class,
                UpdateEntryStep::class,
                DeleteEntryStep::class,
                UpdateAssetStep::class,
                FindUsersStep::class,
                UpdateUserStep::class,
                AgentStep::class,
                AiImageStep::class,
                HttpRequestStep::class,
                SendEmailStep::class,
            );
        };

        $this->app->afterResolving(Steps::class, $registerSteps);

        if ($this->app->resolved(Steps::class)) {
            $registerSteps($this->app->make(Steps::class));
        }

        $registerCapabilities = static function (CapabilityRegistry $capabilities): void {
            $capabilities->register(PipelineCapabilities::class);
            $capabilities->register(PipelineOperationCapabilities::class);
            $capabilities->register(RunCapabilities::class);
        };

        $this->app->afterResolving(CapabilityRegistry::class, $registerCapabilities);

        if ($this->app->resolved(CapabilityRegistry::class)) {
            $registerCapabilities($this->app->make(CapabilityRegistry::class));
        }
    }

    #[Override]
    protected function getPermissions(): array
    {
        return [
            new Permission(
                key: self::PERMISSION_MANAGE_PIPELINES,
                label: 'Manage pipelines',
                info: 'Create, edit, enable, pause, delete and run pipelines.',
                warning: 'Allows changing content that steps reach and sending content to outside URLs or by email.',
            ),
            new Permission(
                key: self::PERMISSION_VIEW_RUNS,
                label: 'View runs',
                info: 'Read the pipeline run log and step history.',
            ),
        ];
    }

    #[Override]
    protected static function createSettings(): PluginSettings
    {
        return new Settings();
    }

    #[Override]
    public function settingsUi(UiContext $context = new UiContext()): Ui
    {
        return Ui::make([
            Field::make('Runs per pipeline per hour', Number::make('runsPerHour')->min(0))->instructions(
                'Maximum live runs per pipeline in a rolling hour before pausing. Set to 0 for unlimited.',
            ),
            Field::make('Agent tokens per pipeline per day', Number::make('tokensPerDay')->min(0))->instructions(
                'Maximum AI agent tokens per pipeline in a rolling 24 hours before pausing. Set to 0 for unlimited.',
            ),
            Field::make('Consecutive failures before pausing', Number::make('maxFailures')->min(0))->instructions(
                'Pauses a pipeline after this many consecutive failed live runs. Set to 0 to disable.',
            ),
            Field::make('Entry cooldown (seconds)', Number::make('entryCooldownSeconds')->min(0))->instructions(
                'Ignores repeat triggers for the same entry within this window after a run starts. Set to 0 to disable.',
            ),
            Field::make('Default loop max iterations', Number::make('defaultLoopMaxIterations')->min(1))->instructions(
                'Default maximum items processed by a Loop step when the step does not set its own limit.',
            ),
            Field::make('HTTP request timeout (seconds)', Number::make('httpTimeoutSeconds')->min(1))->instructions(
                'Maximum seconds an HTTP Request step waits for a response before failing.',
            ),
            Field::make('Maximum delay (seconds)', Number::make('maxDelaySeconds')->min(1))->instructions(
                'Maximum seconds a Delay step may wait before resuming (default 604800 seconds / 7 days).',
            ),
            Field::make('Keep run logs for (days)', Number::make('pruneDays')->min(0))->instructions(
                'Automatically deletes run and step history older than this many days. Set to 0 to keep forever.',
            ),
            Field::make('Queue name', Text::make('queueName')->placeholder(Cms::config()->queue->name))->instructions(
                'Queue name for pipeline jobs. Leave blank to use Craft’s default queue. Supports environment variables (e.g. $PIPELINE_QUEUE).',
            ),
            Field::make('Job timeout (seconds)', Number::make('jobTimeoutSeconds')->min(10)->max(3600))->instructions(
                'Maximum seconds a queued pipeline job may run before the queue worker times it out (10–3600).',
            ),
            Field::make(
                'Alert email addresses',
                Text::make('alertEmails')->placeholder('ops@example.com'),
            )->instructions(
                'Comma-separated emails notified when a pipeline is auto-paused by a circuit breaker. Leave blank to disable alerts. Supports environment variables (e.g. $PIPELINE_ALERTS).',
            ),
            Field::make('Notify on every failed run', Lightswitch::make('notifyOnRunFailure'))->instructions(
                'Also email alert recipients whenever any live pipeline run fails, before the consecutive-failure breaker trips.',
            ),
            Field::make('Enable MCP and AI assistant tools', Lightswitch::make('enableMcp'))->instructions(
                'Exposes Pipeline tools to Craft’s authenticated MCP server and AI assistant. Users still need the Manage pipelines or View runs permission.',
            ),
            Field::make('Allow private network URLs', Lightswitch::make('allowPrivateUrls'))->instructions(
                'Allows HTTP Request steps to reach loopback, private network, or local addresses. Leave off in production to prevent SSRF.',
            ),
        ]);
    }

    #[Override]
    protected function schedule(Schedule $schedule): void
    {
        $schedule
            ->call(function (): void {
                $this->app->make(Scheduler::class)->dispatchDue();
            })
            ->everyMinute()
            ->name('pipeline:dispatch-due-schedules')
            ->withoutOverlapping();

        $schedule
            ->call(function (): void {
                $days = Settings::current()->pruneDays;

                if ($days > 0) {
                    $this->app->make(Pipelines::class)->pruneRuns($days);
                }
            })
            ->daily()
            ->name('pipeline:prune-runs')
            ->withoutOverlapping();
    }

    #[Override]
    public function getCpNavItem(): ?NavItem
    {
        $user = currentUser();

        if ($user === null) {
            return null;
        }

        $subnav = [];

        if ($user->can(self::PERMISSION_MANAGE_PIPELINES)) {
            $subnav['pipelines'] = new NavItem()
                ->label('Pipelines')
                ->href('pipeline');
        }

        if ($user->can(self::PERMISSION_VIEW_RUNS)) {
            $subnav['runs'] = new NavItem()
                ->label('Runs')
                ->href('pipeline/runs');
        }

        if ($user->isAdmin()) {
            $subnav['settings'] = new NavItem()
                ->label('Settings')
                ->href('pipeline/settings');
        }

        if ($subnav === []) {
            return null;
        }

        $first = array_first($subnav);

        return new NavItem()
            ->label('Pipeline')
            ->href($first->href)
            ->icon($this->cpNavIconPath())
            ->subnav($subnav);
    }
}
