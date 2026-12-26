<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\ArrayType;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;

/**
 * Builds Laravel JSON Schema types and validation rules from declared agent fields.
 */
final class AgentFieldCompiler
{
    private const array VALIDATION_RULES = [
        'string' => 'string',
        'integer' => 'integer:strict',
        'number' => 'numeric:strict',
        'boolean' => 'boolean:strict',
        'array' => 'list',
    ];

    public static function toJsonSchemaType(AgentField $field, JsonSchema $jsonSchema): Type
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

    /** @return array<string, list<mixed>> */
    public static function validationRules(AgentField $field, string $name): array
    {
        $enum = $field->enum();
        $min = $field->min();
        $max = $field->max();

        $rules = array_values(array_filter([
            $field->required() ? 'required' : 'nullable',
            self::VALIDATION_RULES[$field->type],
            $min !== null ? "min:{$min}" : null,
            $max !== null ? "max:{$max}" : null,
        ]));

        if ($field->type !== 'array') {
            return [$name => $enum !== [] ? [...$rules, Rule::in($enum)] : $rules];
        }

        $itemRule = self::VALIDATION_RULES[$field->itemType()];

        return [
            $name => $rules,
            "{$name}.*" => $enum !== [] ? [$itemRule, Rule::in($enum)] : [$itemRule],
        ];
    }
}
