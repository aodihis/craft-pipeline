<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\ScheduleFrequency;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Cron\CronExpression;
use Throwable;

/**
 * Computes the next run time for a schedule trigger's settings.
 */
final class ScheduleExpression
{
    /** @param array<string, mixed> $settings */
    public static function nextRunAt(array $settings, ?CarbonInterface $from = null): ?CarbonImmutable
    {
        $reference = $from instanceof CarbonInterface ? CarbonImmutable::instance($from) : CarbonImmutable::now();

        $frequency = is_string($settings['frequency'] ?? null)
            ? ScheduleFrequency::tryFrom($settings['frequency'])
            : null;

        if ($frequency === null) {
            return null;
        }

        if ($frequency === ScheduleFrequency::Once) {
            return self::nextOnce($settings['runAt'] ?? null, $reference);
        }

        $expression = $frequency->cronExpression($settings);

        if ($expression === null || !CronExpression::isValidExpression($expression)) {
            return null;
        }

        try {
            $next = new CronExpression($expression)->getNextRunDate(
                $reference,
                0,
                false,
                $reference->getTimezone()->getName(),
            );
        } catch (Throwable) {
            return null;
        }

        return CarbonImmutable::instance($next);
    }

    private static function nextOnce(mixed $runAt, CarbonImmutable $reference): ?CarbonImmutable
    {
        if (!is_string($runAt) || trim($runAt) === '') {
            return null;
        }

        try {
            $parsed = CarbonImmutable::parse(trim($runAt), $reference->getTimezone());
        } catch (Throwable) {
            return null;
        }

        return $parsed->greaterThan($reference) ? $parsed : null;
    }
}
