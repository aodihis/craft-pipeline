<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Models\Settings;
use CraftCms\Cms\Asset\Elements\Asset;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Uri\Rfc3986\Uri;

/**
 * Sends outbound HTTP requests with hop-by-hop SSRF-checked redirects and header flattening.
 */
final class HttpClient
{
    public const int MAX_REDIRECTS = 5;

    private const array REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    private const array SENSITIVE_HEADERS = ['authorization', 'cookie', 'proxy-authorization'];

    /** @param array<string, mixed>|string|null $body */
    public static function send(
        HttpRequestSpec $spec,
        array|string|null $body,
        ?Asset $file = null,
        string $fileField = 'file',
        int $maxRedirects = 0,
    ): Response {
        $method = $spec->method;
        $url = $spec->url;
        $headers = $spec->headers;
        $options = HttpRequestOptions::build($body, $file, $fileField);
        $redirects = 0;

        while (true) {
            $response = self::sendOnce($method, $url, $headers, $options);
            $nextUrl = self::redirectTarget($response, $url, $maxRedirects);

            if ($nextUrl === null) {
                return $response;
            }

            if ($redirects >= $maxRedirects) {
                throw new RuntimeException("HTTP request exceeded maximum redirects ({$maxRedirects}).");
            }

            HttpUrlGuard::assertAllowedUrl($nextUrl);

            if (self::originKey($url) !== self::originKey($nextUrl)) {
                $headers = self::stripSensitiveHeaders($headers, $spec->authHeaderNames);
            }

            if (self::downgradesToGet($response->status(), $method)) {
                $method = 'GET';
                $options = [];
            }

            $url = $nextUrl;
            $redirects++;
        }
    }

    /** @return array<string, string> */
    public static function flattenHeaders(Response $response): array
    {
        $flattened = [];

        foreach ($response->headers() as $name => $values) {
            $flattened[strtolower((string) $name)] = implode(', ', array_map(strval(...), $values));
        }

        return $flattened;
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $options
     */
    private static function sendOnce(string $method, string $url, array $headers, array $options): Response
    {
        $timeout = Settings::current()->httpTimeoutSeconds;

        $pending = Http::timeout($timeout)
            ->connectTimeout(min(10, $timeout))
            ->withoutRedirecting()
            ->withHeaders($headers);

        if (array_key_exists('multipart', $options)) {
            $pending = $pending->asMultipart();
        }

        return $pending->send($method, $url, $options);
    }

    private static function redirectTarget(Response $response, string $currentUrl, int $maxRedirects): ?string
    {
        if ($maxRedirects <= 0 || !in_array($response->status(), self::REDIRECT_STATUSES, strict: true)) {
            return null;
        }

        $location = trim($response->header('Location'));

        return $location !== ''
            ? new Uri($currentUrl)
                ->resolve($location)
                ->toString()
            : null;
    }

    private static function originKey(string $url): string
    {
        $uri = new Uri($url);
        $scheme = strtolower((string) $uri->getScheme());
        $port = $uri->getPort() ?? ($scheme === 'https' ? 443 : 80);

        return $scheme . '://' . strtolower((string) $uri->getHost()) . ':' . $port;
    }

    /**
     * @param array<string, string> $headers
     * @param list<string> $authHeaderNames
     * @return array<string, string>
     */
    private static function stripSensitiveHeaders(array $headers, array $authHeaderNames): array
    {
        $blocked = [...self::SENSITIVE_HEADERS, ...$authHeaderNames];

        return array_filter(
            $headers,
            static fn(string $name): bool => !in_array(strtolower($name), $blocked, strict: true),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private static function downgradesToGet(int $status, string $method): bool
    {
        return $status === 303 || $method === 'POST' && in_array($status, [301, 302], strict: true);
    }
}
