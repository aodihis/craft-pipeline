<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use CraftCms\Cms\User\Data\UserGroup;
use CraftCms\Cms\User\Elements\User;

/**
 * Builds the dry-run preview output for an Update user step without writing to Craft.
 */
final class UserUpdatePreview
{
    /** @return array<string, mixed> */
    public static function for(User $user, UserUpdateSpec $spec): array
    {
        $groups = $spec->groups !== null
            ? array_map(static fn(UserGroup $group): array => [
                'id' => (int) $group->id,
                'handle' => (string) $group->handle,
                'name' => (string) $group->name,
            ], $spec->groups)
            : UserPayload::groupsOf($user);

        return [
            'dryRun' => true,
            'userId' => (int) $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'fullName' => self::fullName($user, $spec->names),
            'status' => self::status($user, $spec->statusAction),
            'groups' => $groups,
            'fields' => $spec->fields,
        ];
    }

    /** @param array{fullName: ?string, firstName: ?string, lastName: ?string} $names */
    private static function fullName(User $user, array $names): ?string
    {
        if ($names['fullName'] !== null) {
            return $names['fullName'];
        }

        if ($names['firstName'] === null && $names['lastName'] === null) {
            return $user->fullName;
        }

        $first = $names['firstName'] ?? $user->firstName ?? '';
        $last = $names['lastName'] ?? $user->lastName ?? '';
        $combined = trim("{$first} {$last}");

        return $combined !== '' ? $combined : null;
    }

    private static function status(User $user, ?string $action): string
    {
        return match ($action) {
            'activate' => User::STATUS_ACTIVE,
            'deactivate' => User::STATUS_INACTIVE,
            'suspend' => User::STATUS_SUSPENDED,
            'unsuspend' => match (true) {
                $user->pending => User::STATUS_PENDING,
                $user->active => User::STATUS_ACTIVE,
                default => User::STATUS_INACTIVE,
            },
            default => $user->getStatus(),
        };
    }
}
