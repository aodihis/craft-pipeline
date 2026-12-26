<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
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
        public TriggerType $triggerType,
        array $settings = [],
    ) {
        parent::__construct($handle, $triggerType->value, $settings);
    }

    /**
     * @param array{id?: int|null, handle?: string|null, type: string, settings?: array<string, mixed>|null} $trigger
     * @param list<string> $seen
     */
    public static function fromArray(array $trigger, array &$seen): self
    {
        $type = TriggerType::tryFrom($trigger['type']) ?? throw new InvalidArgumentException(
            "Unknown trigger type: {$trigger['type']}.",
        );

        $rawHandle = $trigger['handle'] ?? null;

        $handle = is_string($rawHandle) && $rawHandle !== ''
            ? $rawHandle
            : self::uniqueHandle($type->defaultHandle(), $seen);

        self::validateHandle($handle, 'trigger');

        if (in_array($handle, $seen, strict: true)) {
            throw new InvalidArgumentException("Duplicate node handle: {$handle}.");
        }

        $seen[] = $handle;
        $id = $trigger['id'] ?? null;

        return new self(
            id: is_int($id) ? $id : null,
            handle: $handle,
            triggerType: $type,
            settings: is_array($trigger['settings'] ?? null) ? $trigger['settings'] : [],
        );
    }

    /** @return array{id: int|null, handle: string, type: TriggerType, settings: array<string, mixed>} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'handle' => $this->handle,
            'type' => $this->triggerType,
            'settings' => $this->settings,
        ];
    }
}
