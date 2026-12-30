<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use Closure;

/**
 * Rewrites trigger and step settings between local Craft IDs and portable handles.
 */
final class PortableRefs
{
    private const array ENTRY_STEPS = ['findEntries', 'createEntry', 'updateEntry'];

    private const array USER_STEPS = ['findUsers', 'updateUser'];

    private const array TRIGGER_RULES = [
        'sections' => ['list', 'section'],
        'entryTypes' => ['list', 'entryType'],
        'sites' => ['list', 'site'],
        'volumes' => ['list', 'volume'],
        'groups' => ['list', 'userGroup'],
    ];

    private const array ENTRY_RULES = [
        'sections' => ['list', 'section'],
        'section' => ['single', 'section'],
        'entryTypes' => ['list', 'entryType'],
        'entryType' => ['single', 'entryType'],
    ];

    private const array USER_RULES = [
        'groups' => ['list', 'userGroup'],
        'group' => ['single', 'userGroup'],
    ];

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function exportTrigger(string $type, array $settings): array
    {
        if (TriggerType::tryFrom($type) === null) {
            return $settings;
        }

        return self::mapKeys($settings, self::TRIGGER_RULES, CraftRefResolver::toHandle(...));
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function importTrigger(string $type, array $settings): array
    {
        if (TriggerType::tryFrom($type) === null) {
            return $settings;
        }

        return self::mapKeys($settings, self::TRIGGER_RULES, CraftRefResolver::toId(...));
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function exportStep(string $type, array $settings): array
    {
        $clean = HttpSettingsRedactor::forStep($type, $settings);

        if ($type === 'aiImage') {
            return self::mapKeys($clean, ['volume' => ['single', 'volume']], CraftRefResolver::toHandle(...));
        }

        if (in_array($type, self::USER_STEPS, strict: true)) {
            return self::mapKeys($clean, self::USER_RULES, CraftRefResolver::toHandle(...));
        }

        if (!in_array($type, self::ENTRY_STEPS, strict: true)) {
            return $clean;
        }

        $mapped = self::mapKeys($clean, self::ENTRY_RULES, CraftRefResolver::toHandle(...));
        $withSite = self::renameRef($mapped, 'siteId', 'site', 'site', CraftRefResolver::toHandle(...));

        return self::renameRef($withSite, 'authorId', 'author', 'user', CraftRefResolver::toHandle(...));
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function importStep(string $type, array $settings): array
    {
        if ($type === 'aiImage') {
            return self::mapKeys($settings, ['volume' => ['single', 'volume']], static fn(
                string $kind,
                mixed $value,
            ): string => CraftRefResolver::toVolumeHandle($value));
        }

        if (in_array($type, self::USER_STEPS, strict: true)) {
            return self::mapKeys($settings, self::USER_RULES, CraftRefResolver::toId(...));
        }

        if (!in_array($type, self::ENTRY_STEPS, strict: true)) {
            return $settings;
        }

        $mapped = self::mapKeys($settings, self::ENTRY_RULES, CraftRefResolver::toId(...));
        $withSite = self::renameRef($mapped, 'site', 'siteId', 'site', CraftRefResolver::toId(...));

        return self::renameRef($withSite, 'author', 'authorId', 'user', CraftRefResolver::toId(...));
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, array{0: string, 1: string}> $rules
     * @param Closure(string, mixed): mixed $convert
     * @return array<string, mixed>
     */
    private static function mapKeys(array $settings, array $rules, Closure $convert): array
    {
        foreach ($rules as $key => [$shape, $kind]) {
            if (CraftRefResolver::isBlank($settings[$key] ?? null)) {
                continue;
            }

            $value = $settings[$key];

            $settings[$key] = $shape === 'list'
                ? array_values(array_map(static fn(mixed $item): mixed => $convert($kind, $item), (array) $value))
                : $convert($kind, $value);
        }

        return $settings;
    }

    /**
     * @param array<string, mixed> $settings
     * @param Closure(string, mixed): mixed $convert
     * @return array<string, mixed>
     */
    private static function renameRef(
        array $settings,
        string $fromKey,
        string $toKey,
        string $kind,
        Closure $convert,
    ): array {
        $raw = $settings[$fromKey] ?? $settings[$toKey] ?? null;
        unset($settings[$fromKey]);

        if (!CraftRefResolver::isBlank($raw)) {
            $settings[$toKey] = $convert($kind, $raw);
        }

        return $settings;
    }
}
