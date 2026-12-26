<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\ScheduleExpression;
use Carbon\CarbonImmutable;

it('computes the next run time for each schedule frequency', function (
    array $settings,
    string $from,
    ?string $expected,
): void {
    $next = ScheduleExpression::nextRunAt($settings, CarbonImmutable::parse($from, 'UTC'));

    expect($next?->format('Y-m-d H:i:s'))->toBe($expected);
})->with([
    'once in future' => [
        ['frequency' => 'once', 'runAt' => '2026-12-22T09:30'],
        '2026-12-21 10:00:00',
        '2026-12-22 09:30:00',
    ],
    'once at reference time' => [
        ['frequency' => 'once', 'runAt' => '2026-12-21T10:00'],
        '2026-12-21 10:00:00',
        null,
    ],
    'once in past' => [
        ['frequency' => 'once', 'runAt' => '2026-12-20T09:00'],
        '2026-12-21 10:00:00',
        null,
    ],
    'hourly' => [
        ['frequency' => 'hourly'],
        '2026-12-21 10:15:00',
        '2026-12-21 11:00:00',
    ],
    'hourly on the hour advances to next hour' => [
        ['frequency' => 'hourly'],
        '2026-12-21 10:00:00',
        '2026-12-21 11:00:00',
    ],
    'daily later same day' => [
        ['frequency' => 'daily', 'time' => '14:30'],
        '2026-12-21 10:00:00',
        '2026-12-21 14:30:00',
    ],
    'daily wraps to next day' => [
        ['frequency' => 'daily', 'time' => '09:00'],
        '2026-12-21 10:00:00',
        '2026-12-22 09:00:00',
    ],
    'weekly on Wednesday' => [
        ['frequency' => 'weekly', 'dayOfWeek' => 3, 'time' => '08:15'],
        '2026-12-21 10:00:00',
        '2026-12-23 08:15:00',
    ],
    'monthly on day 25' => [
        ['frequency' => 'monthly', 'dayOfMonth' => 25, 'time' => '07:45'],
        '2026-12-21 10:00:00',
        '2026-12-25 07:45:00',
    ],
    'custom cron every 15 minutes' => [
        ['frequency' => 'cron', 'cron' => '*/15 * * * *'],
        '2026-12-21 10:05:00',
        '2026-12-21 10:15:00',
    ],
]);

it('returns null for incomplete or invalid schedule settings', function (array $settings): void {
    $from = CarbonImmutable::parse('2026-12-21 10:00:00', 'UTC');

    expect(ScheduleExpression::nextRunAt($settings, $from))->toBeNull();
})->with([
    'missing frequency' => [[]],
    'unknown frequency' => [['frequency' => 'yearly']],
    'once empty runAt' => [['frequency' => 'once', 'runAt' => '']],
    'once invalid runAt' => [['frequency' => 'once', 'runAt' => 'not-a-date']],
    'daily invalid time' => [['frequency' => 'daily', 'time' => '25:99']],
    'daily missing time' => [['frequency' => 'daily']],
    'weekly invalid day' => [['frequency' => 'weekly', 'dayOfWeek' => 7, 'time' => '09:00']],
    'monthly invalid day' => [['frequency' => 'monthly', 'dayOfMonth' => 32, 'time' => '09:00']],
    'cron empty' => [['frequency' => 'cron', 'cron' => '   ']],
    'cron invalid' => [['frequency' => 'cron', 'cron' => 'not a cron']],
    'impossible cron date' => [['frequency' => 'cron', 'cron' => '0 0 31 2 *']],
]);

it('validates schedule times strictly, coerces numeric string days, and rejects blank cron expressions', function (): void {
    expect(\aodihis\craftpipeline\Enums\ScheduleFrequency::Daily->cronExpression(['time' => '25:99']))
        ->toBeNull()
        ->and(\aodihis\craftpipeline\Enums\ScheduleFrequency::Cron->cronExpression(['cron' => '   ']))
        ->toBeNull()
        ->and(\aodihis\craftpipeline\Enums\ScheduleFrequency::Monthly->cronExpression([
            'dayOfMonth' => '15',
            'time' => '08:30',
        ]))
        ->toBe('30 8 15 * *');
});
