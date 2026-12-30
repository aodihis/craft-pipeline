<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Enums;

enum RunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Waiting = 'waiting';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Running => 'Running',
            self::Waiting => 'Waiting',
            self::Succeeded => 'Succeeded',
            self::Failed => 'Failed',
        };
    }

    public function badgeFill(): string
    {
        return match ($this) {
            self::Queued => 'gray',
            self::Running => 'warning',
            self::Waiting => 'sky',
            self::Succeeded => 'success',
            self::Failed => 'danger',
        };
    }

    public function isInProgress(): bool
    {
        return $this === self::Queued || $this === self::Running || $this === self::Waiting;
    }
}
