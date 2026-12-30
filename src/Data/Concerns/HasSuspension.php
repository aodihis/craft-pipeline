<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data\Concerns;

/**
 * Suspension state for runs paused by a delay step.
 */
trait HasSuspension
{
    private ?int $suspendedSeconds = null;

    public function suspend(int $seconds): void
    {
        $this->suspendedSeconds = max(1, $seconds);
    }

    public function isSuspended(): bool
    {
        return $this->suspendedSeconds !== null;
    }

    public function suspendedSeconds(): ?int
    {
        return $this->suspendedSeconds;
    }
}
