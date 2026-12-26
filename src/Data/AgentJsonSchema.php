<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use Illuminate\JsonSchema\JsonSchema as LaravelJsonSchema;
use Illuminate\JsonSchema\Types\ObjectType;
use Illuminate\JsonSchema\Types\Type;

/**
 * Wraps a standard JSON Schema object and builds JsonSchema types for agent output.
 */
final readonly class AgentJsonSchema
{
    /** @param array<string, mixed> $schema */
    private function __construct(
        private array $schema,
        private ?ObjectType $objectType,
    ) {}

    /** @param array<string, mixed> $raw */
    public static function tryFrom(array $raw): ?self
    {
        $properties = $raw['properties'] ?? null;
        $isSimplePropertiesField = !array_key_exists('type', $raw) && is_string($properties['type'] ?? null);

        if (!is_array($properties) || ($raw['type'] ?? 'object') !== 'object' || $isSimplePropertiesField) {
            return null;
        }

        if ($properties === []) {
            return new self([], null);
        }

        $normalized = [...$raw, 'type' => 'object'];
        $deserialized = LaravelJsonSchema::fromArray($normalized);

        return $deserialized instanceof ObjectType ? new self($normalized, $deserialized) : null;
    }

    public function isEmpty(): bool
    {
        return $this->schema === [];
    }

    /** @return array<string, Type> */
    public function toJsonSchema(): array
    {
        $required = array_map(strval(...), (array) ($this->schema['required'] ?? []));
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
        return LaravelJsonSchema::rules($this->objectType ?? []);
    }
}
