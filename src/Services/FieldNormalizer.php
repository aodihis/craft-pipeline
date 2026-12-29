<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\FieldValueCast;
use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Field\Contracts\FieldInterface;
use CraftCms\Cms\Field\Matrix;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Normalizes rendered pipeline values to match Craft field input formats.
 */
#[Singleton]
final class FieldNormalizer
{
    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public function forEntry(Entry $entry, array $values): array
    {
        return $this->forElement($entry, $values);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public function forElement(Element $element, array $values): array
    {
        return $this->normalizeMap($this->customFields($element), $values);
    }

    /**
     * @return list<FieldInterface>
     */
    private function customFields(Element|EntryType $owner): array
    {
        try {
            return $owner->getFieldLayout()?->getCustomFields() ?? [];
        } catch (RuntimeException) {
            return [];
        }
    }

    /**
     * @param list<FieldInterface> $fields
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function normalizeMap(array $fields, array $values): array
    {
        $byHandle = Collection::make($fields)->keyBy('handle')->all();
        $normalized = [];

        foreach ($values as $handle => $value) {
            $field = $byHandle[$handle] ?? null;
            $normalized[$handle] = $field instanceof FieldInterface ? $this->normalizeField($field, $value) : $value;
        }

        return $normalized;
    }

    private function normalizeField(FieldInterface $field, mixed $value): mixed
    {
        return $field instanceof Matrix
            ? $this->toMatrixBlocks($field, $value)
            : FieldValueCast::forField($field, $value);
    }

    /**
     * @return array<string, mixed>
     */
    private function toMatrixBlocks(Matrix $field, mixed $value): array
    {
        $items = is_string($value) ? json_decode(trim($value), associative: true) : $value;

        if (!is_array($items)) {
            return [];
        }

        $typesByHandle = Collection::make($field->getEntryTypes())->keyBy('handle')->all();
        $index = 1;

        return Collection::make($items)
            ->filter(static fn(mixed $block): bool => is_array($block))
            ->mapWithKeys(function (array $block, int|string $key) use (&$index, $typesByHandle): array {
                $blockKey = is_int($key) ? "new{$index}" : $key;
                $index++;

                return [$blockKey => $this->normalizeBlock($block, $typesByHandle)];
            })
            ->all();
    }

    /**
     * @param array<string, mixed> $block
     * @param array<string, EntryType> $typesByHandle
     * @return array<string, mixed>
     */
    private function normalizeBlock(array $block, array $typesByHandle): array
    {
        $typeHandle = is_string($block['type'] ?? null) ? $block['type'] : '';
        $entryType = $typesByHandle[$typeHandle] ?? null;

        if ($entryType === null || !is_array($block['fields'] ?? null)) {
            return $block;
        }

        $block['fields'] = $this->normalizeMap($this->customFields($entryType), $block['fields']);

        return $block;
    }
}
