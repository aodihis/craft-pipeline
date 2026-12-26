<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Exceptions;

use InvalidArgumentException;

/**
 * Thrown when saving a pipeline would create a trigger/write loop conflict.
 */
final class PipelineConflict extends InvalidArgumentException
{
    public function __construct(
        public readonly string $key,
        string $message,
    ) {
        parent::__construct($message);
    }
}
