<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Exceptions;

use RuntimeException;

final class UnknownTrigger extends RuntimeException
{
    public static function forType(string $type): self
    {
        return new self("No trigger is registered for type \"{$type}\".");
    }
}
