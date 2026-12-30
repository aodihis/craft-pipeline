<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Listeners;

use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Plugin;
use CraftCms\Cms\Mcp\Events\CollectingAdminInstructions;
use Illuminate\Http\Request;

/**
 * Appends pipeline tool guidance to Craft MCP and AI assistant instructions.
 */
final class AddMcpInstructions
{
    public function __construct(
        private readonly Request $request,
    ) {}

    public function __invoke(CollectingAdminInstructions $event): void
    {
        if (!Settings::current()->enableMcp) {
            return;
        }

        $user = $this->request->craftUser();

        if ($user === null) {
            return;
        }

        $canManage = $user->can(Plugin::PERMISSION_MANAGE_PIPELINES);
        $canViewRuns = $user->can(Plugin::PERMISSION_VIEW_RUNS);

        if (!$canManage && !$canViewRuns) {
            return;
        }

        $lines = ['Pipeline plugin tools:'];

        if ($canManage) {
            $lines[] = '- Always call pipeline_schema before pipeline_create or pipeline_update to inspect trigger/step settings schemas, output keys, Twig variable syntax, and Craft IDs—never guess settings keys or pass empty settings for steps with required fields.';
            $lines[] = '- Always call pipeline_get before pipeline_update. Pass the previous value for any field you include without changing (or omit optional top-level fields); passing triggers or steps replaces the entire list, so preserve all unchanged triggers (with their existing id) and all unchanged steps with their full settings.';
            $lines[] = '- Pipelines created with pipeline_create default to disabled (enabled: false) so they can be reviewed or tested with pipeline_dry_run before enabling.';
            $lines[] = '- Use pipeline_pause, pipeline_resume, pipeline_run (manual triggers), and pipeline_runs_retry for operational control over existing pipelines and failed runs.';
        }

        if ($canViewRuns) {
            $lines[] = '- Use pipeline_runs_list and pipeline_runs_get to query run history and inspect per-step inputs, outputs, errors, and token usage.';
        }

        $event->instructions[] = implode("\n", $lines);
    }
}
