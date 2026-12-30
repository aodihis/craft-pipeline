<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use CraftCms\Cms\User\Elements\User;
use DateTimeInterface;

/**
 * Serializes a Craft user into a sanitized, allowlisted array safe for Twig and logs.
 */
final class UserPayload
{
    /** @var list<string> */
    public const array SENSITIVE_ATTRIBUTES = [
        'password',
        'newPassword',
        'currentPassword',
        'remember_token',
        'unverifiedEmail',
        'lastLoginAttemptIp',
        'invalidLoginCount',
        'lastInvalidLoginDate',
        'invalidLoginWindowStart',
        'lockoutDate',
        'passwordResetRequired',
        'lastPasswordChangeDate',
        'verificationCode',
        'verificationCodeIssuedDate',
    ];

    /** @var list<string> */
    private const array CORE_KEYS = [
        'id',
        'uid',
        'username',
        'email',
        'name',
        'fullName',
        'firstName',
        'lastName',
        'status',
        'active',
        'pending',
        'suspended',
        'locked',
        'admin',
        'affiliatedSiteId',
        'groups',
        'dateCreated',
        'dateUpdated',
    ];

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function hydrate(array $payload, TriggerType $type): array
    {
        $merged = $type === TriggerType::UserSaved ? ['changedFields' => [], ...$payload] : $payload;
        $user = self::resolveHydratedUser($merged);

        if ($user instanceof User) {
            $merged['user'] = self::from($user);
        }

        return $merged;
    }

    /** @return array<string, mixed> */
    public static function from(User $user): array
    {
        return [
            'id' => $user->id !== null ? (int) $user->id : null,
            'uid' => $user->uid,
            'username' => $user->username,
            'email' => $user->email,
            'name' => $user->getName(),
            'fullName' => $user->fullName,
            'firstName' => $user->firstName,
            'lastName' => $user->lastName,
            'status' => $user->getStatus(),
            'active' => $user->active,
            'pending' => $user->pending,
            'suspended' => $user->suspended,
            'locked' => $user->locked,
            'admin' => $user->admin,
            'affiliatedSiteId' => $user->affiliatedSiteId,
            'groups' => self::groupsOf($user),
            'dateCreated' => $user->dateCreated?->format(DateTimeInterface::ATOM),
            'dateUpdated' => $user->dateUpdated?->format(DateTimeInterface::ATOM),
            ...FieldValueSerializer::customFields($user, [
                ...self::CORE_KEYS,
                ...self::SENSITIVE_ATTRIBUTES,
                ...User::HIDDEN_ATTRIBUTES,
            ]),
        ];
    }

    /** @return list<array{id: int, handle: string, name: string}> */
    public static function groupsOf(User $user): array
    {
        $groups = [];

        foreach ($user->getGroups() as $group) {
            if ($group->id === null) {
                continue;
            }

            $groups[] = [
                'id' => (int) $group->id,
                'handle' => (string) $group->handle,
                'name' => (string) $group->name,
            ];
        }

        return $groups;
    }

    public static function isSensitiveAttribute(string $attribute): bool
    {
        return (
            in_array($attribute, self::SENSITIVE_ATTRIBUTES, strict: true)
            || in_array($attribute, User::HIDDEN_ATTRIBUTES, strict: true)
        );
    }

    /** @param array<string, mixed> $payload */
    private static function resolveHydratedUser(array $payload): ?User
    {
        $existing = $payload['user'] ?? null;

        if ($existing instanceof User) {
            return $existing;
        }

        $userId = $existing === null ? FieldValueCast::positiveInt($payload['userId'] ?? null) : null;
        $user = $userId !== null ? User::find()->id($userId)->status(null)->withGroups()->one() : null;

        return $user instanceof User ? $user : null;
    }
}
