<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use CraftCms\Cms\Field\Data\MultiOptionsFieldData;
use CraftCms\Cms\Field\Data\OptionData;
use DateTimeInterface;
use JsonSerializable;
use RuntimeException;
use Stringable;

/**
 * Converts Craft field values into plain JSON- and Twig-safe PHP primitives.
 */
final class FieldValueSerializer
{
    /**
     * @param list<string> $skipHandles
     * @return array<string, mixed>
     */
    public static function customFields(Element $element, array $skipHandles = []): array
    {
        try {
            $fields = $element->getFieldLayout()?->getCustomFields() ?? [];
        } catch (RuntimeException) {
            return [];
        }

        $values = [];

        foreach ($fields as $field) {
            $handle = (string) $field->handle;

            if ($handle === '' || in_array($handle, $skipHandles, strict: true)) {
                continue;
            }

            $values[$handle] = self::serialize($element->getFieldValue($handle));
        }

        return $values;
    }

    public static function serialize(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if (is_array($value)) {
            return array_map(self::serialize(...), $value);
        }

        return is_object($value) ? self::serializeObject($value) : null;
    }

    private static function serializeObject(object $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }

        if ($value instanceof ElementQueryInterface) {
            return array_values(array_map(intval(...), $value->ids()));
        }

        if ($value instanceof OptionData) {
            return $value->value;
        }

        return self::serializeComplex($value);
    }

    private static function serializeComplex(object $value): mixed
    {
        if ($value instanceof MultiOptionsFieldData) {
            return array_values(array_map(
                static fn(OptionData $item): ?string => $item->value,
                $value->getArrayCopy(),
            ));
        }

        if ($value instanceof JsonSerializable) {
            return self::serialize($value->jsonSerialize());
        }

        return $value instanceof Stringable ? (string) $value : null;
    }
}
