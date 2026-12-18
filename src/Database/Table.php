<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Database;

/**
 * Table names.
 */
final class Table
{
    public const string PIPELINES = 'pipeline_pipelines';

    public const string RUNS = 'pipeline_runs';

    public const string RUN_STEPS = 'pipeline_run_steps';
}
