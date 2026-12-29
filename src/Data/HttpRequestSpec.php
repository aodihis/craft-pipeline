<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Support\Env;
use InvalidArgumentException;

/**
 * Validated HTTP method, URL and environment-backed headers.
 */
final readonly class HttpRequestSpec
{
    private const array ALLOWED_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    private const string HEADER_NAME_PATTERN = '/^[!#$%&\'*+\-.^_`|~0-9A-Za-z]+$/';

    /**
     * @param array<string, string> $headers
     * @param list<string> $authHeaderNames
     */
    private function __construct(
        public string $method,
        public string $url,
        public string $safeUrl,
        public array $headers,
        public array $authHeaderNames,
    ) {}

    /** @param array<string, mixed> $settings */
    public static function fromSettings(array $settings, RunContext $context, Twig $twig): self
    {
        $authHeaders = HttpRequestAuth::headers($settings);
        $headers = self::mergeHeaders($authHeaders, self::resolveHeaders($settings['headers'] ?? null));

        [$url, $safeUrl] = HttpUrlGuard::resolve($settings['url'] ?? null, $context, $twig);

        return new self(
            method: self::resolveMethod($settings['method'] ?? 'GET'),
            url: $url,
            safeUrl: $safeUrl,
            headers: $headers,
            authHeaderNames: array_map(strtolower(...), array_keys($authHeaders)),
        );
    }

    private static function resolveMethod(mixed $value): string
    {
        $raw = is_string($value) ? trim($value) : '';
        $method = strtoupper($raw !== '' ? $raw : 'GET');

        if (!in_array($method, self::ALLOWED_METHODS, strict: true)) {
            throw new InvalidArgumentException("Unsupported HTTP method: {$method}.");
        }

        return $method;
    }

    /**
     * @param array<string, string> $authHeaders
     * @param array<string, string> $customHeaders
     * @return array<string, string>
     */
    private static function mergeHeaders(array $authHeaders, array $customHeaders): array
    {
        $byLower = [];

        foreach ([...self::entries($authHeaders), ...self::entries($customHeaders)] as [$name, $value]) {
            if (preg_match(self::HEADER_NAME_PATTERN, $name) !== 1 || preg_match('/[\r\n\0]/', $value) === 1) {
                throw new InvalidArgumentException("Invalid HTTP header: {$name}.");
            }

            $byLower[strtolower($name)] = [$name, $value];
        }

        return array_column($byLower, column_key: 1, index_key: 0);
    }

    /**
     * @param array<string, string> $headers
     * @return list<array{0: string, 1: string}>
     */
    private static function entries(array $headers): array
    {
        return array_map(
            static fn(string $name, string $value): array => [$name, $value],
            array_keys($headers),
            $headers,
        );
    }

    /** @return array<string, string> */
    private static function resolveHeaders(mixed $raw): array
    {
        $headers = [];

        foreach (is_array($raw) ? $raw : [] as $key => $entry) {
            [$name, $value] = is_array($entry)
                ? [trim((string) ($entry['name'] ?? '')), (string) ($entry['value'] ?? '')]
                : [trim((string) $key), (string) $entry];

            if ($name !== '') {
                $headers[$name] = (string) Env::parse($value);
            }
        }

        return $headers;
    }
}
