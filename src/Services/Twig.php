<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\RunContext;
use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Container\Attributes\Singleton;
use InvalidArgumentException;

/**
 * Renders pipeline Twig strings and expressions inside Craft's sandbox.
 */
#[Singleton]
final class Twig
{
    public function render(string $template, RunContext $context): string
    {
        return Template::renderSandboxedString($template, $context->templateVariables(), TemplateMode::Site, false);
    }

    public function evaluate(string $expression, RunContext $context): bool
    {
        $trimmed = trim($expression);

        if ($trimmed === '') {
            throw new InvalidArgumentException('Condition expression cannot be empty.');
        }

        $result = $this->render("{% if ({$trimmed}) %}1{% endif %}", $context);

        return trim($result) === '1';
    }

    /**
     * Renders string values in a map once against the run context.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public function renderValues(array $values, RunContext $context): array
    {
        $rendered = [];

        foreach ($values as $key => $value) {
            $rendered[$key] = is_string($value) ? $this->render($value, $context) : $value;
        }

        return $rendered;
    }
}
