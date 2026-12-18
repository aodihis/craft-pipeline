<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Tests\Support;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;
use RuntimeException;

/**
 * Always throws.
 */
final class FailingStep implements Step
{
    public static function type(): string
    {
        return 'failing';
    }

    public static function label(): string
    {
        return 'Failing';
    }

    public function run(RunContext $context, array $settings): array
    {
        throw new RuntimeException('Step failed.');
    }
}
