<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\FieldValueCast;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Data\UserPayload;
use aodihis\craftpipeline\Data\UserQueryCriteria;
use aodihis\craftpipeline\Data\UserQueryScope;
use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\User\Elements\User;
use InvalidArgumentException;

/**
 * Queries users by group, status, admin flag and allowlisted criteria with a required limit.
 */
final class FindUsersStep extends BaseStep
{
    private const int MAX_LIMIT = 1000;

    public function __construct(
        private readonly Twig $twig,
    ) {}

    public static function type(): string
    {
        return 'findUsers';
    }

    public static function label(): string
    {
        return 'Find users';
    }

    public function run(RunContext $context, array $settings): array
    {
        $limit = FieldValueCast::positiveInt($settings['limit'] ?? null) ?? throw new InvalidArgumentException(
            'Limit is required and must be a positive integer.',
        );

        if ($limit > self::MAX_LIMIT) {
            throw new InvalidArgumentException('Limit cannot exceed ' . self::MAX_LIMIT . '.');
        }

        $query = User::find()->limit($limit)->withGroups();

        UserQueryScope::apply($query, $settings);

        foreach (UserQueryCriteria::resolve($settings, $this->twig, $context) as $key => $value) {
            $query->{$key}($this->coerceCriterion($key, $value));
        }

        /** @var list<User> $users */
        $users = $query->all();

        return [
            'users' => array_map(UserPayload::from(...), $users),
            'ids' => array_map(static fn(User $user): int => (int) $user->id, $users),
            'count' => count($users),
        ];
    }

    private function coerceCriterion(string $key, mixed $value): mixed
    {
        return match ($key) {
            'relatedTo' => is_string($value) || is_int($value) ? FieldValueCast::toIds($value) : $value,
            'affiliatedSiteId' => in_array($value, [null, ''], strict: true)
                ? null
                : FieldValueCast::positiveInt($value) ?? throw new InvalidArgumentException(
                    'Affiliated site ID must be a positive integer.',
                ),
            'offset' => in_array($value, [null, ''], strict: true)
                ? null
                : FieldValueCast::nonNegativeInt($value) ?? throw new InvalidArgumentException(
                    'Offset must be a non-negative integer.',
                ),
            default => $value,
        };
    }
}
