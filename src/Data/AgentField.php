<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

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

    private const array TYPES = ['string', 'integer', 'number', 'boolean', 'array'];

    private const array SCALAR_TYPES = ['string', 'integer', 'number', 'boolean'];

    private const array MIN_KEYS = [
        'string' => 'minLength',
        'integer' => 'min',
        'number' => 'min',
        'array' => 'min',
    ];

    private const array MAX_KEYS = [
        'string' => 'maxLength',
        'integer' => 'max',
        'number' => 'max',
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
        return is_string($this->definition['description']) ? $this->definition['description'] : null;
    }

    /** @return list<mixed> */
    public function enum(): array
    {
        return is_array($this->definition['enum']) ? array_values($this->definition['enum']) : [];
    }

    public function min(): int|float|null
    {
        return $this->bound(self::MIN_KEYS[$this->type] ?? null);
    }

    public function max(): int|float|null
    {
        return $this->bound(self::MAX_KEYS[$this->type] ?? null);
    }

    public function itemType(): string
    {
        $value = $this->definition['items'];

        /** @var string */
        return in_array($value, self::SCALAR_TYPES, strict: true) ? $value : 'string';
    }

    private function bound(?string $key): int|float|null
    {
        $value = $this->definition[$key ?? ''] ?? null;

        return is_int($value) || $this->type === 'number' && is_float($value) ? $value : null;
    }
}
