<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Triggers;

use aodihis\craftpipeline\Contracts\Trigger;
use aodihis\craftpipeline\Data\NodeDefinition;
use aodihis\craftpipeline\Enums\TriggerType;
use InvalidArgumentException;
use ReflectionClass;

/**
 * Base class for custom triggers declaring editor metadata, validation and payload hooks.
 */
abstract class CustomTrigger implements Trigger
{
    public static function about(): string
    {
        return '';
    }

    public static function icon(): string
    {
        return 'bolt';
    }

    public static function defaultHandle(): string
    {
        return NodeDefinition::handleFor(static::type());
    }

    /**
     * Validates a trigger class for registration and returns its declared type.
     *
     * @param array<string, class-string<Trigger>> $registered
     */
    public static function assertRegistrable(string $class, array $registered): string
    {
        if (!is_subclass_of($class, Trigger::class) || !new ReflectionClass($class)->isInstantiable()) {
            throw new InvalidArgumentException(
                "Trigger class {$class} must be a concrete class implementing " . Trigger::class . '.',
            );
        }

        $type = $class::type();

        if (trim($type) === '') {
            throw new InvalidArgumentException("Trigger class {$class} must declare a non-empty type.");
        }

        if (TriggerType::tryFrom($type) !== null) {
            throw new InvalidArgumentException("Trigger type \"{$type}\" conflicts with a built-in trigger.");
        }

        if (array_key_exists($type, $registered)) {
            throw new InvalidArgumentException("Trigger type \"{$type}\" is already registered.");
        }

        return $type;
    }

    /**
     * Settings fields shown in the control panel editor.
     *
     * @return list<array{
     *     key: string,
     *     label: string,
     *     type?: 'text'|'textarea'|'number'|'select'|'checkbox',
     *     options?: list<array{value: string, label: string}>,
     *     optional?: bool,
     *     help?: string,
     * }>
     */
    public static function fields(): array
    {
        return [];
    }

    /**
     * Validates trigger settings before saving. Return an error message to reject, or null when valid.
     *
     * @param array<string, mixed> $settings
     */
    public static function validateSettings(array $settings): ?string
    {
        return null;
    }

    /**
     * Output keys exposed to later steps in the editor's Insert data list.
     *
     * @return list<string>
     */
    public static function outputs(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $payload
     */
    public function matches(array $settings, array $payload): bool
    {
        return true;
    }

    /**
     * Hydrates the queued event payload before pipeline steps execute.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public function hydratePayload(array $payload, array $settings): array
    {
        return $payload;
    }

    /**
     * Returns sample trigger data used when dry-running without an event payload.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public function samplePayload(array $settings): array
    {
        return [];
    }
}
