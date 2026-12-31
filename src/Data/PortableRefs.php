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

    private const array SIMPLE_STEP_RULES = [
        'aiImage' => ['volume' => ['single', 'volume']],
        'runPipeline' => ['pipeline' => ['single', 'pipeline']],
        'findUsers' => ['groups' => ['list', 'userGroup'], 'group' => ['single', 'userGroup']],
        'updateUser' => ['groups' => ['list', 'userGroup'], 'group' => ['single', 'userGroup']],
    ];

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function exportTrigger(string $type, array $settings): array
    {
        return (
            TriggerType::tryFrom($type) === null
                ? $settings
                : self::mapKeys($settings, self::TRIGGER_RULES, CraftRefResolver::toHandle(...))
        );
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function importTrigger(string $type, array $settings): array
    {
        return (
            TriggerType::tryFrom($type) === null
                ? $settings
                : self::mapKeys($settings, self::TRIGGER_RULES, CraftRefResolver::toId(...))
        );
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function exportStep(string $type, array $settings): array
    {
        $clean = HttpSettingsRedactor::forStep($type, $settings);

        if (array_key_exists($type, self::SIMPLE_STEP_RULES)) {
            return self::mapKeys($clean, self::SIMPLE_STEP_RULES[$type], CraftRefResolver::toHandle(...));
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
        if (array_key_exists($type, self::SIMPLE_STEP_RULES)) {
            return self::mapKeys($settings, self::SIMPLE_STEP_RULES[$type], self::importConverter($type));
        }

        if (!in_array($type, self::ENTRY_STEPS, strict: true)) {
            return $settings;
        }

        $mapped = self::mapKeys($settings, self::ENTRY_RULES, CraftRefResolver::toId(...));
        $withSite = self::renameRef($mapped, 'site', 'siteId', 'site', CraftRefResolver::toId(...));

        return self::renameRef($withSite, 'author', 'authorId', 'user', CraftRefResolver::toId(...));
    }

    /** @return Closure(string, mixed): mixed */
    private static function importConverter(string $type): Closure
    {
        return match ($type) {
            'aiImage' => static fn(string $kind, mixed $value): string => CraftRefResolver::toVolumeHandle($value),
            'runPipeline' => static fn(string $kind, mixed $value): int|string => PipelineRef::toIdOrTwig($value),
            default => CraftRefResolver::toId(...),
        };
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
