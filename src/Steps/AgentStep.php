<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\AgentAttachments;
use aodihis\craftpipeline\Data\AgentSchema;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\AiOptions;
use aodihis\craftpipeline\Services\Twig;
use InvalidArgumentException;
use JsonException;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Laravel\Ai\StructuredAnonymousAgent;
use RuntimeException;

/**
 * Prompts an AI model through laravel/ai and validates any structured output.
 */
final class AgentStep extends BaseStep
{
    private const string JSON_INSTRUCTION = 'Respond with valid JSON only. Do not include markdown fences or extra commentary.';

    public function __construct(
        private readonly Twig $twig,
        private readonly AiOptions $aiOptions,
    ) {}

    public static function type(): string
    {
        return 'agent';
    }

    public static function label(): string
    {
        return 'AI text';
    }

    public function run(RunContext $context, array $settings): array
    {
        $prompt = trim($this->renderTemplate($settings['prompt'] ?? null, $context));

        if ($prompt === '') {
            throw new InvalidArgumentException('Agent prompt cannot be empty.');
        }

        $instructions = $this->renderTemplate($settings['instructions'] ?? null, $context);
        $attachments = AgentAttachments::resolve($settings, $context, $this->twig);

        if ($context->skipAi) {
            return [
                'dryRun' => true,
                'skippedAi' => true,
                'prompt' => $prompt,
                'instructions' => $instructions,
                'attachments' => count($attachments),
                'text' => '',
            ];
        }

        $schema = AgentSchema::parse($settings['schema'] ?? null);
        $jsonMode = ($settings['outputFormat'] ?? null) === 'json';

        [$provider, $model] = $this->aiOptions->resolve($settings['provider'] ?? null, $settings['model'] ?? null);

        if (!$schema->isEmpty()) {
            $agent = new StructuredAnonymousAgent($instructions, [], [], $schema->toJsonSchema(...));
            $response = $agent->prompt($prompt, attachments: $attachments, provider: $provider, model: $model);
            $context->recordTokens($response->usage->totalTokens());

            if (!$response instanceof StructuredAgentResponse) {
                throw new RuntimeException('Agent did not return structured output.');
            }

            return ['text' => $response->text, ...$schema->validate($response->structured)];
        }

        $effective = $jsonMode ? trim($instructions . "\n\n" . self::JSON_INSTRUCTION) : $instructions;

        $response = new AnonymousAgent($effective, [], [])->prompt(
            $prompt,
            attachments: $attachments,
            provider: $provider,
            model: $model,
        );

        $context->recordTokens($response->usage->totalTokens());

        return (
            $jsonMode
                ? ['text' => $response->text, 'json' => $this->decodeJson($response->text)]
                : ['text' => $response->text]
        );
    }

    private function renderTemplate(mixed $template, RunContext $context): string
    {
        return is_string($template) ? $this->twig->render($template, $context) : '';
    }

    private function decodeJson(string $text): mixed
    {
        $trimmed = trim($text);
        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/i', replacement: '', subject: $trimmed) ?? $trimmed;

        try {
            return json_decode($clean, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(
                'Agent did not return valid JSON: ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }
}
