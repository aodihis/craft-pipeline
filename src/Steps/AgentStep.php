<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\AgentSchema;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\Twig;
use InvalidArgumentException;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Laravel\Ai\StructuredAnonymousAgent;
use RuntimeException;

/**
 * Prompts an AI model through laravel/ai and validates any structured output.
 */
final class AgentStep implements Step
{
    public function __construct(
        private readonly Twig $twig,
    ) {}

    public static function type(): string
    {
        return 'agent';
    }

    public static function label(): string
    {
        return 'Agent';
    }

    public function run(RunContext $context, array $settings): array
    {
        $prompt = $this->renderPrompt($settings['prompt'] ?? null, $context);
        $instructions = $this->renderInstructions($settings['instructions'] ?? null, $context);
        $provider = $this->optionalString($settings['provider'] ?? null);
        $model = $this->optionalString($settings['model'] ?? null);
        $schema = AgentSchema::parse($settings['schema'] ?? null);

        $agent = $schema->isEmpty()
            ? new AnonymousAgent($instructions, [], [])
            : new StructuredAnonymousAgent($instructions, [], [], $schema->toJsonSchema(...));

        $response = $agent->prompt($prompt, provider: $provider, model: $model);
        $context->recordTokens($response->usage->totalTokens());

        if ($schema->isEmpty()) {
            return ['text' => $response->text];
        }

        if (!$response instanceof StructuredAgentResponse) {
            throw new RuntimeException('Agent did not return structured output.');
        }

        return ['text' => $response->text, ...$schema->validate($response->structured)];
    }

    private function renderPrompt(mixed $template, RunContext $context): string
    {
        if (!is_string($template) || trim($template) === '') {
            throw new InvalidArgumentException('Agent prompt cannot be empty.');
        }

        $rendered = trim($this->twig->render($template, $context));

        if ($rendered === '') {
            throw new InvalidArgumentException('Agent prompt cannot be empty.');
        }

        return $rendered;
    }

    private function renderInstructions(mixed $template, RunContext $context): string
    {
        return is_string($template) && $template !== '' ? $this->twig->render($template, $context) : '';
    }

    private function optionalString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
