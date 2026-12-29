<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Data\FieldValueCast;
use aodihis\craftpipeline\Data\TriggerSelector;
use aodihis\craftpipeline\Models\Pipeline;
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

        $validated = $request->validate([
            'entryId' => ['nullable', 'integer', 'min:1'],
            'siteId' => ['nullable', 'integer', 'min:1'],
            'triggerId' => ['nullable', 'integer', 'min:1'],
            'triggerHandle' => ['nullable', 'string', 'max:255'],
        ]);

        $trigger = TriggerSelector::forManualRun($pipeline, $validated);

        if ($trigger === null) {
            return $this->failure($request, 'Pipeline has no manual trigger.');
        }

        $trigger->setRelation('pipeline', $pipeline);
        $entryId = FieldValueCast::positiveInt($validated['entryId'] ?? null);
        $siteId = FieldValueCast::positiveInt($validated['siteId'] ?? null);
        $run = $dispatcher->dispatch($trigger, $entryId, siteId: $siteId);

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
