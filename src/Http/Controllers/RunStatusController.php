<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Services\RunRetrier;
use aodihis\craftpipeline\Services\Runs;
use aodihis\craftpipeline\Services\Triggers;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

use function CraftCms\Cms\template;

/**
 * Returns live status and rendered run detail HTML with ETag change detection.
 */
final class RunStatusController
{
    public function __construct(
        private readonly Triggers $triggers,
    ) {}

    public function __invoke(Request $request, Runs $runs, RunRetrier $retrier, int $id): Response
    {
        $scope = RunController::viewerScope();
        $tag = $runs->statusTag($id, $scope);

        if ($tag === null) {
            abort(404);
        }

        $response = new Response('', headers: [
            'ETag' => $tag,
            'Cache-Control' => 'no-cache, private',
        ]);

        if ($response->isNotModified($request)) {
            return $response;
        }

        $run = $runs->find($id);

        if ($run === null) {
            abort(404);
        }

        $freshTag = $runs->etagFor($run, $scope);

        $html = template(
            'pipeline/runs/_detail',
            RunController::detailData($run, $retrier, $this->triggers),
            templateMode: TemplateMode::Cp,
        );

        return new JsonResponse([
            'status' => $run->status->value,
            'inProgress' => $run->status->isInProgress(),
            'html' => $html,
        ], headers: [
            'ETag' => $freshTag,
            'Cache-Control' => 'no-cache, private',
        ]);
    }
}
