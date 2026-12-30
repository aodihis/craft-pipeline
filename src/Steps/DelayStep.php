<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\DelaySchedule;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Services\Twig;

/**
 * Suspends a run for a duration or until a timestamp.
 */
final class DelayStep extends BaseStep
{
    public function __construct(
        private readonly Twig $twig,
    ) {}

    public static function type(): string
    {
        return 'delay';
    }

    public static function label(): string
    {
        return 'Delay';
    }

    public function run(RunContext $context, array $settings): array
    {
        $schedule = DelaySchedule::fromSettings($settings, $context, $this->twig);

        if ($context->dryRun) {
            return [
                'dryRun' => true,
                'seconds' => $schedule->seconds,
                'resumeAt' => $schedule->resumeAt->toIso8601String(),
                'delayed' => false,
            ];
        }

        $context->suspend($schedule->seconds);

        $output = [
            'seconds' => $schedule->seconds,
            'resumeAt' => $schedule->resumeAt->toIso8601String(),
            'delayed' => true,
        ];

        $connection = config('queue.default');
        $driver = is_string($connection) ? config("queue.connections.{$connection}.driver", $connection) : null;

        if ($driver === 'sync') {
            $output['note'] = 'Queue driver is sync; resumed immediately without waiting.';
        }

        return $output;
    }
}
