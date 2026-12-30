<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Models\Pipeline;
use InvalidArgumentException;

/**
 * Validates and normalizes an imported pipeline JSON envelope.
 */
final readonly class PortablePayload
{
    public const string FORMAT = 'craft-pipeline';

    /**
     * @param list<array{handle: string|null, type: string, settings: array<string, mixed>}> $triggers
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
     */
    public function __construct(
        public string $name,
        public array $triggers,
        public array $steps,
    ) {}

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $validStepTypes
     * @param list<string> $validTriggerTypes
     */
    public static function fromArray(array $payload, array $validStepTypes, array $validTriggerTypes): self
    {
        $pipeline = self::extractPipeline($payload);

        return new self(
            name: $pipeline['name'],
            triggers: array_map(static fn(mixed $trigger): array => self::parseTrigger(
                $trigger,
                $validTriggerTypes,
            ), $pipeline['triggers']),
            steps: array_map(static fn(mixed $step): array => self::parseStep(
                $step,
                $validStepTypes,
            ), $pipeline['steps']),
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{name: string, triggers: list<mixed>, steps: list<mixed>}
     */
    private static function extractPipeline(array $payload): array
    {
        if (($payload['format'] ?? null) !== self::FORMAT) {
            throw new InvalidArgumentException('Unsupported pipeline export format.');
        }

        if (($payload['version'] ?? null) !== Pipeline::SCHEMA_VERSION) {
            throw new InvalidArgumentException('Unsupported pipeline export version.');
        }

        $pipeline = self::requireArray(
            $payload['pipeline'] ?? null,
            'Import JSON is missing required pipeline fields.',
        );

        $name = self::requireString($pipeline, 'name', 'Import JSON is missing required pipeline fields.');
        $triggers = self::requireList($pipeline, 'triggers');
        $steps = self::requireList($pipeline, 'steps');

        return ['name' => $name, 'triggers' => $triggers, 'steps' => $steps];
    }

    /**
     * @param list<string> $validTriggerTypes
     * @return array{handle: string|null, type: string, settings: array<string, mixed>}
     */
    private static function parseTrigger(mixed $trigger, array $validTriggerTypes): array
    {
        $row = self::requireArray($trigger, 'Each imported trigger must have a type.');
        $type = self::requireValidType($row, $validTriggerTypes, 'trigger', 'Each imported trigger must have a type.');

        return [
            'handle' => is_string($row['handle'] ?? null) ? $row['handle'] : null,
            'type' => $type,
            'settings' => PortableRefs::importTrigger($type, self::settingsArray($row)),
        ];
    }

    /**
     * @param list<string> $validStepTypes
     * @return array{handle: string, type: string, settings: array<string, mixed>}
     */
    private static function parseStep(mixed $step, array $validStepTypes): array
    {
        $row = self::requireArray($step, 'Each imported step must have a handle and type.');
        $handle = self::requireString($row, 'handle', 'Each imported step must have a handle and type.');

        $type = self::requireValidType(
            $row,
            $validStepTypes,
            'step',
            'Each imported step must have a handle and type.',
        );

        return [
            'handle' => $handle,
            'type' => $type,
            'settings' => PortableRefs::importStep($type, self::settingsArray($row)),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $validTypes
     */
    private static function requireValidType(array $row, array $validTypes, string $kind, string $missing): string
    {
        $type = self::requireString($row, 'type', $missing);

        if (!in_array($type, $validTypes, strict: true)) {
            throw new InvalidArgumentException("Unknown {$kind} type: {$type}.");
        }

        return $type;
    }

    /** @return array<string, mixed> */
    private static function requireArray(mixed $value, string $message): array
    {
        return is_array($value) ? $value : throw new InvalidArgumentException($message);
    }

    /** @param array<string, mixed> $row */
    private static function requireString(array $row, string $key, string $message): string
    {
        $value = $row[$key] ?? null;

        return is_string($value) ? $value : throw new InvalidArgumentException($message);
    }

    /**
     * @param array<string, mixed> $row
     * @return list<mixed>
     */
    private static function requireList(array $row, string $key): array
    {
        $value = $row[$key] ?? null;

        if (!is_array($value)) {
            throw new InvalidArgumentException('Import JSON is missing required pipeline fields.');
        }

        return array_values($value);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function settingsArray(array $row): array
    {
        $settings = $row['settings'] ?? null;

        return is_array($settings) ? $settings : [];
    }
}
