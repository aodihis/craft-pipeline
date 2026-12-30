<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Support\Facades\UserGroups;
use CraftCms\Cms\User\Data\UserGroup;
use InvalidArgumentException;

/**
 * Resolves user group references for Update user steps while respecting Craft editions.
 */
final class UserGroupResolver
{
    /**
     * @param array<string, mixed> $settings
     * @return list<UserGroup>|null
     */
    public static function resolve(array $settings, RunContext $context, Twig $twig): ?array
    {
        if (!array_key_exists('groups', $settings) || in_array($settings['groups'], [null, ''], strict: true)) {
            return null;
        }

        $raw = $settings['groups'];
        $items = FieldValueCast::unpackList(is_string($raw) ? $twig->render($raw, $context) : $raw);

        if (!Edition::isAtLeast(Edition::Pro)) {
            return $items === []
                ? null
                : throw new InvalidArgumentException('Assigning user groups requires Craft Pro.');
        }

        $resolved = [];

        foreach ($items as $item) {
            $group = self::resolveItem($item, $context, $twig);

            if ($group !== null) {
                $resolved[(int) $group->id] = $group;
            }
        }

        return array_values($resolved);
    }

    private static function resolveItem(mixed $item, RunContext $context, Twig $twig): ?UserGroup
    {
        $value = is_string($item) ? trim($twig->render($item, $context)) : $item;

        if (in_array($value, [null, ''], strict: true)) {
            return null;
        }

        return (
            UserGroups::resolveGroup($value) ?? throw new InvalidArgumentException(
                'Unknown user group: "' . (is_scalar($value) ? (string) $value : 'invalid') . '".',
            )
        );
    }
}
