<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Console\Commands;

use aodihis\craftpipeline\Data\FieldValueCast;
use aodihis\craftpipeline\Data\TriggerSelector;
use aodihis\craftpipeline\Enums\DryRunMode;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Mcp\McpSerializer;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\RunStep;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Runner;
use aodihis\craftpipeline\Services\TriggerDispatcher;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Queues a manual live run or executes an immediate dry run for a pipeline.
 */
final class RunPipelineCommand extends Command
{
    protected $signature = 'pipeline:run
        {pipeline : Pipeline ID or UID}
        {--entry= : Optional Craft entry ID}
        {--user= : Optional Craft user ID for dry runs}
        {--site= : Optional Craft site ID}
        {--trigger= : Optional trigger handle}
        {--dry-run : Execute a dry run immediately instead of queueing a live run}
        {--skip-ai : Skip live AI calls during a dry run}
        {--json : Output JSON}';

    protected $description = 'Queue a manual pipeline run or run a dry run immediately';

    public function handle(Pipelines $pipelines, TriggerDispatcher $dispatcher, Runner $runner): int
    {
        $identifier = (string) $this->argument('pipeline');
        $pipeline = ctype_digit($identifier) ? $pipelines->find((int) $identifier) : $pipelines->findByUid($identifier);

        if ($pipeline === null) {
            $this->error("Pipeline not found: {$identifier}.");

            return self::FAILURE;
        }

        try {
            $entryId = $this->parsePositiveOption('entry');
            $userId = $this->parsePositiveOption('user');
            $siteId = $this->parsePositiveOption('site');
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $selector = [
            'triggerHandle' => $this->option('trigger'),
            'userId' => $userId,
        ];

        if ((bool) $this->option('dry-run')) {
            return $this->executeDryRun($runner, $pipeline, $selector, $entryId, $siteId);
        }

        return $this->queueLiveRun($dispatcher, $pipeline, $selector, $entryId, $siteId);
    }

    private function parsePositiveOption(string $name): ?int
    {
        $raw = $this->option($name);

        if (in_array($raw, [null, ''], strict: true)) {
            return null;
        }

        return (
            FieldValueCast::positiveInt($raw) ?? throw new InvalidArgumentException(
                "The --{$name} option must be a positive integer.",
            )
        );
    }

    /** @param array<string, mixed> $selector */
    private function executeDryRun(
        Runner $runner,
        Pipeline $pipeline,
        array $selector,
        ?int $entryId,
        ?int $siteId,
    ): int {
        try {
            $trigger = TriggerSelector::requireForDryRun($pipeline, $selector);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $mode = (bool) $this->option('skip-ai') ? DryRunMode::SkipAi : DryRunMode::Live;
        $trigger->setRelation('pipeline', $pipeline);
        $run = $runner->dryRun($trigger, $entryId, $siteId, $mode, TriggerSelector::dryRunPayload($selector));
        $run->setRelation('pipeline', $pipeline);
        $run->setRelation('trigger', $trigger);
        $run->load(['steps' => static fn($query) => $query->orderBy('position')->orderBy('id')]);

        $this->renderDryRun($run);

        return $run->status === RunStatus::Failed ? self::FAILURE : self::SUCCESS;
    }

    private function renderDryRun(Run $run): void
    {
        if ((bool) $this->option('json')) {
            $this->line(json_encode(
                McpSerializer::runDetail($run),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ));

            return;
        }

        $this->info("Dry run #{$run->id} finished with status: {$run->status->value}");

        $rows = $run->steps->map(static fn(RunStep $step): array => [
            $step->handle,
            (string) $step->status,
            (string) $step->durationMs,
            (string) $step->error,
        ])->all();

        $this->table(['Step', 'Status', 'Duration (ms)', 'Error'], $rows);
    }

    /** @param array<string, mixed> $selector */
    private function queueLiveRun(
        TriggerDispatcher $dispatcher,
        Pipeline $pipeline,
        array $selector,
        ?int $entryId,
        ?int $siteId,
    ): int {
        $trigger = TriggerSelector::forManualRun($pipeline, $selector);

        if ($trigger === null) {
            $this->error('Pipeline has no matching manual trigger.');

            return self::FAILURE;
        }

        $trigger->setRelation('pipeline', $pipeline);
        $run = $dispatcher->dispatch($trigger, $entryId, siteId: $siteId);

        if ($run === null) {
            $this->error(TriggerSelector::blockedReason($pipeline));

            return self::FAILURE;
        }

        $run->setRelation('pipeline', $pipeline);
        $run->setRelation('trigger', $trigger);

        if ((bool) $this->option('json')) {
            $this->line(json_encode(
                McpSerializer::runSummary($run),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ));

            return self::SUCCESS;
        }

        $this->info("Queued run #{$run->id} for pipeline \"{$pipeline->name}\".");

        return self::SUCCESS;
    }
}
