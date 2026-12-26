<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Enums;

/**
 * Supported schedule trigger intervals.
 */
enum ScheduleFrequency: string
{
    case Once = 'once';
    case Hourly = 'hourly';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Cron = 'cron';

    /** @param array<string, mixed> $settings */
    public function cronExpression(array $settings): ?string
    {
        return match ($this) {
            self::Once => null,
            self::Hourly => '0 * * * *',
            self::Daily => self::timed($settings, '* * *'),
            self::Weekly => self::withDay($settings, 'dayOfWeek', 0, 6, '* * %d'),
            self::Monthly => self::withDay($settings, 'dayOfMonth', 1, 31, '%d * *'),
            self::Cron => self::trimmed($settings, 'cron'),
        };
    }

    /** @param array<string, mixed> $settings */
    private static function withDay(array $settings, string $key, int $min, int $max, string $pattern): ?string
    {
        $raw = $settings[$key] ?? null;
        $day = is_bool($raw) ? false : filter_var($raw, FILTER_VALIDATE_INT);

        if ($day === false || $day < $min || $day > $max) {
            return null;
        }

        return self::timed($settings, sprintf($pattern, $day));
    }

    /** @param array<string, mixed> $settings */
    private static function timed(array $settings, string $suffix): ?string
    {
        $time = self::trimmed($settings, 'time');

        if ($time === null || preg_match('/^(\d{2}):(\d{2})$/', $time, $matches) !== 1) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];

        if ($hour > 23 || $minute > 59) {
            return null;
        }

        return sprintf('%d %d %s', $minute, $hour, $suffix);
    }

    /** @param array<string, mixed> $settings */
    private static function trimmed(array $settings, string $key): ?string
    {
        $value = $settings[$key] ?? null;

        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
