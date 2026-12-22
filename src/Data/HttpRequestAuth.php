<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use CraftCms\Cms\Support\Env;

/**
 * Builds environment-backed authentication headers for an HTTP request step.
 */
final readonly class HttpRequestAuth
{
    /**
     * @param array<string, mixed> $settings
     * @return array<string, string>
     */
    public static function headers(array $settings): array
    {
        $raw = $settings['auth'] ?? null;

        if (!is_array($raw)) {
            return [];
        }

        $type = is_string($raw['type'] ?? null) ? $raw['type'] : 'none';

        return match ($type) {
            'bearer' => self::bearer($raw),
            'apiKey' => self::apiKey($raw),
            'basic' => self::basic($raw),
            default => [],
        };
    }

    /**
     * @param array<string, mixed> $auth
     * @return array<string, string>
     */
    private static function bearer(array $auth): array
    {
        $token = trim((string) Env::parse((string) ($auth['token'] ?? '')));

        return $token !== '' ? ['Authorization' => "Bearer {$token}"] : [];
    }

    /**
     * @param array<string, mixed> $auth
     * @return array<string, string>
     */
    private static function apiKey(array $auth): array
    {
        $rawHeader = trim((string) ($auth['header'] ?? ''));
        $header = $rawHeader !== '' ? $rawHeader : 'X-API-Key';
        $value = trim((string) Env::parse((string) ($auth['value'] ?? '')));

        return $value !== '' ? [$header => $value] : [];
    }

    /**
     * @param array<string, mixed> $auth
     * @return array<string, string>
     */
    private static function basic(array $auth): array
    {
        $username = (string) Env::parse((string) ($auth['username'] ?? ''));
        $password = (string) Env::parse((string) ($auth['password'] ?? ''));

        if ($username === '' && $password === '') {
            return [];
        }

        return ['Authorization' => 'Basic ' . base64_encode("{$username}:{$password}")];
    }
}
