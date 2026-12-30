<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Trigger;
use CraftCms\Cms\User\Elements\User;

/**
 * Extracts and matches non-sensitive dirty attributes and fields on a saved user.
 */
final class UserChangedFields
{
    private const array FIRST_SAVE_ATTRIBUTES = ['username', 'email', 'fullName', 'firstName', 'lastName'];

    /** @return list<string> */
    public static function of(User $user): array
    {
        $fields = [...$user->getDirtyAttributes(), ...$user->getDirtyFields()];

        if ($user->firstSave) {
            array_push($fields, ...array_filter(
                self::FIRST_SAVE_ATTRIBUTES,
                static fn(string $attribute): bool => (string) $user->{$attribute} !== '',
            ));
        }

        return array_values(array_unique(array_filter(
            $fields,
            static fn(mixed $handle): bool => (
                is_string($handle)
                && $handle !== ''
                && !UserPayload::isSensitiveAttribute($handle)
            ),
        )));
    }

    /** @param list<string> $changed */
    public static function matches(Trigger $trigger, User $user, array $changed): bool
    {
        $required = $trigger->type === TriggerType::UserSaved
            ? ChangedFields::normalize($trigger->settings['changedFields'] ?? null)
            : [];

        if ($required === []) {
            return true;
        }

        return array_any(
            $required,
            static fn(string $handle): bool => (
                !UserPayload::isSensitiveAttribute($handle)
                && (
                    in_array($handle, $changed, strict: true)
                    || $user->isAttributeDirty($handle)
                    || $user->isFieldDirty($handle)
                )
            ),
        );
    }
}
