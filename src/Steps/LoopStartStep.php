<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\FieldValueCast;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Twig;
use InvalidArgumentException;

/**
 * Evaluates a Twig list expression to begin a loop block.
 */
final class LoopStartStep extends BaseStep
{
    private const int MAX_ITERATIONS_CEILING = 1000;

    public function __construct(
        private readonly Twig $twig,
    ) {}

    public static function type(): string
    {
        return 'loopStart';
    }

    public static function label(): string
    {
        return 'Loop start';
    }

    public function run(RunContext $context, array $settings): array
    {
        $expression = is_string($settings['items'] ?? null) ? $settings['items'] : '';
        $maxIterations = $this->maxIterations($settings['maxIterations'] ?? null);
        $items = $this->twig->evaluateList($expression, $context);
        $count = count($items);

        if ($count > $maxIterations) {
            throw new InvalidArgumentException(
                "Loop items ({$count}) exceed the maximum of {$maxIterations} iterations.",
            );
        }

        return [
            'items' => $items,
            'count' => $count,
        ];
    }

    private function maxIterations(mixed $value): int
    {
        $default = Settings::current()->defaultLoopMaxIterations;

        if ($value === null || is_string($value) && trim($value) === '') {
            return $default;
        }

        $parsed = FieldValueCast::positiveInt($value) ?? throw new InvalidArgumentException(
            'Max iterations must be a positive integer.',
        );

        $ceiling = max(self::MAX_ITERATIONS_CEILING, $default);

        if ($parsed > $ceiling) {
            throw new InvalidArgumentException("Max iterations cannot exceed {$ceiling}.");
        }

        return $parsed;
    }
}
