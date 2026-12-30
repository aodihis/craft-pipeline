<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Models\Pipeline;
use InvalidArgumentException;

/**
 * Resolves portable pipeline references by UID with name fallback on import.
 */
final class PipelineRef
{
    public static function isTwig(mixed $value): bool
    {
        return is_string($value) && (str_contains($value, '{{') || str_contains($value, '{%'));
    }

    public static function toUid(mixed $value): mixed
    {
        if (self::isTwig($value)) {
            return $value;
        }

        $pipeline = self::find($value);

        return $pipeline !== null ? (string) $pipeline->uid : $value;
    }

    public static function toIdOrTwig(mixed $value): int|string
    {
        if (self::isTwig($value)) {
            return (string) $value;
        }

        $pipeline = self::find($value);

        if ($pipeline instanceof Pipeline) {
            return (int) $pipeline->id;
        }

        $label = is_scalar($value) ? (string) $value : 'invalid';

        throw new InvalidArgumentException("Unknown pipeline reference: \"{$label}\".");
    }

    private static function find(mixed $value): ?Pipeline
    {
        $id = FieldValueCast::positiveInt($value);

        if ($id !== null) {
            return Pipeline::query()->find($id);
        }

        $key = is_string($value) ? trim($value) : '';

        if ($key === '') {
            return null;
        }

        return Pipeline::query()->where('uid', $key)->first() ?? Pipeline::query()->where('name', $key)->first();
    }
}
