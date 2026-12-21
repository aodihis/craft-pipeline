<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\ArrayType;
use Illuminate\JsonSchema\Types\NumberType;
use Illuminate\JsonSchema\Types\StringType;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use RuntimeException;

/**
 * Declared output schema for an agent step, used for prompting and validation.
 */
final readonly class AgentSchema
{
    /** @param array<string, AgentField> $fields */
    private function __construct(
        private array $fields,
    ) {}

    public static function parse(mixed $raw): self
    {
        if ($raw === null) {
            return new self([]);
        }

        if (!is_array($raw)) {
            throw new InvalidArgumentException('Agent schema must be an array of field definitions.');
        }

        $fields = [];

        foreach ($raw as $name => $definition) {
            $field = AgentField::from($name, $definition);
            $fields[(string) $name] = $field;
        }

        return new self($fields);
    }

    public function isEmpty(): bool
    {
        return $this->fields === [];
    }

    /** @return array<string, Type> */
    public function toJsonSchema(JsonSchema $jsonSchema): array
    {
        return array_map(fn(AgentField $field): Type => $this->buildJsonType($field, $jsonSchema), $this->fields);
    }

    /**
     * Validates structured agent output against the declared schema.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function validate(array $data): array
    {
        $rules = [];

        foreach ($this->fields as $name => $field) {
            $rules = [...$rules, ...$field->validationRules($name)];
        }

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            throw new RuntimeException('Agent output failed schema validation: ' . $validator->errors()->first());
        }

        return $validator->validated();
    }

    private function buildJsonType(AgentField $field, JsonSchema $jsonSchema): Type
    {
        /** @var Type $type */
        $type = $jsonSchema->{$field->type}();

        $this->applyTypeOptions($type, $field, $jsonSchema);

        $description = $field->description();

        if ($description !== null) {
            $type->description($description);
        }

        $enum = $field->enum();

        if ($enum !== []) {
            $type->enum($enum);
        }

        if ($field->required()) {
            $type->required();
        }

        return $type;
    }

    private function applyTypeOptions(Type $type, AgentField $field, JsonSchema $jsonSchema): void
    {
        if ($type instanceof ArrayType) {
            /** @var Type $itemSchema */
            $itemSchema = $jsonSchema->{$field->itemType()}();
            $type->items($itemSchema);
        }

        if (!$type instanceof StringType && !$type instanceof NumberType && !$type instanceof ArrayType) {
            return;
        }

        $min = $field->min();
        $max = $field->max();

        if ($min !== null) {
            $type->min($min);
        }

        if ($max !== null) {
            $type->max($max);
        }
    }
}
