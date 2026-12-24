<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\TriggerDispatcher;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Queues a live run for a pipeline's manual trigger.
 */
final class RunPipelineController
{
    public function __invoke(Request $request, Pipelines $pipelines, TriggerDispatcher $dispatcher, int $id): Response
    {
        $pipeline = $pipelines->find($id);

        if ($pipeline === null) {
            abort(404);
        }

        $trigger = $pipeline->triggers->first(static fn(Trigger $item): bool => $item->type === TriggerType::Manual);

        if ($trigger === null) {
            return $this->failure($request, 'Pipeline has no manual trigger.');
        }

        $trigger->setRelation('pipeline', $pipeline);

        $validated = $request->validate([
            'entryId' => ['nullable', 'integer', 'min:1'],
        ]);

        $rawEntryId = $validated['entryId'] ?? null;
        $entryId = $rawEntryId !== null ? (int) $rawEntryId : null;
        $run = $dispatcher->dispatch($trigger, $entryId);

        if ($run === null) {
            return $this->failure($request, $this->blockedMessage($pipeline));
        }

        if ($request->expectsJson()) {
            return new JsonResponse([
                'id' => $run->id,
                'status' => $run->status->value,
                'dryRun' => false,
            ]);
        }

        Flash::success('Pipeline “' . $pipeline->name . '” queued to run.');

        return redirect(Url::cpUrl('pipeline'));
    }

    private function failure(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse(['error' => $message], 422);
        }

        Flash::error($message);

        return redirect(Url::cpUrl('pipeline'));
    }

    private function blockedMessage(Pipeline $pipeline): string
    {
        if (!$pipeline->enabled) {
            return 'Pipeline is disabled.';
        }

        if ($pipeline->pausedAt !== null) {
            return $pipeline->pausedReason ?? 'Pipeline is paused.';
        }

        return 'Pipeline run was skipped by loop guards.';
    }
}
