<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

use aodihis\craftpipeline\Services\Twig;
use CraftCms\Cms\User\Data\UserGroup;
use CraftCms\Cms\User\Elements\User;
use InvalidArgumentException;

/**
 * Validated mutation spec for an Update user step.
 */
final readonly class UserUpdateSpec
{
    /** @var list<string> */
    private const array ALLOWED_STATUS_ACTIONS = ['activate', 'deactivate', 'suspend', 'unsuspend', 'unlock'];

    /** @var list<string> */
    private const array BLOCKED_KEYS = [
        'email',
        'username',
        'admin',
        'permissions',
        'lastLoginDate',
    ];

    /**
     * @param array{fullName: ?string, firstName: ?string, lastName: ?string} $names
     * @param array<string, mixed> $fields
     * @param list<UserGroup>|null $groups
     */
    public function __construct(
        public array $names,
        public array $fields,
        public ?array $groups,
        public ?string $statusAction,
    ) {}

    /** @param array<string, mixed> $settings */
    public static function parse(array $settings, User $user, RunContext $context, Twig $twig): self
    {
        self::assertAllowed($settings);

        return new self(
            names: [
                'fullName' => self::renderOptional($settings['fullName'] ?? null, $context, $twig),
                'firstName' => self::renderOptional($settings['firstName'] ?? null, $context, $twig),
                'lastName' => self::renderOptional($settings['lastName'] ?? null, $context, $twig),
            ],
            fields: is_array($settings['fields'] ?? null) ? $twig->renderValues($settings['fields'], $context) : [],
            groups: UserGroupResolver::resolve($settings, $context, $twig),
            statusAction: self::resolveStatus($settings, $user, $context, $twig),
        );
    }

    /** @param array<string, mixed> $settings */
    private static function assertAllowed(array $settings): void
    {
        $provided = array_keys(array_filter(
            $settings,
            static fn(mixed $value): bool => !in_array($value, [null, ''], strict: true),
        ));

        $blockedKeys = [
            ...self::BLOCKED_KEYS,
            ...UserPayload::SENSITIVE_ATTRIBUTES,
            ...User::HIDDEN_ATTRIBUTES,
        ];

        $fieldKeys = is_array($settings['fields'] ?? null) ? array_keys($settings['fields']) : [];
        $blocked = array_values(array_intersect($blockedKeys, [...$provided, ...$fieldKeys]));

        if ($blocked !== []) {
            throw new InvalidArgumentException("Updating \"{$blocked[0]}\" is not allowed in updateUser.");
        }
    }

    private static function renderOptional(mixed $value, RunContext $context, Twig $twig): ?string
    {
        $rendered = is_string($value) ? trim($twig->render($value, $context)) : '';

        return $rendered !== '' ? $rendered : null;
    }

    /** @param array<string, mixed> $settings */
    private static function resolveStatus(array $settings, User $user, RunContext $context, Twig $twig): ?string
    {
        $action = self::renderOptional($settings['status'] ?? null, $context, $twig);

        if ($action === null) {
            return null;
        }

        if (!in_array($action, self::ALLOWED_STATUS_ACTIONS, strict: true)) {
            throw new InvalidArgumentException("Unsupported user status action: \"{$action}\".");
        }

        if ($user->admin && in_array($action, ['suspend', 'deactivate'], strict: true)) {
            throw new InvalidArgumentException("Cannot {$action} an admin user.");
        }

        return $action;
    }
}
