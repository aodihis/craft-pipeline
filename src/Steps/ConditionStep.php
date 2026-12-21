<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\Twig;

/**
 * Stops the run unless a sandboxed Twig expression evaluates to true.
 */
final class ConditionStep implements Step
{
    public function __construct(
        private readonly Twig $twig,
    ) {}

    public static function type(): string
    {
        return 'condition';
    }

    public static function label(): string
    {
        return 'Condition';
    }

    public function run(RunContext $context, array $settings): array
    {
        $expression = is_string($settings['expression'] ?? null) ? $settings['expression'] : '';
        $passed = $this->twig->evaluate($expression, $context);

        if (!$passed) {
            $context->stop();
        }

        return ['passed' => $passed];
    }
}
