<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Element\ElementHelper;
use CraftCms\Cms\Support\Facades\UserGroups;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Support\Collection;

/**
 * Filters saved users against trigger eligibility, group scope and changed fields.
 */
final class UserTriggerFilter
{
    /** @return list<array{trigger: Trigger, payload: array<string, mixed>}> */
    public static function dispatchesFor(Pipelines $pipelines, User $user): array
    {
        $types = self::typesFor($user);

        return $types === [] ? [] : self::dispatches($pipelines->enabledFor($types), $types, $user);
    }

    /** @return list<TriggerType> */
    private static function typesFor(User $user): array
    {
        if (self::shouldIgnore($user)) {
            return [];
        }

        return $user->firstSave ? [TriggerType::UserCreated, TriggerType::UserSaved] : [TriggerType::UserSaved];
    }

    /**
     * @param Collection<int, Trigger> $triggers
     * @param list<TriggerType> $types
     * @return list<array{trigger: Trigger, payload: array<string, mixed>}>
     */
    private static function dispatches(Collection $triggers, array $types, User $user): array
    {
        if ($triggers->isEmpty()) {
            return [];
        }

        $changed = UserChangedFields::of($user);
        $byType = $triggers->groupBy(static fn(Trigger $trigger): string => $trigger->typeValue());
        $userGroupIds = null;
        $seen = [];
        $result = [];

        foreach ($types as $type) {
            foreach ($byType->get($type->value, []) as $trigger) {
                $pipelineId = (int) $trigger->pipelineId;

                if (array_key_exists($pipelineId, $seen) || !self::matches($trigger, $user, $changed, $userGroupIds)) {
                    continue;
                }

                $seen[$pipelineId] = true;

                $payload = $type === TriggerType::UserSaved
                    ? ['userId' => $user->id, 'changedFields' => $changed]
                    : ['userId' => $user->id];

                $result[] = ['trigger' => $trigger, 'payload' => $payload];
            }
        }

        return $result;
    }

    private static function shouldIgnore(User $user): bool
    {
        return in_array(
            true,
            [
                Chain::fromContext() !== null,
                ElementHelper::isDraftOrRevision($user),
                $user->isProvisionalDraft,
                $user->propagating,
                $user->resaving,
                $user->id === null,
            ],
            strict: true,
        );
    }

    /**
     * @param list<string> $changed
     * @param list<int>|null $userGroupIds
     */
    private static function matches(Trigger $trigger, User $user, array $changed, ?array &$userGroupIds): bool
    {
        return (
            self::matchesGroups($trigger, $user, $userGroupIds) && UserChangedFields::matches($trigger, $user, $changed)
        );
    }

    /** @param list<int>|null $userGroupIds */
    private static function matchesGroups(Trigger $trigger, User $user, ?array &$userGroupIds): bool
    {
        $allowedIds = $trigger->type === TriggerType::UserSaved
            ? FieldValueCast::toIds($trigger->settings['groups'] ?? null)
            : [];

        if ($allowedIds === []) {
            return true;
        }

        $userGroupIds ??= $user->id !== null && Edition::isAtLeast(Edition::Pro)
            ? array_map(intval(...), UserGroups::getGroupsByUserId((int) $user->id)->pluck('id')->all())
            : [];

        return array_intersect($userGroupIds, $allowedIds) !== [];
    }
}
