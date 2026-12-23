<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Tests\Support;

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Steps\CustomStep;

/**
 * Sample custom step with fields and outputs for registration tests.
 */
final class NotifySlackStep extends CustomStep
{
    public static function type(): string
    {
        return 'notifySlack';
    }

    public static function label(): string
    {
        return 'Notify Slack';
    }

    public static function about(): string
    {
        return 'Post a message to a Slack channel';
    }

    public static function group(): string
    {
        return 'Connect';
    }

    public static function icon(): string
    {
        return 'comment';
    }

    public static function fields(): array
    {
        return [
            ['key' => 'channel', 'label' => 'Channel', 'help' => 'Channel name, e.g. #general.'],
            ['key' => 'message', 'label' => 'Message', 'editor' => 'template'],
            ['key' => 'threadTs', 'label' => 'Thread TS', 'optional' => true, 'plain' => true],
        ];
    }

    public static function outputs(): array
    {
        return ['messageTs', 'ok'];
    }

    public function run(RunContext $context, array $settings): array
    {
        return [
            'messageTs' => '1700000000.000100',
            'ok' => true,
            'channel' => (string) ($settings['channel'] ?? ''),
        ];
    }
}
