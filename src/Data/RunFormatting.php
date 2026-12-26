<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Models\Run;

/**
 * Formats run durations and step JSON payloads for control panel display.
 */
final class RunFormatting
{
    private const int MAX_EXPAND_DEPTH = 6;

    private const int MAX_DISPLAY_BYTES = 524_288;

    public static function duration(Run $run): ?string
    {
        if ($run->startedAt === null || $run->finishedAt === null) {
            return null;
        }

        $ms = (int) max(0, round($run->startedAt->diffInMilliseconds($run->finishedAt)));

        if ($ms < 1000) {
            return $ms . ' ms';
        }

        return number_format($ms / 1000, decimals: 2) . ' s';
    }

    /**
     * Pretty-prints step input or output, expanding nested JSON-encoded object/array strings.
     */
    public static function json(mixed $value): string
    {
        $normalized = self::expandJsonStrings($value, depth: 0);

        $encoded = (string) json_encode(
            $normalized,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        if (strlen($encoded) > self::MAX_DISPLAY_BYTES) {
            return substr($encoded, offset: 0, length: self::MAX_DISPLAY_BYTES) . "\n… (truncated)";
        }

        return $encoded;
    }

    private static function expandJsonStrings(mixed $value, int $depth): mixed
    {
        if ($depth >= self::MAX_EXPAND_DEPTH) {
            return $value;
        }

        if (is_array($value)) {
            return array_map(static fn(mixed $item): mixed => self::expandJsonStrings($item, $depth + 1), $value);
        }

        if (!is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || $trimmed[0] !== '{' && $trimmed[0] !== '[') {
            return $value;
        }

        $decoded = json_decode($trimmed, associative: true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return $value;
        }

        return self::expandJsonStrings($decoded, $depth + 1);
    }
}
