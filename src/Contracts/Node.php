<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Contracts;

/**
 * Common contract for pipeline nodes (triggers and steps).
 */
interface Node
{
    public static function type(): string;

    public static function label(): string;
}
