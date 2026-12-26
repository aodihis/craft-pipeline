<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use Illuminate\Contracts\JsonSchema\JsonSchema;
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
        private ?AgentJsonSchema $jsonSchema = null,
    ) {}

    public static function parse(mixed $raw): self
    {
        if ($raw === null) {
            return new self([]);
        }

        if (!is_array($raw)) {
            throw new InvalidArgumentException('Agent schema must be an array of field definitions.');
        }

        $jsonSchema = AgentJsonSchema::tryFrom($raw);

        if ($jsonSchema !== null) {
            return new self([], $jsonSchema);
        }

        $fields = [];

        foreach ($raw as $name => $definition) {
            $fields[(string) $name] = AgentField::from($name, $definition);
        }

        return new self($fields);
    }

    public function isEmpty(): bool
    {
        return $this->jsonSchema !== null ? $this->jsonSchema->isEmpty() : $this->fields === [];
    }

    /** @return array<string, Type> */
    public function toJsonSchema(JsonSchema $jsonSchema): array
    {
        if ($this->jsonSchema !== null) {
            return $this->jsonSchema->toJsonSchema();
        }

        return array_map(fn(AgentField $field): Type => $this->applyBounds(
            AgentFieldCompiler::toJsonSchemaType($field, $jsonSchema),
            $field,
        ), $this->fields);
    }

    private function applyBounds(Type $type, AgentField $field): Type
    {
        if (!method_exists($type, 'min')) {
            return $type;
        }

        if ($field->min() !== null) {
            $type->min($field->min());
        }

        if ($field->max() !== null) {
            $type->max($field->max());
        }

        return $type;
    }

    /**
     * Validates structured agent output against the declared schema.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function validate(array $data): array
    {
        $rules = $this->jsonSchema !== null ? $this->jsonSchema->rules() : $this->fieldValidationRules();
        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            throw new RuntimeException('Agent output failed schema validation: ' . $validator->errors()->first());
        }

        return $validator->validated();
    }

    /** @return array<string, list<mixed>> */
    private function fieldValidationRules(): array
    {
        $rules = [];

        foreach ($this->fields as $name => $field) {
            $rules = [...$rules, ...AgentFieldCompiler::validationRules($field, $name)];
        }

        return $rules;
    }
}
