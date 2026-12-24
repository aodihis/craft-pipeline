<?php

declare(strict_types=1);

use aodihis\craftpipeline\Database\Table;

it('names the tables', function (): void {
    expect(Table::PIPELINES)
        ->toBe('pipe_pipelines')
        ->and(Table::TRIGGERS)
        ->toBe('pipe_triggers')
        ->and(Table::RUNS)
        ->toBe('pipe_runs')
        ->and(Table::RUN_STEPS)
        ->toBe('pipe_run_steps');
});
