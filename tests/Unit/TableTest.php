<?php

declare(strict_types=1);

use aodihis\craftpipeline\Database\Table;

it('names the tables', function (): void {
    expect(Table::PIPELINES)
        ->toBe('pipeline_pipelines')
        ->and(Table::RUNS)
        ->toBe('pipeline_runs')
        ->and(Table::RUN_STEPS)
        ->toBe('pipeline_run_steps');
});
