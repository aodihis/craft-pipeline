<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Database;

/**
 * Table names.
 */
final class Table
{
    public const string PIPELINES = 'pline_pipelines';

    public const string TRIGGERS = 'pline_triggers';

    public const string RUNS = 'pline_runs';

    public const string RUN_STEPS = 'pline_run_steps';
}
