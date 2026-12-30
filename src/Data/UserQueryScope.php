<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use CraftCms\Cms\Element\Queries\UserQuery;
use CraftCms\Cms\Support\Facades\UserGroups;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * Applies group, status and admin filters to a Craft user query.
 */
final class UserQueryScope
{
    /** @var list<string> */
    private const array ALLOWED_STATUSES = [
        'active',
        'pending',
        'suspended',
        'locked',
        'inactive',
        'credentialed',
        'any',
    ];

    /**
     * @param UserQuery<User> $query
     * @param array<string, mixed> $settings
     */
    public static function apply(UserQuery $query, array $settings): void
    {
        $groupIds = self::groupIds($settings);

        if ($groupIds !== []) {
            $query->groupId($groupIds);
        }

        $status = self::parseStatus($settings['status'] ?? null);

        if ($status !== null) {
            $query->status($status === 'any' ? null : $status);
        }

        $admin = self::parseAdmin($settings['admin'] ?? null);

        if ($admin !== null) {
            $query->admin($admin);
        }
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<int>
     */
    private static function groupIds(array $settings): array
    {
        $items = array_filter(
            Arr::wrap($settings['groups'] ?? $settings['group'] ?? []),
            static fn(mixed $item): bool => !in_array($item, [null, ''], strict: true),
        );

        $ids = [];

        foreach ($items as $item) {
            $group = UserGroups::resolveGroup($item) ?? throw new InvalidArgumentException('User group must exist.');
            $ids[(int) $group->id] = (int) $group->id;
        }

        return array_values($ids);
    }

    private static function parseStatus(mixed $raw): ?string
    {
        if (in_array($raw, [null, ''], strict: true)) {
            return null;
        }

        $status = is_string($raw) ? trim($raw) : '';

        return in_array($status, self::ALLOWED_STATUSES, strict: true)
            ? $status
            : throw new InvalidArgumentException("Unsupported user status: {$status}.");
    }

    private static function parseAdmin(mixed $raw): ?bool
    {
        if (in_array($raw, [null, ''], strict: true)) {
            return null;
        }

        $parsed = filter_var($raw, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        return is_bool($parsed) ? $parsed : throw new InvalidArgumentException('Admin filter must be a boolean.');
    }
}
