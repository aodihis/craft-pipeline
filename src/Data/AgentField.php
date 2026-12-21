<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * One declared field in an agent step's output schema.
 */
final readonly class AgentField
{
    private const array DEFAULTS = [
        'type' => 'string',
        'required' => true,
        'description' => null,
        'enum' => [],
        'min' => null,
        'max' => null,
        'minLength' => null,
        'maxLength' => null,
        'items' => 'string',
    ];

    private const array VALIDATION_RULES = [
        'string' => 'string',
        'integer' => 'integer:strict',
        'number' => 'numeric:strict',
        'boolean' => 'boolean:strict',
        'array' => 'list',
    ];

    private const array TYPES = ['string', 'integer', 'number', 'boolean', 'array'];

    private const array SCALAR_TYPES = ['string', 'integer', 'number', 'boolean'];

    private const array MIN_KEYS = [
        'string' => 'minLength',
        'integer' => 'min',
        'number' => 'min',
        'boolean' => 'min',
        'array' => 'min',
    ];

    private const array MAX_KEYS = [
        'string' => 'maxLength',
        'integer' => 'max',
        'number' => 'max',
        'boolean' => 'max',
        'array' => 'max',
    ];

    /** @param array<string, mixed> $definition */
    private function __construct(
        public string $type,
        private array $definition,
    ) {}

    public static function from(mixed $name, mixed $definition): self
    {
        if (!is_string($name) || trim($name) === '' || !is_array($definition)) {
            throw new InvalidArgumentException('Each agent schema field must be a named definition.');
        }

        $merged = [...self::DEFAULTS, ...$definition];
        $type = $merged['type'];

        if (!in_array($type, self::TYPES, strict: true)) {
            throw new InvalidArgumentException("Unsupported schema type for field \"{$name}\".");
        }

        return new self($type, $merged);
    }

    public function required(): bool
    {
        return $this->definition['required'] === true;
    }

    public function description(): ?string
    {
        $value = $this->definition['description'];

        return is_string($value) ? $value : null;
    }

    /** @return list<mixed> */
    public function enum(): array
    {
        return is_array($this->definition['enum']) ? array_values($this->definition['enum']) : [];
    }

    public function min(): int|float|null
    {
        return $this->bound(self::MIN_KEYS[$this->type]);
    }

    public function max(): int|float|null
    {
        return $this->bound(self::MAX_KEYS[$this->type]);
    }

    public function itemType(): string
    {
        $value = $this->definition['items'];

        /** @var string */
        return in_array($value, self::SCALAR_TYPES, strict: true) ? $value : 'string';
    }

    /** @return array<string, list<mixed>> */
    public function validationRules(string $name): array
    {
        $rules = [
            $this->required() ? 'required' : 'nullable',
            self::VALIDATION_RULES[$this->type],
        ];

        $min = $this->min();
        $max = $this->max();
        $enum = $this->enum();

        if ($min !== null) {
            $rules[] = "min:{$min}";
        }

        if ($max !== null) {
            $rules[] = "max:{$max}";
        }

        if ($enum !== []) {
            $rules[] = Rule::in($enum);
        }

        $all = [$name => $rules];

        if ($this->type === 'array') {
            $all["{$name}.*"] = [self::VALIDATION_RULES[$this->itemType()]];
        }

        return $all;
    }

    private function bound(string $key): int|float|null
    {
        $value = $this->definition[$key];

        if ($this->type === 'number' && is_float($value)) {
            return $value;
        }

        return is_int($value) ? $value : null;
    }
}
