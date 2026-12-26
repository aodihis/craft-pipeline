<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use CraftCms\Cms\Field\BaseRelationField;
use CraftCms\Cms\Field\Checkboxes;
use CraftCms\Cms\Field\Contracts\FieldInterface;
use CraftCms\Cms\Field\Lightswitch;
use CraftCms\Cms\Field\MultiSelect;

/**
 * Coerces rendered pipeline values into primitive lists or booleans for Craft fields.
 */
final class FieldValueCast
{
    public static function forField(FieldInterface $field, mixed $value): mixed
    {
        return match (true) {
            $field instanceof BaseRelationField => self::toIds($value),
            $field instanceof Lightswitch => self::toBool($value),
            $field instanceof Checkboxes, $field instanceof MultiSelect => self::toStringList($value),
            default => $value,
        };
    }

    public static function positiveInt(mixed $value): ?int
    {
        $parsed = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT);

        return is_int($parsed) && $parsed > 0 ? $parsed : null;
    }

    public static function nonNegativeInt(mixed $value): ?int
    {
        $parsed = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT);

        return is_int($parsed) && $parsed >= 0 ? $parsed : null;
    }

    /**
     * @return list<int>
     */
    public static function toIds(mixed $value): array
    {
        $ids = [];

        foreach (self::unpackList($value) as $item) {
            $parsed = self::positiveInt($item);

            if ($parsed !== null) {
                $ids[] = $parsed;
            }
        }

        return $ids;
    }

    private static function toBool(mixed $value): bool
    {
        return match (true) {
            is_bool($value) => $value,
            is_array($value) => $value !== [],
            !is_scalar($value) => false,
            default => !in_array(
                strtolower(trim((string) $value)),
                ['', '0', 'false', 'no', 'off', 'null'],
                strict: true,
            ),
        };
    }

    /**
     * @return list<string>
     */
    private static function toStringList(mixed $value): array
    {
        $scalars = array_filter(self::unpackList($value), is_scalar(...));
        $trimmed = array_map(static fn(mixed $item): string => trim((string) $item), $scalars);

        return array_values(array_filter($trimmed, static fn(string $item): bool => $item !== ''));
    }

    /**
     * @return list<mixed>
     */
    private static function unpackList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }

        if (!is_string($value)) {
            return $value === null ? [] : [$value];
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return [];
        }

        $decoded = str_starts_with($trimmed, '[') ? json_decode($trimmed, associative: true) : null;

        return is_array($decoded) ? array_values($decoded) : array_map(trim(...), explode(',', $trimmed));
    }
}
