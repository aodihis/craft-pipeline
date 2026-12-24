<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Data\RunFormatting;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\RunRetrier;
use aodihis\craftpipeline\Services\Runs;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Url;

use function CraftCms\Cms\currentUser;

/**
 * Renders an individual pipeline run with step data and retry actions.
 */
final class RunController
{
    public function __invoke(Runs $runs, RunRetrier $retrier, int $id): CpScreenResponse
    {
        $run = $runs->find($id);

        if ($run === null) {
            abort(404);
        }

        $user = currentUser();
        $canManage = $user === null || $user->can(Plugin::PERMISSION_MANAGE_PIPELINES);
        $retryDisabledReason = $canManage ? $retrier->retryBlockedReason($run) : null;
        $canRetry = $canManage && $retryDisabledReason === null;
        $canRetryFromFailed = $canRetry && $retrier->canRetryFromFailed($run);
        $totalTokens = (int) $run->steps->sum('tokens');

        return new CpScreenResponse()
            ->title('Run #' . $run->id)
            ->selectedSubnavItem('runs')
            ->crumbs([
                ['label' => 'Runs', 'url' => Url::cpUrl('pipeline/runs')],
            ])
            ->contentTemplate('pipeline/runs/show', [
                'run' => $run,
                'canManage' => $canManage,
                'canRetry' => $canRetry,
                'canRetryFromFailed' => $canRetryFromFailed,
                'retryDisabledReason' => $retryDisabledReason,
                'retryUrl' => Url::cpUrl('pipeline/runs/' . $run->id . '/retry'),
                'pipelineUrl' => Url::cpUrl('pipeline/' . $run->pipelineId),
                'totalTokens' => $totalTokens,
                'durationLabel' => RunFormatting::duration($run),
            ]);
    }
}
