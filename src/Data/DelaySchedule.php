<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Twig;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;

/**
 * Parses and validates DelayStep duration or timestamp settings.
 */
final readonly class DelaySchedule
{
    /** @var array<string, int> */
    private const array UNIT_SECONDS = [
        'seconds' => 1,
        'minutes' => 60,
        'hours' => 3_600,
        'days' => 86_400,
    ];

    public function __construct(
        public int $seconds,
        public CarbonImmutable $resumeAt,
    ) {}

    /** @param array<string, mixed> $settings */
    public static function fromSettings(array $settings, RunContext $context, Twig $twig): self
    {
        $maxSeconds = max(1, Settings::current()->maxDelaySeconds);
        $rawUntil = $settings['until'] ?? null;
        $until = is_string($rawUntil) && trim($rawUntil) !== '' ? trim($twig->render(trim($rawUntil), $context)) : '';

        return $until !== ''
            ? self::fromUntil($until, $maxSeconds)
            : self::fromDuration($settings, $context, $twig, $maxSeconds);
    }

    private static function fromUntil(string $until, int $maxSeconds): self
    {
        try {
            $resumeAt = CarbonImmutable::parse($until);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException("Invalid delay timestamp: \"{$until}\".", previous: $exception);
        }

        $seconds = $resumeAt->getTimestamp() - CarbonImmutable::now()->getTimestamp();

        if ($seconds < 1) {
            throw new InvalidArgumentException('Delay timestamp must be in the future.');
        }

        if ($seconds > $maxSeconds) {
            throw new InvalidArgumentException("Delay exceeds maximum allowed duration of {$maxSeconds} seconds.");
        }

        return new self($seconds, $resumeAt);
    }

    /** @param array<string, mixed> $settings */
    private static function fromDuration(array $settings, RunContext $context, Twig $twig, int $maxSeconds): self
    {
        $rawAmount = $settings['amount'] ?? null;
        $rendered = is_string($rawAmount) ? trim($twig->render($rawAmount, $context)) : $rawAmount;
        $amount = FieldValueCast::positiveInt($rendered);

        if ($amount === null) {
            throw new InvalidArgumentException('Delay amount must be a positive integer.');
        }

        $unit = is_string($settings['unit'] ?? null) && trim($settings['unit']) !== ''
            ? trim($settings['unit'])
            : 'seconds';

        $multiplier = self::UNIT_SECONDS[$unit] ?? throw new InvalidArgumentException(
            "Unsupported delay unit: \"{$unit}\".",
        );

        if ($amount > intdiv($maxSeconds, $multiplier)) {
            throw new InvalidArgumentException("Delay exceeds maximum allowed duration of {$maxSeconds} seconds.");
        }

        $seconds = $amount * $multiplier;

        return new self($seconds, CarbonImmutable::now()->addSeconds($seconds));
    }
}
