<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Console\Commands;

use aodihis\craftpipeline\Data\FieldValueCast;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Pipelines;
use Illuminate\Console\Command;

/**
 * Deletes pipeline run history older than the configured retention period.
 */
final class PruneRunsCommand extends Command
{
    protected $signature = 'pipeline:prune
        {--days= : Override the retention period in days}';

    protected $description = 'Delete pipeline runs older than the retention window';

    public function handle(Pipelines $pipelines): int
    {
        $rawDays = $this->option('days');
        $hasOverride = $rawDays !== null && $rawDays !== '';
        $days = $hasOverride ? FieldValueCast::positiveInt($rawDays) : Settings::current()->pruneDays;

        if ($hasOverride && $days === null) {
            $this->error('The --days option must be a positive integer.');

            return self::FAILURE;
        }

        if ($days === null || $days <= 0) {
            $this->warn('Run pruning is disabled in settings (pruneDays = 0). Pass --days=<n> to prune manually.');

            return self::SUCCESS;
        }

        $deleted = $pipelines->pruneRuns($days);
        $this->info("Deleted {$deleted} pipeline run(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
