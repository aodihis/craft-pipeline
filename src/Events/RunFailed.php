<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Events;

use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;

/**
 * Dispatched when a live pipeline run fails.
 */
final readonly class RunFailed
{
    public function __construct(
        public Pipeline $pipeline,
        public Run $run,
        public string $error,
    ) {}
}
