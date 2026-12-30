<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Console\Commands;

use aodihis\craftpipeline\Mcp\McpSerializer;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Pipelines;
use Illuminate\Console\Command;

/**
 * Lists configured pipelines with their status, triggers, and latest run.
 */
final class ListPipelinesCommand extends Command
{
    protected $signature = 'pipeline:list
        {--enabled : Show only enabled pipelines}
        {--disabled : Show only disabled pipelines}
        {--paused : Show only paused pipelines}
        {--json : Output JSON instead of a table}';

    protected $description = 'List all Craft Pipeline workflows';

    public function handle(Pipelines $pipelines): int
    {
        $items = $pipelines->all();

        if ((bool) $this->option('enabled')) {
            $items = $items->filter(static fn(Pipeline $pipeline): bool => $pipeline->enabled);
        }

        if ((bool) $this->option('disabled')) {
            $items = $items->filter(static fn(Pipeline $pipeline): bool => !$pipeline->enabled);
        }

        if ((bool) $this->option('paused')) {
            $items = $items->filter(static fn(Pipeline $pipeline): bool => $pipeline->pausedAt !== null);
        }

        $items = $items->values();

        if ((bool) $this->option('json')) {
            $payload = $items->map(McpSerializer::pipelineSummary(...))->all();
            $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        if ($items->isEmpty()) {
            $this->info('No pipelines found.');

            return self::SUCCESS;
        }

        $rows = $items->map(static fn(Pipeline $pipeline): array => [
            $pipeline->id,
            $pipeline->name,
            self::statusLabel($pipeline),
            $pipeline->triggers->map(static fn(Trigger $trigger): string => $trigger->typeValue())->implode(', '),
            count($pipeline->steps),
            $pipeline->latestRun?->status->value ?? '-',
        ])->all();

        $this->table(['ID', 'Name', 'Status', 'Triggers', 'Steps', 'Latest Run'], $rows);

        return self::SUCCESS;
    }

    private static function statusLabel(Pipeline $pipeline): string
    {
        if ($pipeline->pausedAt !== null) {
            return 'Paused';
        }

        return $pipeline->enabled ? 'Enabled' : 'Disabled';
    }
}
