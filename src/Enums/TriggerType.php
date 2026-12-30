<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Enums;

enum TriggerType: string
{
    case EntryCreated = 'entryCreated';
    case EntrySaved = 'entrySaved';
    case EntryRemoved = 'entryRemoved';
    case AssetSaved = 'assetSaved';
    case UserCreated = 'userCreated';
    case UserSaved = 'userSaved';
    case Schedule = 'schedule';
    case Manual = 'manual';

    public static function resolve(self|string $type): ?self
    {
        return $type instanceof self ? $type : self::tryFrom($type);
    }

    public function defaultHandle(): string
    {
        return match ($this) {
            self::EntryCreated => 'entry_created',
            self::EntrySaved => 'entry_saved',
            self::EntryRemoved => 'entry_removed',
            self::AssetSaved => 'asset_saved',
            self::UserCreated => 'user_created',
            self::UserSaved => 'user_saved',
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
            self::AssetSaved => 'Asset saved',
            self::UserCreated => 'User created',
            self::UserSaved => 'User saved',
            self::Schedule => 'Schedule',
            self::Manual => 'Manual',
        };
    }
}
