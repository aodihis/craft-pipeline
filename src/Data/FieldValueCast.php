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
        if (is_bool($value)) {
            return null;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($parsed) && $parsed > 0 ? $parsed : null;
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
        if (is_bool($value)) {
            return $value;
        }

        $text = strtolower(trim((string) $value));

        return $text !== '' && !in_array($text, ['0', 'false', 'no', 'off', 'null'], strict: true);
    }

    /**
     * @return list<string>
     */
    private static function toStringList(mixed $value): array
    {
        $list = [];

        foreach (self::unpackList($value) as $item) {
            $text = trim((string) $item);

            if ($text !== '') {
                $list[] = $text;
            }
        }

        return $list;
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

        if (str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, associative: true);

            if (is_array($decoded)) {
                return array_values($decoded);
            }
        }

        return array_map(trim(...), explode(',', $trimmed));
    }
}
