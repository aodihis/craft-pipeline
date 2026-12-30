<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Console\Commands;

use aodihis\craftpipeline\Services\PipelinePortability;
use aodihis\craftpipeline\Services\Pipelines;
use Illuminate\Console\Command;

/**
 * Exports a pipeline as portable JSON to stdout or a file.
 */
final class ExportPipelineCommand extends Command
{
    protected $signature = 'pipeline:export
        {pipeline : Pipeline ID or UID}
        {--output= : Write JSON to a file path instead of stdout}';

    protected $description = 'Export a pipeline definition as portable JSON';

    public function handle(Pipelines $pipelines, PipelinePortability $portability): int
    {
        $identifier = (string) $this->argument('pipeline');
        $pipeline = ctype_digit($identifier) ? $pipelines->find((int) $identifier) : $pipelines->findByUid($identifier);

        if ($pipeline === null) {
            $this->error("Pipeline not found: {$identifier}.");

            return self::FAILURE;
        }

        $json = json_encode(
            $portability->export($pipeline),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        $outputPath = $this->option('output');

        if (is_string($outputPath) && trim($outputPath) !== '') {
            $dir = dirname($outputPath);

            if (is_dir($outputPath) || !is_dir($dir) || !is_writable($dir)) {
                $this->error("Could not write export file: {$outputPath}.");

                return self::FAILURE;
            }

            if (file_put_contents($outputPath, $json . "\n") === false) {
                $this->error("Could not write export file: {$outputPath}.");

                return self::FAILURE;
            }

            $this->info("Exported pipeline \"{$pipeline->name}\" to {$outputPath}.");

            return self::SUCCESS;
        }

        $this->output->writeln($json);

        return self::SUCCESS;
    }
}
