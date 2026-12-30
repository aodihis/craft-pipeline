<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Resolves a target trigger on a pipeline by ID, handle, or default fallback.
 */
final class TriggerSelector
{
    /** @param array<string, mixed> $input */
    public static function forDryRun(Pipeline $pipeline, array $input): ?Trigger
    {
        return self::pick($pipeline->triggers, $input);
    }

    /** @param array<string, mixed> $input */
    public static function requireForDryRun(Pipeline $pipeline, array $input): Trigger
    {
        $trigger = self::forDryRun($pipeline, $input);

        if ($trigger !== null) {
            return $trigger;
        }

        $handle = is_string($input['triggerHandle'] ?? null) ? trim($input['triggerHandle']) : '';

        throw new InvalidArgumentException(
            $handle !== '' ? "Trigger not found: {$handle}." : 'Pipeline has no triggers.',
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function dryRunPayload(array $input): array
    {
        $userId = FieldValueCast::positiveInt($input['userId'] ?? null);

        return $userId !== null ? ['userId' => $userId] : [];
    }

    /** @param array<string, mixed> $input */
    public static function forManualRun(Pipeline $pipeline, array $input): ?Trigger
    {
        $manuals = $pipeline->triggers->filter(static fn(Trigger $item): bool => $item->type === TriggerType::Manual);

        return self::pick($manuals, $input);
    }

    public static function blockedReason(Pipeline $pipeline): string
    {
        if (!$pipeline->enabled) {
            return 'Pipeline is disabled.';
        }

        if ($pipeline->pausedAt !== null) {
            return $pipeline->pausedReason ?? 'Pipeline is paused.';
        }

        return 'Pipeline run was skipped by loop guards.';
    }

    /**
     * @param Collection<int, Trigger> $triggers
     * @param array<string, mixed> $input
     */
    private static function pick(Collection $triggers, array $input): ?Trigger
    {
        $triggerId = FieldValueCast::positiveInt($input['triggerId'] ?? null);

        if ($triggerId !== null) {
            return $triggers->first(static fn(Trigger $item): bool => $item->id === $triggerId);
        }

        $handle = is_string($input['triggerHandle'] ?? null) ? trim($input['triggerHandle']) : '';

        return $handle !== ''
            ? $triggers->first(static fn(Trigger $item): bool => $item->handle === $handle)
            : $triggers->first();
    }
}
