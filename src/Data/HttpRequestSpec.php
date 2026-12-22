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

    /** @param array<string, string> $headers */
    private function __construct(
        public string $method,
        public string $url,
        public array $headers,
    ) {}

    /** @param array<string, mixed> $settings */
    public static function fromSettings(array $settings, RunContext $context, Twig $twig): self
    {
        $headers = [
            ...HttpRequestAuth::headers($settings),
            ...self::resolveHeaders($settings['headers'] ?? null),
        ];

        return new self(
            method: self::resolveMethod($settings['method'] ?? 'GET'),
            url: self::resolveUrl($settings['url'] ?? null, $context, $twig),
            headers: $headers,
        );
    }

    private static function resolveMethod(mixed $value): string
    {
        $raw = is_string($value) ? trim($value) : '';
        $method = $raw !== '' ? strtoupper($raw) : 'GET';

        if (!in_array($method, self::ALLOWED_METHODS, strict: true)) {
            throw new InvalidArgumentException("Unsupported HTTP method: {$method}.");
        }

        return $method;
    }

    private static function resolveUrl(mixed $value, RunContext $context, Twig $twig): string
    {
        $expanded = is_string($value) ? (string) Env::parse($value) : '';
        $url = trim($twig->render($expanded, $context));
        $scheme = parse_url($url, PHP_URL_SCHEME);

        if (filter_var($url, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], strict: true)) {
            throw new InvalidArgumentException('HTTP request URL must be a valid http or https URL.');
        }

        return $url;
    }

    /** @return array<string, string> */
    private static function resolveHeaders(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $headers = [];

        foreach ($raw as $key => $entry) {
            [$name, $value] = self::parseHeader($key, $entry);

            if ($name === '') {
                continue;
            }

            $headers[$name] = (string) Env::parse($value);
        }

        return $headers;
    }

    /** @return array{string, string} */
    private static function parseHeader(int|string $key, mixed $entry): array
    {
        if (is_array($entry)) {
            return [trim((string) ($entry['name'] ?? '')), (string) ($entry['value'] ?? '')];
        }

        return [trim((string) $key), (string) $entry];
    }
}
