<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\RunContext;
use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\Twig\Attributes\AllowedInSandbox;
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
            throw new InvalidArgumentException('Expression cannot be empty.');
        }

        if (str_contains($trimmed, '{%') || str_contains($trimmed, '{{')) {
            $result = trim($this->render($trimmed, $context));

            return $result !== '' && !in_array(strtolower($result), ['0', 'false', 'no', 'off', 'null'], strict: true);
        }

        $result = $this->render("{% if ({$trimmed}) %}1{% endif %}", $context);

        return trim($result) === '1';
    }

    /**
     * Evaluates a sandboxed Twig expression or template into a list of items.
     *
     * @return list<mixed>
     */
    public function evaluateList(string $expression, RunContext $context): array
    {
        $trimmed = trim($expression);

        if ($trimmed === '') {
            throw new InvalidArgumentException('Loop items expression cannot be empty.');
        }

        if (str_contains($trimmed, '{%') || str_contains($trimmed, '{{')) {
            $rendered = html_entity_decode(trim($this->render($trimmed, $context)), ENT_QUOTES | ENT_HTML5);
            $decoded = json_decode($rendered, associative: true);

            if (!is_array($decoded)) {
                throw new InvalidArgumentException('Loop items expression must evaluate to a list.');
            }

            return array_values($decoded);
        }

        $capture = new class {
            public mixed $value = null;

            #[AllowedInSandbox]
            public function store(mixed $value): string
            {
                $this->value = $value;

                return '';
            }
        };

        $this->render("{{ _pipeline_capture.store(({$trimmed})) }}", $context->withVariables([
            '_pipeline_capture' => $capture,
        ]));

        if (!is_iterable($capture->value)) {
            throw new InvalidArgumentException('Loop items expression must evaluate to a list.');
        }

        return is_array($capture->value)
            ? array_values($capture->value)
            : iterator_to_array($capture->value, preserve_keys: false);
    }

    /**
     * Renders string values in a map recursively once against the run context.
     *
     * @param array<array-key, mixed> $values
     * @return array<array-key, mixed>
     */
    public function renderValues(array $values, RunContext $context): array
    {
        $rendered = [];

        foreach ($values as $key => $value) {
            $rendered[$key] = match (true) {
                is_string($value) => $this->render($value, $context),
                is_array($value) => $this->renderValues($value, $context),
                default => $value,
            };
        }

        return $rendered;
    }
}
