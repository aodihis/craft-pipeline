<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use InvalidArgumentException;

/**
 * Validated step node definition.
 */
final readonly class StepDefinition extends NodeDefinition
{
    /**
     * @param array{handle: string, type: string, settings?: array<string, mixed>|null} $step
     * @param list<string> $seen
     */
    public static function fromArray(array $step, array &$seen): self
    {
        $handle = $step['handle'] ?? null;

        if (!is_string($handle)) {
            throw new InvalidArgumentException('Each step must declare a string handle.');
        }

        self::validateHandle($handle, 'step');

        if (in_array($handle, $seen, strict: true)) {
            throw new InvalidArgumentException("Duplicate step handle: {$handle}.");
        }

        $type = $step['type'] ?? null;

        if (!is_string($type) || trim($type) === '') {
            throw new InvalidArgumentException('Each step must declare a non-empty type.');
        }

        $seen[] = $handle;

        return new self(
            handle: $handle,
            type: $type,
            settings: is_array($step['settings'] ?? null) ? $step['settings'] : [],
        );
    }

    /** @return array{handle: string, type: string, settings: array<string, mixed>} */
    public function toArray(): array
    {
        return [
            'handle' => $this->handle,
            'type' => $this->type,
            'settings' => $this->settings,
        ];
    }
}
