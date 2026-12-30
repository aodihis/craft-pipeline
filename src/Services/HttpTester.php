<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Steps\HttpRequestStep;
use Illuminate\Container\Attributes\Scoped;

/**
 * Executes a single editor test HTTP request and infers a JSON response schema.
 */
#[Scoped]
final class HttpTester
{
    private const int MAX_SCHEMA_DEPTH = 6;

    public function __construct(
        private readonly HttpRequestStep $step,
    ) {}

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $sampleData
     * @return array{status: mixed, body: mixed, schema: array<string, mixed>|null}
     */
    public function test(array $settings, array $sampleData = []): array
    {
        $context = new RunContext(TriggerType::Manual, triggeredAt: now());
        $context->overrides = $sampleData;
        $result = $this->step->run($context, $settings);
        $body = $result['body'] ?? null;

        return [
            'status' => $result['status'] ?? null,
            'body' => $body,
            'schema' => is_array($body) ? $this->inferSchema($body, depth: 0) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function inferSchema(mixed $value, int $depth): array
    {
        if (is_array($value)) {
            return $this->inferArraySchema($value, $depth);
        }

        return [
            'type' => match (true) {
                is_bool($value) => 'boolean',
                is_int($value) => 'integer',
                is_float($value) => 'number',
                default => 'string',
            },
        ];
    }

    /**
     * @param array<mixed> $value
     * @return array<string, mixed>
     */
    private function inferArraySchema(array $value, int $depth): array
    {
        if (array_is_list($value)) {
            if ($value === [] || $depth >= self::MAX_SCHEMA_DEPTH) {
                return ['type' => 'array'];
            }

            return [
                'type' => 'array',
                'items' => $this->inferSchema($value[0], $depth + 1),
            ];
        }

        if ($depth >= self::MAX_SCHEMA_DEPTH) {
            return ['type' => 'object'];
        }

        $properties = [];

        foreach ($value as $key => $item) {
            $properties[(string) $key] = $this->inferSchema($item, $depth + 1);
        }

        return [
            'type' => 'object',
            'properties' => $properties,
        ];
    }
}
