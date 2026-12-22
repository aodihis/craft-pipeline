<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\JsonSchema as LaravelJsonSchema;
use Illuminate\JsonSchema\Types\ArrayType;
use Illuminate\JsonSchema\Types\Type;

/**
 * Wraps a standard JSON Schema object and builds JsonSchema types for agent output.
 */
final readonly class AgentJsonSchema
{
    /** @param array<string, mixed> $schema */
    private function __construct(
        private array $schema,
    ) {}

    /** @param array<string, mixed> $raw */
    public static function tryFrom(array $raw): ?self
    {
        $properties = $raw['properties'] ?? null;

        if (!is_array($properties) || ($raw['type'] ?? 'object') !== 'object') {
            return null;
        }

        if ($properties === []) {
            return new self([]);
        }

        $normalized = [...$raw, 'type' => 'object'];
        LaravelJsonSchema::fromArray($normalized);

        return new self($normalized);
    }

    public static function buildFieldType(AgentField $field, JsonSchema $jsonSchema): Type
    {
        /** @var Type $type */
        $type = $jsonSchema->{$field->type}();

        if ($type instanceof ArrayType) {
            /** @var Type $itemSchema */
            $itemSchema = $jsonSchema->{$field->itemType()}();
            $type->items($itemSchema);
        }

        if ($field->description() !== null) {
            $type->description($field->description());
        }

        if ($field->enum() !== []) {
            $type->enum($field->enum());
        }

        if ($field->required()) {
            $type->required();
        }

        return $type;
    }

    public function isEmpty(): bool
    {
        return $this->schema === [];
    }

    /** @return array<string, Type> */
    public function toJsonSchema(): array
    {
        $required = is_array($this->schema['required'] ?? null)
            ? array_map(strval(...), $this->schema['required'])
            : [];

        $defs = array_intersect_key($this->schema, ['$defs' => true, 'definitions' => true]);
        $result = [];

        foreach ($this->schema['properties'] as $name => $definition) {
            $type = LaravelJsonSchema::fromArray([...$defs, ...$definition]);

            if (in_array((string) $name, $required, strict: true)) {
                $type->required();
            }

            $result[(string) $name] = $type;
        }

        return $result;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return LaravelJsonSchema::rules($this->schema);
    }
}
