<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use Closure;
use InvalidArgumentException;

/**
 * Validated trigger node definition.
 */
final readonly class TriggerDefinition extends NodeDefinition
{
    /** @param array<string, mixed> $settings */
    public function __construct(
        public ?int $id,
        string $handle,
        public TriggerType|string $triggerType,
        array $settings = [],
    ) {
        parent::__construct(
            $handle,
            $triggerType instanceof TriggerType ? $triggerType->value : $triggerType,
            $settings,
        );
    }

    /**
     * @param array{id?: int|null, handle?: string|null, type: TriggerType|string, settings?: array<string, mixed>|null} $trigger
     * @param list<string> $seen
     * @param list<string>|null $allowedTypes
     * @param (Closure(TriggerType|string): string)|null $defaultHandle
     */
    public static function fromArray(
        array $trigger,
        array &$seen,
        ?array $allowedTypes = null,
        ?Closure $defaultHandle = null,
    ): self {
        $type = self::resolveType($trigger['type'], $allowedTypes);
        $rawHandle = $trigger['handle'] ?? null;

        $baseHandle = match (true) {
            $type instanceof TriggerType => $type->defaultHandle(),
            $defaultHandle !== null => $defaultHandle($type),
            default => self::handleFor($type),
        };

        $handle = is_string($rawHandle) && $rawHandle !== '' ? $rawHandle : self::uniqueHandle($baseHandle, $seen);

        self::validateHandle($handle, 'trigger');

        if (in_array($handle, $seen, strict: true)) {
            throw new InvalidArgumentException("Duplicate node handle: {$handle}.");
        }

        $seen[] = $handle;

        return new self(
            id: FieldValueCast::positiveInt($trigger['id'] ?? null),
            handle: $handle,
            triggerType: $type,
            settings: is_array($trigger['settings'] ?? null) ? $trigger['settings'] : [],
        );
    }

    /** @return array{id: int|null, handle: string, type: TriggerType|string, settings: array<string, mixed>} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'handle' => $this->handle,
            'type' => $this->triggerType,
            'settings' => $this->settings,
        ];
    }

    /** @param list<string>|null $allowedTypes */
    private static function resolveType(TriggerType|string $rawType, ?array $allowedTypes): TriggerType|string
    {
        if ($rawType instanceof TriggerType) {
            return $rawType;
        }

        $builtIn = TriggerType::tryFrom($rawType);

        if ($builtIn !== null) {
            return $builtIn;
        }

        if ($allowedTypes !== null && in_array($rawType, $allowedTypes, strict: true)) {
            return $rawType;
        }

        throw new InvalidArgumentException("Unknown trigger type: {$rawType}.");
    }
}
