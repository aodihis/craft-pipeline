<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Shared base definition for pipeline triggers and steps.
 */
abstract readonly class NodeDefinition
{
    public const string HANDLE_PATTERN = '/^[A-Za-z_]\w*$/';

    /** @var list<string> */
    public const array RESERVED_HANDLES = ['loop', 'true', 'false', 'null'];

    /** @param array<string, mixed> $settings */
    public function __construct(
        public string $handle,
        public string $type,
        public array $settings = [],
    ) {}

    public static function validateHandle(string $handle, string $kind = 'node'): void
    {
        if (preg_match(self::HANDLE_PATTERN, $handle) !== 1) {
            throw new InvalidArgumentException("Invalid {$kind} handle: {$handle}.");
        }

        if (in_array(strtolower($handle), self::RESERVED_HANDLES, strict: true)) {
            throw new InvalidArgumentException("Reserved {$kind} handle: {$handle}.");
        }
    }

    public static function handleFor(string $type): string
    {
        $snake = Str::snake($type);
        $clean = trim((string) preg_replace('/[^A-Za-z0-9_]+/', replacement: '_', subject: $snake), characters: '_');

        if ($clean === '' || preg_match('/^[0-9]/', $clean) === 1) {
            return 'trigger' . ($clean !== '' ? '_' . $clean : '');
        }

        $lower = strtolower($clean);

        if (in_array($lower, self::RESERVED_HANDLES, strict: true)) {
            return $lower . '_trigger';
        }

        return $lower;
    }

    /** @param list<string> $used */
    public static function uniqueHandle(string $base, array $used): string
    {
        $candidate = $base;
        $suffix = 2;

        while (in_array($candidate, $used, strict: true)) {
            $candidate = "{$base}_{$suffix}";
            $suffix++;
        }

        return $candidate;
    }
}
