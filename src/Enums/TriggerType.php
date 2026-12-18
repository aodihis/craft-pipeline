<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Enums;

enum TriggerType: string
{
    case EntryCreated = 'entryCreated';
    case EntrySaved = 'entrySaved';
    case EntryRemoved = 'entryRemoved';
    case Schedule = 'schedule';
    case Manual = 'manual';
}
