<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Services\HttpTester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Runs a single test HTTP request from the editor and returns the inferred schema.
 */
final class TestHttpRequestController
{
    public function __construct(
        private readonly HttpTester $tester,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'method' => ['nullable', 'string'],
            'url' => ['required', 'string'],
            'headers' => ['nullable', 'array'],
            'auth' => ['nullable', 'array'],
            'body' => ['nullable'],
            'fileAssetId' => ['nullable'],
            'fileField' => ['nullable', 'string'],
            'followRedirects' => ['nullable', 'boolean'],
            'failOnError' => ['nullable', 'boolean'],
            'sampleData' => ['nullable', 'array'],
        ]);

        /** @var array<string, mixed> $sampleData */
        $sampleData = is_array($validated['sampleData'] ?? null) ? $validated['sampleData'] : [];

        try {
            $result = $this->tester->test($validated, $sampleData);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return new JsonResponse([
                'ok' => false,
                'error' => $exception->getMessage(),
            ], status: 422);
        } catch (Throwable) {
            return new JsonResponse([
                'ok' => false,
                'error' => 'HTTP test request failed.',
            ], status: 422);
        }

        return new JsonResponse([
            'ok' => true,
            'status' => $result['status'],
            'body' => $result['body'],
            'schema' => $result['schema'],
        ]);
    }
}
