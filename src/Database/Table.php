<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Database;

/**
 * Table names.
 */
final class Table
{
    public const string PIPELINES = 'pipe_pipelines';

    public const string TRIGGERS = 'pipe_triggers';

    public const string RUNS = 'pipe_runs';

    public const string RUN_STEPS = 'pipe_run_steps';
}
