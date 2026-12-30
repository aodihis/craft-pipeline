<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\Field\Matrix;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\User\Elements\User;
use InvalidArgumentException;
use RuntimeException;

/**
 * Resolves allowlisted Find users query criteria from step settings.
 */
final class UserQueryCriteria
{
    /** @var list<string> */
    private const array ALLOWED = [
        'id',
        'search',
        'username',
        'email',
        'fullName',
        'firstName',
        'lastName',
        'affiliatedSiteId',
        'relatedTo',
        'dateCreated',
        'dateUpdated',
        'lastLoginDate',
        'orderBy',
        'offset',
    ];

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function resolve(array $settings, Twig $twig, RunContext $context): array
    {
        $twigCriteria = is_string($settings['criteriaTwig'] ?? null) ? trim($settings['criteriaTwig']) : '';

        $values = $twigCriteria !== ''
            ? EntryQueryCriteria::decodeTwig($twigCriteria, $twig, $context)
            : $twig->renderValues(is_array($settings['criteria'] ?? null) ? $settings['criteria'] : [], $context);

        $allowed = [...self::ALLOWED, ...self::userCustomFieldHandles()];

        foreach (array_keys($values) as $key) {
            $name = (string) $key;

            if (!in_array($name, $allowed, strict: true)) {
                throw new InvalidArgumentException("Unsupported user query criterion: {$name}.");
            }
        }

        return $values;
    }

    /** @return list<string> */
    private static function userCustomFieldHandles(): array
    {
        try {
            $fields = Fields::getLayoutByType(User::class)->getCustomFields();
        } catch (RuntimeException) {
            return [];
        }

        $handles = [];

        foreach ($fields as $field) {
            $handle = (string) $field->handle;

            if ($handle !== '' && !$field instanceof Matrix) {
                $handles[] = $handle;
            }
        }

        return $handles;
    }
}
