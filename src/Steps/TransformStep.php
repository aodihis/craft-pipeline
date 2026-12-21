<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\Twig;

/**
 * Builds a value with sandboxed Twig for later steps.
 */
final class TransformStep implements Step
{
    public function __construct(
        private readonly Twig $twig,
    ) {}

    public static function type(): string
    {
        return 'transform';
    }

    public static function label(): string
    {
        return 'Transform';
    }

    public function run(RunContext $context, array $settings): array
    {
        $template = is_string($settings['value'] ?? null) ? $settings['value'] : '';

        return ['value' => $this->twig->render($template, $context)];
    }
}
