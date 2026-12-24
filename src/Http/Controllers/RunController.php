<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Data\RunFormatting;
use aodihis\craftpipeline\Services\RunRetrier;
use aodihis\craftpipeline\Services\Runs;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Url;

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

        $retryDisabledReason = $retrier->retryBlockedReason($run);
        $canRetry = $retryDisabledReason === null;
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
