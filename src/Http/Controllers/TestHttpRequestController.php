<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Steps\HttpRequestStep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Runs a single test HTTP request from the editor and infers a JSON response schema.
 */
final class TestHttpRequestController
{
    private const int MAX_SCHEMA_DEPTH = 6;

    public function __construct(
        private readonly HttpRequestStep $step,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'method' => ['nullable', 'string'],
            'url' => ['required', 'string'],
            'headers' => ['nullable', 'array'],
            'auth' => ['nullable', 'array'],
            'body' => ['nullable'],
            'sampleData' => ['nullable', 'array'],
        ]);

        /** @var array<string, mixed> $sampleData */
        $sampleData = is_array($validated['sampleData'] ?? null) ? $validated['sampleData'] : [];
        $context = new RunContext(TriggerType::Manual, triggeredAt: now())->withVariables($sampleData);

        try {
            $result = $this->step->run($context, $validated);
        } catch (Throwable $exception) {
            return new JsonResponse([
                'ok' => false,
                'error' => $exception->getMessage(),
            ], status: 422);
        }

        $body = $result['body'] ?? null;

        return new JsonResponse([
            'ok' => true,
            'status' => $result['status'] ?? null,
            'body' => $body,
            'schema' => is_array($body) ? $this->inferSchema($body, depth: 0) : null,
        ]);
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
