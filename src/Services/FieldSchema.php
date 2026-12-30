<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\FieldKind;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Field\BaseOptionsField;
use CraftCms\Cms\Field\Contracts\FieldInterface;
use CraftCms\Cms\Field\Matrix;
use CraftCms\Cms\Field\Table;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Describes Craft custom fields as lightweight metadata for the pipeline editor.
 */
#[Singleton]
final class FieldSchema
{
    /**
     * @return list<array<string, mixed>>
     */
    public function forEntryType(EntryType $entryType, int $depth = 0): array
    {
        try {
            $customFields = $entryType->getFieldLayout()->getCustomFields();
        } catch (RuntimeException) {
            return [];
        }

        return $this->describeFields($customFields, $depth);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forUser(): array
    {
        try {
            $customFields = Fields::getLayoutByType(User::class)->getCustomFields();
        } catch (RuntimeException) {
            return [];
        }

        return $this->describeFields($customFields, depth: 0);
    }

    /**
     * @param list<FieldInterface> $customFields
     * @return list<array<string, mixed>>
     */
    private function describeFields(array $customFields, int $depth): array
    {
        return Collection::make($customFields)
            ->filter(static fn(FieldInterface $field): bool => (string) $field->handle !== '')
            ->map(fn(FieldInterface $field): array => $this->describe($field, $depth))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function describe(FieldInterface $field, int $depth = 0): array
    {
        $meta = [
            'handle' => (string) $field->handle,
            'name' => $field->name ?? (string) $field->handle,
            'type' => $field::displayName(),
            'kind' => FieldKind::of($field),
        ];

        $relationType = FieldKind::relationType($field);

        if ($relationType !== null) {
            $meta['relationType'] = $relationType;
        }

        if ($field instanceof BaseOptionsField) {
            $meta['options'] = $this->optionsOf($field);
        }

        if ($field instanceof Table) {
            $meta['columns'] = $this->columnsOf($field);
        }

        if ($field instanceof Matrix && $depth === 0) {
            $meta['entryTypes'] = $this->matrixEntryTypes($field);
        }

        return $meta;
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function optionsOf(BaseOptionsField $field): array
    {
        return array_map(static function (array $option): array {
            $value = (string) ($option['value'] ?? '');

            return [
                'label' => (string) ($option['label'] ?? $value),
                'value' => $value,
            ];
        }, array_values($field->options));
    }

    /**
     * @return list<array{handle: string, heading: string}>
     */
    private function columnsOf(Table $field): array
    {
        return Collection::make($field->columns)
            ->map(static function (array $column, int|string $key): array {
                $handle = trim((string) ($column['handle'] ?? ''));
                $resolved = $handle !== '' ? $handle : (string) $key;
                $heading = trim((string) ($column['heading'] ?? ''));

                return [
                    'handle' => $resolved,
                    'heading' => $heading !== '' ? $heading : $resolved,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array{handle: string, name: string, hasTitleField: bool, fields: list<array<string, mixed>>}>
     */
    private function matrixEntryTypes(Matrix $field): array
    {
        return array_map(fn(EntryType $entryType): array => [
            'handle' => (string) $entryType->handle,
            'name' => $entryType->name ?? (string) $entryType->handle,
            'hasTitleField' => $entryType->hasTitleField,
            'fields' => $this->forEntryType($entryType, depth: 1),
        ], array_values($field->getEntryTypes()));
    }
}
