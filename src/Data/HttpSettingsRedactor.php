<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Steps\HttpRequestStep;

/**
 * Redacts literal auth and header secrets before storing HTTP step inputs in run logs.
 */
final class HttpSettingsRedactor
{
    private const string SAFE_ENV_VALUE_PATTERN = '/^(?:Bearer\s+)?(?:\$[A-Za-z_][A-Za-z0-9_]*|\$\{[A-Za-z_][A-Za-z0-9_]*\})$/i';

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function forStep(string $type, array $input): array
    {
        if ($type !== HttpRequestStep::type()) {
            return $input;
        }

        if (is_array($input['auth'] ?? null)) {
            $input['auth'] = self::redactAuth($input['auth']);
        }

        if (is_array($input['headers'] ?? null)) {
            $input['headers'] = array_map(self::redactHeader(...), $input['headers']);
        }

        return $input;
    }

    /**
     * @param array<string, mixed> $auth
     * @return array<string, mixed>
     */
    private static function redactAuth(array $auth): array
    {
        foreach (['token', 'value', 'password'] as $key) {
            if (!is_string($auth[$key] ?? null)) {
                continue;
            }

            $auth[$key] = self::redactValue($auth[$key]);
        }

        return $auth;
    }

    private static function redactHeader(mixed $entry): mixed
    {
        if (is_array($entry) && is_string($entry['value'] ?? null)) {
            return [...$entry, 'value' => self::redactValue($entry['value'])];
        }

        return is_string($entry) ? self::redactValue($entry) : $entry;
    }

    private static function redactValue(string $value): string
    {
        $trimmed = trim($value);

        return $trimmed === '' || preg_match(self::SAFE_ENV_VALUE_PATTERN, $trimmed) === 1 ? $value : '[redacted]';
    }
}
