<?php

declare(strict_types=1);

use aodihis\craftpipeline\Database\Table;

it('names the tables', function (): void {
    expect(Table::PIPELINES)
        ->toBe('pline_pipelines')
        ->and(Table::TRIGGERS)
        ->toBe('pline_triggers')
        ->and(Table::RUNS)
        ->toBe('pline_runs')
        ->and(Table::RUN_STEPS)
        ->toBe('pline_run_steps');
});
