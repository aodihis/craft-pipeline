<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Exceptions;

use RuntimeException;

final class UnknownStep extends RuntimeException
{
    public static function forType(string $type): self
    {
        return new self("No step is registered for type \"{$type}\".");
    }
}
