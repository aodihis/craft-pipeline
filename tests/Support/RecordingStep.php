<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Tests\Support;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;

/**
 * Returns its settings as output.
 */
final class RecordingStep implements Step
{
    public static function type(): string
    {
        return 'recording';
    }

    public static function label(): string
    {
        return 'Recording';
    }

    public function run(RunContext $context, array $settings): array
    {
        return $settings;
    }
}
