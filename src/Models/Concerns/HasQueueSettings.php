<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Models\Concerns;

/**
 * Queue worker timeout setting and validation for pipeline jobs.
 */
trait HasQueueSettings
{
    public int $jobTimeoutSeconds = 300;

    public int $maxDelaySeconds = 604_800;

    /** @return array<string, list<string>> */
    protected static function queueRules(): array
    {
        return [
            'jobTimeoutSeconds' => ['required', 'integer', 'min:10', 'max:3600'],
            'maxDelaySeconds' => ['required', 'integer', 'min:1'],
        ];
    }
}
