<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;

/**
 * Closes a loop block and records how many iterations ran.
 */
final class LoopEndStep implements Step
{
    public static function type(): string
    {
        return 'loopEnd';
    }

    public static function label(): string
    {
        return 'Loop end';
    }

    public function run(RunContext $context, array $settings): array
    {
        $result = $context->loopResult ?? [
            'iterations' => 0,
            'skipped' => 0,
        ];

        $context->loopResult = null;

        return $result;
    }
}
