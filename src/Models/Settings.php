<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Models;

use aodihis\craftpipeline\Models\Concerns\HasAlertSettings;
use aodihis\craftpipeline\Models\Concerns\HasQueueSettings;
use aodihis\craftpipeline\Plugin;
use Closure;
use CraftCms\Cms\Plugin\PluginSettings;
use Override;

/**
 * Global plugin defaults for loop safety, step limits and run retention.
 */
final class Settings extends PluginSettings
{
    use HasAlertSettings;
    use HasQueueSettings;

    public int $runsPerHour = 60;

    public int $tokensPerDay = 100_000;

    public int $maxFailures = 5;

    public int $entryCooldownSeconds = 5;

    public int $defaultLoopMaxIterations = 100;

    public int $httpTimeoutSeconds = 15;

    public int $pruneDays = 30;

    public ?string $queueName = null;

    public bool $enableMcp = false;

    public bool $allowPrivateUrls = false;

    public static function current(): self
    {
        $settings = Plugin::getInstance()?->getSettings();

        return $settings instanceof self ? $settings : new self();
    }

    /** @return array<string, list<string|Closure>> */
    #[Override]
    public function getRules(): array
    {
        return [
            'runsPerHour' => ['required', 'integer', 'min:0'],
            'tokensPerDay' => ['required', 'integer', 'min:0'],
            'maxFailures' => ['required', 'integer', 'min:0'],
            'entryCooldownSeconds' => ['required', 'integer', 'min:0'],
            'defaultLoopMaxIterations' => ['required', 'integer', 'min:1'],
            'httpTimeoutSeconds' => ['required', 'integer', 'min:1'],
            'pruneDays' => ['required', 'integer', 'min:0'],
            'queueName' => ['nullable', 'string', 'max:255'],
            'enableMcp' => ['boolean'],
            'allowPrivateUrls' => ['boolean'],
            ...self::alertRules(),
            ...self::queueRules(),
        ];
    }
}
