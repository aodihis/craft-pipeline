<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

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
