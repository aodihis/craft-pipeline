<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Console\Commands;

use aodihis\craftpipeline\Mcp\McpSerializer;
use aodihis\craftpipeline\Services\RunRetrier;
use aodihis\craftpipeline\Services\Runs;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Queues a manual retry for a finished pipeline run.
 */
final class RetryRunCommand extends Command
{
    protected $signature = 'pipeline:retry
        {run : Run ID or UID}
        {--from-failed : Resume from the failed step instead of retrying all steps}
        {--json : Output JSON}';

    protected $description = 'Queue a retry for a finished pipeline run';

    public function handle(Runs $runs, RunRetrier $retrier): int
    {
        $identifier = (string) $this->argument('run');
        $source = ctype_digit($identifier) ? $runs->find((int) $identifier) : $runs->findByUid($identifier);

        if ($source === null) {
            $this->error("Run not found: {$identifier}.");

            return self::FAILURE;
        }

        try {
            $retried = (bool) $this->option('from-failed')
                ? $retrier->retryFromFailed($source)
                : $retrier->retryAll($source);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $retried->setRelation('pipeline', $source->pipeline);
        $retried->setRelation('trigger', $source->trigger ?? $source->pipeline->triggers->first());

        if ((bool) $this->option('json')) {
            $this->line(json_encode(
                McpSerializer::runSummary($retried),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ));

            return self::SUCCESS;
        }

        $this->info("Queued retry run #{$retried->id} from run #{$source->id}.");

        return self::SUCCESS;
    }
}
