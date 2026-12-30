<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Data\UserPayload;
use aodihis\craftpipeline\Data\UserUpdateSpec;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\User\Data\UserGroup;
use CraftCms\Cms\User\Elements\User;
use CraftCms\Cms\User\Users;
use Illuminate\Container\Attributes\Scoped;
use InvalidArgumentException;
use RuntimeException;

/**
 * Applies validated profile, custom field, group and status updates to a Craft user.
 */
#[Scoped]
final class UserWriter
{
    public function __construct(
        private readonly FieldNormalizer $normalizer,
        private readonly Users $users,
    ) {}

    /** @return array<string, mixed> */
    public function apply(User $user, UserUpdateSpec $spec): array
    {
        $namesChanged = $this->applyNames($user, $spec->names);

        if ($spec->fields !== []) {
            $user->setFieldValues($this->normalizer->forElement($user, $spec->fields));
        }

        if ($namesChanged || $spec->fields !== []) {
            $this->saveUser($user);
        }

        if ($spec->groups !== null) {
            $this->assignGroups($user, $spec->groups);
        }

        if ($spec->statusAction !== null) {
            $this->applyStatus($user, $spec->statusAction);
        }

        return [
            'userId' => (int) $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'fullName' => $user->fullName,
            'status' => $user->getStatus(),
            'groups' => UserPayload::groupsOf($user),
        ];
    }

    /** @param array{fullName: ?string, firstName: ?string, lastName: ?string} $names */
    private function applyNames(User $user, array $names): bool
    {
        [$full, $first, $last] = [$names['fullName'], $names['firstName'], $names['lastName']];
        $hasParts = $first !== null || $last !== null;

        if ($full === null && !$hasParts) {
            return false;
        }

        $user->fullName = $full;
        $user->firstName = $hasParts ? $first ?? $user->firstName : null;
        $user->lastName = $hasParts ? $last ?? $user->lastName : null;

        return true;
    }

    private function saveUser(User $user): void
    {
        if (!Elements::saveElement($user)) {
            $errors = implode(separator: ' ', array: $user->errors()->all());

            throw new RuntimeException($errors !== '' ? "Failed to save user: {$errors}" : 'Failed to save user.');
        }
    }

    /** @param list<UserGroup> $groups */
    private function assignGroups(User $user, array $groups): void
    {
        $groupIds = array_map(static fn(UserGroup $group): int => (int) $group->id, $groups);

        if (!$this->users->assignUserToGroups((int) $user->id, $groupIds)) {
            throw new RuntimeException('Failed to assign user groups.');
        }

        $user->setGroups($groups);
    }

    private function applyStatus(User $user, string $action): void
    {
        match ($action) {
            'activate' => $this->users->activateUser($user),
            'deactivate' => $this->users->deactivateUser($user),
            'suspend' => $this->users->suspendUser($user),
            'unsuspend' => $this->users->unsuspendUser($user),
            'unlock' => $this->users->unlockUser($user),
            default => throw new InvalidArgumentException("Unsupported user status action: \"{$action}\"."),
        };
    }
}
