<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\Twig;
use JsonException;
use RuntimeException;

/**
 * Builds a text or JSON value with sandboxed Twig for later steps.
 */
final class TransformStep extends BaseStep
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
        $rendered = $this->twig->render($template, $context);

        if (($settings['outputFormat'] ?? null) === 'json') {
            return ['value' => $this->decodeJson($rendered)];
        }

        return ['value' => $rendered];
    }

    private function decodeJson(string $rendered): mixed
    {
        try {
            return json_decode(trim($rendered), associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(
                'Transform output is not valid JSON: ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }
}
