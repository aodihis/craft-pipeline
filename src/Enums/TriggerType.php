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

    public function defaultHandle(): string
    {
        return match ($this) {
            self::EntryCreated => 'entry_created',
            self::EntrySaved => 'entry_saved',
            self::EntryRemoved => 'entry_removed',
            self::Schedule => 'schedule',
            self::Manual => 'manual',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::EntryCreated => 'Entry created',
            self::EntrySaved => 'Entry saved',
            self::EntryRemoved => 'Entry removed',
            self::Schedule => 'Schedule',
            self::Manual => 'Manual',
        };
    }
}
