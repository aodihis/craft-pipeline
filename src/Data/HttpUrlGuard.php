<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Support\Env;
use InvalidArgumentException;

/**
 * Resolves HTTP URLs without env/Twig cross-evaluation and blocks private hosts by default.
 */
final class HttpUrlGuard
{
    private const string ENV_TOKEN_PATTERN = '/\$\{[A-Za-z_][A-Za-z0-9_]*\}|\$[A-Za-z_][A-Za-z0-9_]*/';

    private const array BLOCKED_HOSTS = [
        'localhost',
        'metadata.google.internal',
        'metadata.goog',
        '0.0.0.0',
        '::',
    ];

    /** @return array{0: string, 1: string} */
    public static function resolve(mixed $value, RunContext $context, Twig $twig): array
    {
        $raw = is_string($value) ? $value : '';
        $resolvedEnv = [];
        $symbolicEnv = [];

        $tokenized =
            preg_replace_callback(
                self::ENV_TOKEN_PATTERN,
                static function (array $matches) use (&$resolvedEnv, &$symbolicEnv): string {
                    $token = $matches[0];
                    $placeholder = '__PIPE_ENV_' . count($resolvedEnv) . '__';
                    $resolvedEnv[$placeholder] = (string) Env::parse($token);
                    $symbolicEnv[$placeholder] = $token;

                    return $placeholder;
                },
                $raw,
            ) ?? $raw;

        $rendered = trim($twig->render($tokenized, $context));
        $url = strtr($rendered, $resolvedEnv);
        $safeUrl = strtr($rendered, $symbolicEnv);

        self::assertAllowedUrl($url);

        return [$url, $safeUrl];
    }

    public static function assertAllowedUrl(string $url): void
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (filter_var($url, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], strict: true)) {
            throw new InvalidArgumentException('HTTP request URL must be a valid http or https URL.');
        }

        self::assertAllowedHost($url);
    }

    private static function assertAllowedHost(string $url): void
    {
        if (Settings::current()->allowPrivateUrls) {
            return;
        }

        $normalized = strtolower(trim((string) parse_url($url, PHP_URL_HOST), characters: '[]'));

        if (
            $normalized === ''
            || in_array($normalized, self::BLOCKED_HOSTS, strict: true)
            || str_ends_with($normalized, '.localhost')
        ) {
            throw new InvalidArgumentException('HTTP request URL cannot target a private or reserved host.');
        }

        $ips = self::resolveHostIps($normalized);

        foreach ($ips as $ip) {
            $candidate = str_starts_with($ip, '::ffff:') ? substr($ip, offset: 7) : $ip;

            if (
                filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
                === false
            ) {
                throw new InvalidArgumentException('HTTP request URL cannot target a private or reserved host.');
            }
        }
    }

    /** @return list<string> */
    private static function resolveHostIps(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $resolved = gethostbynamel($host);

        return is_array($resolved) ? $resolved : [];
    }
}
