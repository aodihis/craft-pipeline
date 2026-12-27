<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Enums;

enum RunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Running => 'Running',
            self::Succeeded => 'Succeeded',
            self::Failed => 'Failed',
        };
    }

    public function badgeFill(): string
    {
        return match ($this) {
            self::Queued => 'gray',
            self::Running => 'warning',
            self::Succeeded => 'success',
            self::Failed => 'danger',
        };
    }

    public function isInProgress(): bool
    {
        return $this === self::Queued || $this === self::Running;
    }
}
