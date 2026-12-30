<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use Closure;
use CraftCms\Cms\Asset\Data\Volume;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Facades\UserGroups;
use CraftCms\Cms\Support\Facades\Volumes;
use CraftCms\Cms\User\Elements\User;
use InvalidArgumentException;

/**
 * Resolves Craft sections, entry types, sites, volumes, user groups and users.
 */
final class CraftRefResolver
{
    public static function toHandle(string $kind, mixed $value): mixed
    {
        return match ($kind) {
            'section' => CraftLookup::section($value)->handle ?? $value,
            'entryType' => CraftLookup::entryType($value)->handle ?? $value,
            'site' => self::site($value)->handle ?? $value,
            'user' => self::userLabel($value),
            'userGroup' => UserGroups::resolveGroup($value)->handle ?? $value,
            'volume' => self::volume($value)->handle ?? $value,
            'pipeline' => PipelineRef::toUid($value),
            default => $value,
        };
    }

    public static function toId(string $kind, mixed $value): int
    {
        $id = match ($kind) {
            'section' => CraftLookup::section($value)?->id,
            'entryType' => CraftLookup::entryType($value)?->id,
            'site' => self::site($value)?->id,
            'volume' => self::volume($value)?->id,
            'user' => self::user($value)?->id,
            'userGroup' => UserGroups::resolveGroup($value)?->id,
            default => null,
        };

        return $id ?? self::missing($kind, $value);
    }

    public static function toVolumeHandle(mixed $value): string
    {
        return self::volume($value)->handle ?? self::missing('volume', $value);
    }

    public static function isBlank(mixed $value): bool
    {
        return is_string($value) ? trim($value) === '' : in_array($value, [null, []], strict: true);
    }

    private static function site(mixed $value): ?Site
    {
        return self::byIdOrHandle($value, Sites::getSiteById(...), Sites::getSiteByHandle(...));
    }

    private static function volume(mixed $value): ?Volume
    {
        return self::byIdOrHandle($value, Volumes::getVolumeById(...), Volumes::getVolumeByHandle(...));
    }

    /**
     * @template T of object
     * @param Closure(int): ?T $byId
     * @param Closure(string): ?T $byHandle
     * @return ?T
     */
    private static function byIdOrHandle(mixed $value, Closure $byId, Closure $byHandle): ?object
    {
        $id = FieldValueCast::positiveInt($value);

        return match (true) {
            $id !== null => $byId($id),
            is_string($value) && trim($value) !== '' => $byHandle(trim($value)),
            default => null,
        };
    }

    private static function user(mixed $value): ?User
    {
        $found = self::byIdOrHandle(
            $value,
            static fn(int $id): ?object => User::find()->id($id)->status(null)->one(),
            static fn(string $key): ?object => (
                User::find()->email($key)->status(null)->one() ?? User::find()->username($key)->status(null)->one()
            ),
        );

        return $found instanceof User ? $found : null;
    }

    private static function userLabel(mixed $value): mixed
    {
        $user = self::user($value);

        return $user->email ?? $user->username ?? $value;
    }

    private static function missing(string $kind, mixed $value): never
    {
        $label = is_scalar($value) ? (string) $value : 'invalid';

        throw new InvalidArgumentException("Unknown {$kind} reference: \"{$label}\".");
    }
}
