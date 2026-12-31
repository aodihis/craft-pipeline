<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\AiOptions;
use aodihis\craftpipeline\Services\EditorOptions;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Services\Triggers;
use CraftCms\Cms\Ai\Enums\Modality;
use CraftCms\Cms\Support\Url;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the editor for a new pipeline, or an existing one by ID.
 */
final class EditController
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly EditorOptions $options,
        private readonly AiOptions $aiOptions,
        private readonly Steps $steps,
        private readonly Triggers $triggers,
    ) {}

    public function __invoke(?int $id = null): Response
    {
        $pipeline = $id !== null ? $this->pipelines->find($id) : null;

        if ($id !== null && $pipeline === null) {
            abort(404);
        }

        return Inertia::render('pipeline/Edit', [
            'title' => null,
            'id' => $pipeline?->id,
            'indexUrl' => Url::cpUrl('pipeline'),
            'saveUrl' => $pipeline === null ? Url::cpUrl('pipeline') : Url::cpUrl('pipeline/' . $pipeline->id),
            'deleteUrl' => $pipeline === null ? null : Url::cpUrl('pipeline/' . $pipeline->id),
            'duplicateUrl' => $pipeline === null ? null : Url::cpUrl('pipeline/' . $pipeline->id . '/duplicate'),
            'exportUrl' => $pipeline === null ? null : Url::cpUrl('pipeline/' . $pipeline->id . '/export'),
            'pauseUrl' => $pipeline === null ? null : Url::cpUrl('pipeline/' . $pipeline->id . '/pause'),
            'resumeUrl' => $pipeline === null ? null : Url::cpUrl('pipeline/' . $pipeline->id . '/resume'),
            'runUrl' => $pipeline === null ? null : Url::cpUrl('pipeline/' . $pipeline->id . '/run'),
            'dryRunUrl' => $pipeline === null ? null : Url::cpUrl('pipeline/' . $pipeline->id . '/dry-run'),
            'testHttpUrl' => Url::cpUrl('pipeline/test-http'),
            'pipeline' => $pipeline === null
                ? null
                : [
                    'id' => $pipeline->id,
                    'name' => $pipeline->name,
                    'enabled' => $pipeline->enabled,
                    'pausedAt' => $pipeline->pausedAt?->toIso8601String(),
                    'pausedReason' => $pipeline->pausedReason,
                    'triggers' => $pipeline
                        ->triggers
                        ->map(static fn(Trigger $trigger): array => [
                            'id' => $trigger->id,
                            'handle' => $trigger->handle,
                            'type' => $trigger->typeValue(),
                            'settings' => $trigger->settings ?? [],
                        ])
                        ->values()
                        ->all(),
                    'steps' => $pipeline->steps,
                ],
            'sections' => $this->options->sections(),
            'entryTypes' => $this->options->entryTypes(),
            'sites' => $this->options->sites(),
            'volumes' => $this->options->volumes(),
            'authors' => $this->options->authors(),
            'userGroups' => $this->options->userGroups(),
            'userFields' => $this->options->userFields(),
            'pipelines' => $this->options->pipelines(),
            'envVars' => $this->options->envVars(),
            'ai' => $this->aiOptions->forEditor(),
            'aiImage' => $this->aiOptions->forEditor(Modality::Image),
            'customSteps' => $this->steps->customDefinitions(),
            'customTriggers' => $this->triggers->customDefinitions(),
        ]);
    }
}
