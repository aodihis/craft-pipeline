<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Events;

use aodihis\craftpipeline\Models\Pipeline;

/**
 * Dispatched when a pipeline is paused manually or automatically by a circuit breaker.
 */
final readonly class PipelinePaused
{
    public function __construct(
        public Pipeline $pipeline,
        public string $reason,
        public bool $automatic,
    ) {}
}
