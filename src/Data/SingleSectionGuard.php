<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Steps\CreateEntryStep;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\Sections;

/**
 * Rejects Single sections on entryCreated triggers and createEntry steps.
 */
final class SingleSectionGuard
{
    /** @return array{key: string, message: string}|null */
    public static function validate(PipelineDefinition $definition): ?array
    {
        $triggerError = self::checkTriggers($definition->triggers);

        if ($triggerError !== null) {
            return $triggerError;
        }

        return self::checkSteps($definition->steps);
    }

    /**
     * @param list<array{id: int|null, type: TriggerType, settings: array<string, mixed>}> $triggers
     * @return array{key: string, message: string}|null
     */
    private static function checkTriggers(array $triggers): ?array
    {
        foreach ($triggers as $index => $trigger) {
            if ($trigger['type'] !== TriggerType::EntryCreated) {
                continue;
            }

            $section = self::firstSingle($trigger['settings']['sections'] ?? null);

            if ($section !== null) {
                return [
                    'key' => 'triggers.' . $index,
                    'message' => "Single section \"{$section->name}\" cannot use the \"entryCreated\" trigger.",
                ];
            }
        }

        return null;
    }

    /**
     * @param list<array{handle: string, type: string, settings: array<string, mixed>}> $steps
     * @return array{key: string, message: string}|null
     */
    private static function checkSteps(array $steps): ?array
    {
        foreach ($steps as $index => $step) {
            if ($step['type'] !== CreateEntryStep::type()) {
                continue;
            }

            $section = self::resolveSection($step['settings']['section'] ?? null);

            if ($section?->type === SectionType::Single) {
                return [
                    'key' => 'steps.' . $index,
                    'message' => "Step \"{$step['handle']}\" cannot create an entry in Single section \"{$section->name}\".",
                ];
            }
        }

        return null;
    }

    private static function firstSingle(mixed $rawIds): ?Section
    {
        if (!is_array($rawIds)) {
            return null;
        }

        foreach ($rawIds as $rawId) {
            $section = self::resolveSection($rawId);

            if ($section?->type === SectionType::Single) {
                return $section;
            }
        }

        return null;
    }

    private static function resolveSection(mixed $value): ?Section
    {
        $id = FieldValueCast::positiveInt($value);

        if ($id !== null) {
            return Sections::getSectionById($id);
        }

        return is_string($value) ? Sections::getSectionByHandle(trim($value)) : null;
    }
}
