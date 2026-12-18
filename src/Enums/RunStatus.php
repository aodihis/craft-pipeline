<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Enums;

enum RunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
