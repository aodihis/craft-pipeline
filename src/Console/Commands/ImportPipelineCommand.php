<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Console\Commands;

use aodihis\craftpipeline\Mcp\McpSerializer;
use aodihis\craftpipeline\Services\PipelinePortability;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Imports a portable pipeline JSON file into the database.
 */
final class ImportPipelineCommand extends Command
{
    private const int MAX_BYTES = 524_288;

    protected $signature = 'pipeline:import
        {file : Path to exported pipeline JSON file (use - for stdin)}
        {--enable : Enable the imported pipeline immediately}
        {--json : Output JSON}';

    protected $description = 'Import a pipeline from a portable JSON file';

    public function handle(PipelinePortability $portability): int
    {
        $source = (string) $this->argument('file');
        $contents = $this->readSource($source);

        if ($contents === null) {
            return self::FAILURE;
        }

        try {
            $pipeline = (bool) $this->option('enable')
                ? $portability->fromJsonEnabled($contents)
                : $portability->fromJson($contents);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ((bool) $this->option('json')) {
            $this->line(json_encode(
                McpSerializer::pipelineDetail($pipeline),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ));

            return self::SUCCESS;
        }

        $state = $pipeline->enabled ? 'enabled' : 'disabled';
        $this->info("Imported pipeline #{$pipeline->id} \"{$pipeline->name}\" ({$state}).");

        return self::SUCCESS;
    }

    private function readSource(string $source): ?string
    {
        $path = $source === '-' ? 'php://stdin' : $source;

        if ($source !== '-' && (!is_file($path) || !is_readable($path))) {
            $this->error("Import file not found or unreadable: {$source}.");

            return null;
        }

        $contents = file_get_contents($path, length: self::MAX_BYTES + 1);

        if ($contents === false) {
            $this->error("Could not read import source: {$source}.");

            return null;
        }

        if (strlen($contents) > self::MAX_BYTES) {
            $this->error('Import JSON exceeds the 512 KiB size limit.');

            return null;
        }

        return $contents;
    }
}
