<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\RunRetrier;
use aodihis\craftpipeline\Services\Runs;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

use function CraftCms\Cms\currentUser;

/**
 * Queues a manual retry for a finished pipeline run.
 */
final class RetryRunController
{
    public function __invoke(Request $request, Runs $runs, RunRetrier $retrier, int $id): Response
    {
        $run = $runs->findForRetry($id);

        if ($run === null) {
            abort(404);
        }

        $validated = $request->validate([
            'mode' => ['nullable', 'string', 'in:all,failed'],
        ]);

        $mode = $validated['mode'] ?? 'all';
        $fromFailed = $mode === 'failed';

        try {
            $retried = $fromFailed ? $retrier->retryFromFailed($run) : $retrier->retryAll($run);
        } catch (InvalidArgumentException $exception) {
            return $this->failure($request, $run->id, $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return new JsonResponse([
                'id' => $retried->id,
                'status' => $retried->status->value,
                'mode' => $mode,
            ]);
        }

        Flash::success(
            $fromFailed
                ? 'Queued retry from failed step as Run #' . $retried->id . '.'
                : 'Queued full retry as Run #' . $retried->id . '.',
        );

        return redirect($this->redirectTarget($retried->id));
    }

    private function failure(Request $request, int $runId, string $message): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse(['error' => $message], 422);
        }

        Flash::error($message);

        return redirect($this->redirectTarget($runId));
    }

    private function redirectTarget(int $runId): string
    {
        $user = currentUser();

        if ($user !== null && !$user->can(Plugin::PERMISSION_VIEW_RUNS)) {
            return Url::cpUrl('pipeline');
        }

        return Url::cpUrl('pipeline/runs/' . $runId);
    }
}
