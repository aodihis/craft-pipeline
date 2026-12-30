<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Data\RunFormatting;
use aodihis\craftpipeline\Data\RunProgress;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\RunRetrier;
use aodihis\craftpipeline\Services\Runs;
use aodihis\craftpipeline\Services\Triggers;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\View\TemplateMode;

use function CraftCms\Cms\currentUser;
use function CraftCms\Cms\template;

/**
 * Renders an individual pipeline run with step data and retry actions.
 */
final class RunController
{
    public function __construct(
        private readonly Triggers $triggers,
    ) {}

    public function __invoke(Runs $runs, RunRetrier $retrier, int $id): CpScreenResponse
    {
        $run = $runs->find($id);

        if ($run === null) {
            abort(404);
        }

        $detailHtml = template(
            'pipeline/runs/_detail',
            self::detailData($run, $retrier, $this->triggers),
            templateMode: TemplateMode::Cp,
        );

        return new CpScreenResponse()
            ->title('Run #' . $run->id)
            ->selectedSubnavItem('runs')
            ->crumbs([
                ['label' => 'Runs', 'url' => Url::cpUrl('pipeline/runs')],
            ])
            ->contentTemplate('pipeline/runs/show', [
                'run' => $run,
                'detailHtml' => $detailHtml,
                'statusUrl' => Url::cpUrl('pipeline/runs/' . $run->id . '/status'),
                'etag' => $runs->etagFor($run, self::viewerScope()),
            ]);
    }

    /** @return array<string, mixed> */
    public static function detailData(Run $run, RunRetrier $retrier, ?Triggers $triggers = null): array
    {
        $canManage = self::viewerScope() === 'manage';
        $retryDisabledReason = $canManage ? $retrier->retryBlockedReason($run) : null;
        $canRetry = $canManage && $retryDisabledReason === null;
        $canRetryFromFailed = $canRetry && $retrier->canRetryFromFailed($run);
        $registry = $triggers ?? app(Triggers::class);

        return [
            'run' => $run,
            'triggerLabel' => $run->trigger !== null ? $registry->label($run->trigger->type) : null,
            'canManage' => $canManage,
            'canRetry' => $canRetry,
            'canRetryFromFailed' => $canRetryFromFailed,
            'retryDisabledReason' => $retryDisabledReason,
            'retryUrl' => Url::cpUrl('pipeline/runs/' . $run->id . '/retry'),
            'pipelineUrl' => Url::cpUrl('pipeline/' . $run->pipelineId),
            'totalTokens' => (int) $run->steps->sum('tokens'),
            'durationLabel' => RunFormatting::duration($run),
            'progress' => RunProgress::forRun($run),
        ];
    }

    public static function viewerScope(): string
    {
        return currentUser()?->can(Plugin::PERMISSION_MANAGE_PIPELINES) ?? false ? 'manage' : 'view';
    }
}
