<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Listeners;

use aodihis\craftpipeline\Mcp\PipelineCapabilities;
use aodihis\craftpipeline\Mcp\PipelineOperationCapabilities;
use aodihis\craftpipeline\Mcp\RunCapabilities;
use aodihis\craftpipeline\Models\Settings;
use CraftCms\Cms\Mcp\Events\DiscoveringCapability;

/**
 * Hides pipeline MCP capabilities unless enabled in plugin settings.
 */
final class FilterMcpCapabilities
{
    private const array CAPABILITY_CLASSES = [
        PipelineCapabilities::class,
        PipelineOperationCapabilities::class,
        RunCapabilities::class,
    ];

    public function __invoke(DiscoveringCapability $event): void
    {
        $handler = $event->reference->handler;

        if (!is_array($handler) || !in_array($handler[0], self::CAPABILITY_CLASSES, strict: true)) {
            return;
        }

        if (!Settings::current()->enableMcp) {
            $event->allowed = false;
        }
    }
}
