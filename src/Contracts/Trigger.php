<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Contracts;

/**
 * A custom event source that starts a pipeline. Register with `Triggers`.
 */
interface Trigger extends Node
{
    /**
     * Returns whether this trigger fires for the given settings and event payload.
     *
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $payload
     */
    public function matches(array $settings, array $payload): bool;
}
