<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Manages cache-backed active locks and debounce claims for non-entry targets.
 */
final class TargetLock
{
    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): ?string
    {
        $userId = FieldValueCast::positiveInt($payload['userId'] ?? null);

        return $userId !== null ? 'user:' . $userId : null;
    }

    public static function isActive(int $pipelineId, ?string $targetKey): bool
    {
        return $targetKey !== null && Cache::has(self::activeKey($pipelineId, $targetKey));
    }

    public static function claimActive(int $pipelineId, ?string $targetKey): bool
    {
        if ($targetKey === null) {
            return true;
        }

        $ttl = max(60, Settings::current()->jobTimeoutSeconds);

        return self::claim(self::activeKey($pipelineId, $targetKey), $ttl);
    }

    public static function claimDebounce(int $pipelineId, ?int $entryId, ?string $targetKey): bool
    {
        $seconds = Settings::current()->entryCooldownSeconds;
        $subject = $entryId !== null ? (string) $entryId : $targetKey;

        if ($subject === null || $seconds <= 0) {
            return true;
        }

        return self::claim("pipe:debounce:{$pipelineId}:{$subject}", $seconds);
    }

    public static function claim(string $key, int $seconds): bool
    {
        if (DB::transactionLevel() === 0) {
            return Cache::add($key, true, $seconds);
        }

        if (Cache::has($key)) {
            return false;
        }

        DB::afterCommit(static function () use ($key, $seconds): void {
            Cache::put($key, true, $seconds);
        });

        return true;
    }

    /** @param array<string, mixed> $payload */
    public static function release(?int $pipelineId, array $payload): void
    {
        $targetKey = self::fromPayload($payload);

        if ($pipelineId !== null && $targetKey !== null) {
            Cache::forget(self::activeKey($pipelineId, $targetKey));
        }
    }

    public static function releaseForRun(Run $run): void
    {
        if (!$run->dryRun) {
            self::release((int) $run->pipelineId, $run->triggerPayload);
        }
    }

    private static function activeKey(int $pipelineId, string $targetKey): string
    {
        return "pipe:active:{$pipelineId}:{$targetKey}";
    }
}
