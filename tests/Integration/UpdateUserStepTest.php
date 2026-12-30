<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\UserPayload;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Field\Lightswitch;
use CraftCms\Cms\Field\PlainText;
use CraftCms\Cms\FieldLayout\FieldLayoutTab;
use CraftCms\Cms\FieldLayout\LayoutElements\CustomField;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\UserGroups;
use CraftCms\Cms\Support\Facades\Users;
use CraftCms\Cms\User\Data\UserGroup;
use CraftCms\Cms\User\Elements\User;
use CraftCms\Cms\User\Models\User as UserModel;

beforeEach(function (): void {
    Edition::set(Edition::Pro);
});

/**
 * Prepares custom fields and user groups for UpdateUserStep tests.
 *
 * @return array{groupA: UserGroup, groupB: UserGroup}
 */
function update_user_fixture(): array
{
    $bio = Fields::getFieldByHandle('userBio') ?? new PlainText(['name' => 'Bio', 'handle' => 'userBio']);

    if ($bio->id === null) {
        Fields::saveField($bio);
    }

    $verified = Fields::getFieldByHandle('userVerified') ?? new Lightswitch([
        'name' => 'Verified',
        'handle' => 'userVerified',
    ]);

    if ($verified->id === null) {
        Fields::saveField($verified);
    }

    $layout = Fields::getLayoutByType(User::class);

    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Profile',
            'elements' => [new CustomField($bio), new CustomField($verified)],
        ]),
    ]);

    Users::saveLayout($layout);

    $groupA = UserGroups::getGroupByHandle('betaTesters') ?? new UserGroup([
        'name' => 'Beta Testers',
        'handle' => 'betaTesters',
    ]);

    if ($groupA->id === null) {
        UserGroups::saveGroup($groupA);
    }

    $groupB = UserGroups::getGroupByHandle('contributors') ?? new UserGroup([
        'name' => 'Contributors',
        'handle' => 'contributors',
    ]);

    if ($groupB->id === null) {
        UserGroups::saveGroup($groupB);
    }

    return compact('groupA', 'groupB');
}

/**
 * Creates a saved user for UpdateUserStep tests.
 */
function make_updatable_user(string $username, bool $admin = false, bool $active = true): User
{
    $user = new User();
    $user->username = $username;
    $user->email = $username . '@example.com';
    $user->fullName = 'Grace Hopper';
    $user->admin = $admin;
    $user->active = $active;

    expect(Elements::saveElement($user, runValidation: false))->toBeTrue();

    return $user;
}

it('updates fullName and firstName/lastName cleanly with HasNames handling, custom fields and groups', function (): void {
    ['groupA' => $groupA, 'groupB' => $groupB] = update_user_fixture();
    $user = make_updatable_user('upd_grace');
    Users::assignUserToGroups((int) $user->id, [(int) $groupA->id]);

    $pipelineFull = Pipeline::query()->create([
        'name' => 'Update fullName and groups',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'edit',
                'type' => 'updateUser',
                'settings' => [
                    'user' => (string) $user->id,
                    'fullName' => 'Katherine Johnson',
                    'groups' => [$groupB->handle],
                    'fields' => [
                        'userBio' => 'Orbital mechanics',
                        'userVerified' => 'yes',
                    ],
                ],
            ],
        ],
    ]);

    $run1 = app(Runner::class)->run($pipelineFull->triggers()->create(['type' => TriggerType::Manual]));
    $output1 = $run1->steps()->firstOrFail()->output;
    $reloaded1 = User::find()->id($user->id)->status(null)->withGroups()->one();

    expect($run1->error)
        ->toBeNull()
        ->and($run1->status)
        ->toBe(RunStatus::Succeeded)
        ->and($reloaded1->fullName)
        ->toBe('Katherine Johnson')
        ->and($reloaded1->firstName)
        ->toBe('Katherine')
        ->and($reloaded1->lastName)
        ->toBe('Johnson')
        ->and($reloaded1->getFieldValue('userBio'))
        ->toBe('Orbital mechanics')
        ->and($reloaded1->getFieldValue('userVerified'))
        ->toBeTrue()
        ->and($output1)
        ->toBe([
            'userId' => $user->id,
            'username' => 'upd_grace',
            'email' => 'upd_grace@example.com',
            'fullName' => 'Katherine Johnson',
            'status' => 'active',
            'groups' => [
                ['id' => $groupB->id, 'handle' => 'contributors', 'name' => 'Contributors'],
            ],
        ]);

    $pipelineParts = Pipeline::query()->create([
        'name' => 'Update firstName/lastName and clear groups',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'edit_parts',
                'type' => 'updateUser',
                'settings' => [
                    'user' => '{{ ' . $user->id . ' }}',
                    'firstName' => 'Margaret',
                    'lastName' => 'Hamilton',
                    'groups' => [],
                ],
            ],
        ],
    ]);

    $run2 = app(Runner::class)->run($pipelineParts->triggers()->create(['type' => TriggerType::Manual]));
    $reloaded2 = User::find()->id($user->id)->status(null)->withGroups()->one();

    expect($run2->status)
        ->toBe(RunStatus::Succeeded)
        ->and($reloaded2->fullName)
        ->toBe('Margaret Hamilton')
        ->and($reloaded2->firstName)
        ->toBe('Margaret')
        ->and($reloaded2->lastName)
        ->toBe('Hamilton')
        ->and($reloaded2->getGroups())
        ->toBe([]);
});

it('executes activate, deactivate, suspend, unsuspend and unlock via Craft Users service', function (): void {
    $user = make_updatable_user('status_target', admin: false, active: false);

    $runner = app(Runner::class);

    $runAction = static function (int $userId, string $action) use ($runner): array {
        $pipeline = Pipeline::query()->create([
            'name' => 'Status ' . $action,
            'enabled' => true,
            'steps' => [
                [
                    'handle' => 'act',
                    'type' => 'updateUser',
                    'settings' => ['user' => $userId, 'status' => $action],
                ],
            ],
        ]);

        $run = $runner->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
        expect($run->error)->toBeNull()->and($run->status)->toBe(RunStatus::Succeeded);

        return $run->steps()->firstOrFail()->output;
    };

    expect($runAction((int) $user->id, action: 'activate')['status'])->toBe('active');
    expect($runAction((int) $user->id, action: 'suspend')['status'])->toBe('suspended');
    expect($runAction((int) $user->id, action: 'unsuspend')['status'])->toBe('active');
    expect($runAction((int) $user->id, action: 'deactivate')['status'])->toBe('inactive');

    UserModel::query()->where('id', $user->id)->update(['locked' => true, 'lockoutDate' => now()]);
    $runAction((int) $user->id, action: 'unlock');

    $unlocked = User::find()->id($user->id)->status(null)->one();
    expect($unlocked->locked)->toBeFalse();
});

it('refuses to suspend or deactivate admin users in both live and dry-run modes', function (string $action): void {
    $admin = make_updatable_user('protected_admin_' . $action, admin: true, active: true);

    $pipeline = Pipeline::query()->create([
        'name' => 'Admin guard ' . $action,
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'guard',
                'type' => 'updateUser',
                'settings' => ['user' => $admin->id, 'status' => $action],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $runner = app(Runner::class);

    $dry = $runner->dryRun($trigger);
    $live = $runner->run($trigger);
    $reloaded = User::find()->id($admin->id)->status(null)->one();

    expect($dry->status)
        ->toBe(RunStatus::Failed)
        ->and($dry->error)
        ->toBe("Cannot {$action} an admin user.")
        ->and($live->status)
        ->toBe(RunStatus::Failed)
        ->and($live->error)
        ->toBe("Cannot {$action} an admin user.")
        ->and($reloaded->active)
        ->toBeTrue()
        ->and($reloaded->suspended)
        ->toBeFalse();
})->with(['suspend', 'deactivate']);

it('strictly blocks privileged and sensitive keys in settings and fields', function (
    string $blocked,
    mixed $value,
    string $location,
): void {
    $user = make_updatable_user('blocked_' . $blocked);
    $extra = $location === 'fields' ? ['fields' => [$blocked => $value]] : [$blocked => $value];

    $pipeline = Pipeline::query()->create([
        'name' => 'Blocked ' . $blocked,
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'bad',
                'type' => 'updateUser',
                'settings' => ['user' => $user->id, ...$extra],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));

    expect($run->status)
        ->toBe(RunStatus::Failed)
        ->and($run->error)
        ->toBe("Updating \"{$blocked}\" is not allowed in updateUser.");
})->with([
    'email' => ['email', 'hijack@example.com', 'root'],
    'username' => ['username', 'hijacked', 'root'],
    'password' => ['password', 'x', 'root'],
    'newPassword' => ['newPassword', 'x', 'root'],
    'currentPassword' => ['currentPassword', 'x', 'root'],
    'admin' => ['admin', true, 'root'],
    'permissions' => ['permissions', ['accessCp'], 'root'],
    'lockoutDate' => ['lockoutDate', '2026-01-01', 'root'],
    'verificationCode' => ['verificationCode', 'token', 'root'],
    'password in fields' => ['password', 'x', 'fields'],
]);

it('previews updateUser in dry-run mode without writing any DB changes and handles Solo/Team editions gracefully', function (): void {
    ['groupA' => $groupA, 'groupB' => $groupB] = update_user_fixture();
    $user = make_updatable_user('dry_preview_user', admin: false, active: true);
    Users::assignUserToGroups((int) $user->id, [(int) $groupA->id]);

    $pipeline = Pipeline::query()->create([
        'name' => 'Dry run preview',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'edit',
                'type' => 'updateUser',
                'settings' => [
                    'user' => $user->id,
                    'fullName' => 'Preview Name',
                    'groups' => [$groupB->id],
                    'status' => 'suspend',
                    'fields' => ['userBio' => 'Preview bio'],
                ],
            ],
        ],
    ]);

    $dry = app(Runner::class)->dryRun($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $preview = $dry->steps()->firstOrFail()->output;
    $reloaded = User::find()->id($user->id)->status(null)->withGroups()->one();

    expect($dry->status)
        ->toBe(RunStatus::Succeeded)
        ->and($preview)
        ->toBe([
            'dryRun' => true,
            'userId' => $user->id,
            'username' => 'dry_preview_user',
            'email' => 'dry_preview_user@example.com',
            'fullName' => 'Preview Name',
            'status' => 'suspended',
            'groups' => [
                ['id' => $groupB->id, 'handle' => 'contributors', 'name' => 'Contributors'],
            ],
            'fields' => ['userBio' => 'Preview bio'],
        ])
        ->and($reloaded->fullName)
        ->toBe('Grace Hopper')
        ->and($reloaded->suspended)
        ->toBeFalse()
        ->and(array_map(static fn(UserGroup $g): int => (int) $g->id, $reloaded->getGroups()))
        ->toBe([(int) $groupA->id]);

    Edition::set(Edition::Solo);

    $soloNoOp = Pipeline::query()->create([
        'name' => 'Solo empty groups',
        'enabled' => true,
        'steps' => [
            ['handle' => 'ok', 'type' => 'updateUser', 'settings' => ['user' => $user->id, 'groups' => []]],
        ],
    ]);

    $soloFail = Pipeline::query()->create([
        'name' => 'Solo assign groups',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'fail',
                'type' => 'updateUser',
                'settings' => ['user' => $user->id, 'groups' => [$groupB->id]],
            ],
        ],
    ]);

    $okRun = app(Runner::class)->run($soloNoOp->triggers()->create(['type' => TriggerType::Manual]));
    $failRun = app(Runner::class)->run($soloFail->triggers()->create(['type' => TriggerType::Manual]));

    expect($okRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and($failRun->status)
        ->toBe(RunStatus::Failed)
        ->and($failRun->error)
        ->toBe('Assigning user groups requires Craft Pro.');
});

it('rejects missing, invalid or unknown target users and unknown groups or status actions', function (
    array $settings,
    string $expectedError,
): void {
    $user = make_updatable_user('err_target_' . substr(md5(json_encode($settings)), offset: 0, length: 6));

    $resolved = array_map(static fn(mixed $val): mixed => $val === '__USER__' ? $user->id : $val, $settings);

    $pipeline = Pipeline::query()->create([
        'name' => 'Invalid update',
        'enabled' => true,
        'steps' => [['handle' => 'bad', 'type' => 'updateUser', 'settings' => $resolved]],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toContain($expectedError);
})->with([
    'missing target' => [[], 'Target user ID is required.'],
    'invalid target id' => [['user' => 'abc'], 'Target user ID must be a positive integer.'],
    'unknown target user' => [['user' => 999_999], 'User #999999 was not found.'],
    'unknown group' => [['user' => '__USER__', 'groups' => ['noSuchGroup']], 'Unknown user group: "noSuchGroup".'],
    'unsupported status' => [
        ['user' => '__USER__', 'status' => 'delete'],
        'Unsupported user status action: "delete".',
    ],
]);

it('sanitizes raw User payloads on hydration and previews firstName/lastName and unsuspend accurately', function (): void {
    $user = make_updatable_user('preview_unsuspend', admin: false, active: true);
    Users::suspendUser($user);

    $hydrated = UserPayload::hydrate(['user' => $user], TriggerType::UserSaved);

    expect($hydrated['changedFields'])
        ->toBe([])
        ->and($hydrated['user']['username'])
        ->toBe('preview_unsuspend')
        ->and($hydrated['user'])
        ->not->toHaveKey('password');

    $pipeline = Pipeline::query()->create([
        'name' => 'Preview firstName and unsuspend',
        'enabled' => false,
        'steps' => [
            [
                'handle' => 'edit',
                'type' => 'updateUser',
                'settings' => [
                    'user' => $user->id,
                    'firstName' => 'Janet',
                    'status' => 'unsuspend',
                ],
            ],
        ],
    ]);

    $dry = app(Runner::class)->dryRun($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $preview = $dry->steps()->firstOrFail()->output;

    expect($dry->status)
        ->toBe(RunStatus::Succeeded)
        ->and($preview['fullName'])
        ->toBe('Janet Hopper')
        ->and($preview['status'])
        ->toBe('active');
});

it('keeps existing user names when name settings are whitespace or render empty via Twig', function (): void {
    $user = make_updatable_user('keep_name_user');

    $pipeline = Pipeline::query()->create([
        'name' => 'Blank rendered name',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'edit',
                'type' => 'updateUser',
                'settings' => [
                    'user' => $user->id,
                    'fullName' => '{{ "" }}',
                    'firstName' => '   ',
                ],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $runner = app(Runner::class);

    $dry = $runner->dryRun($trigger);
    $live = $runner->run($trigger);
    $reloaded = User::find()->id($user->id)->status(null)->one();

    expect($dry->status)
        ->toBe(RunStatus::Succeeded)
        ->and($dry->steps()->firstOrFail()->output['fullName'])
        ->toBe('Grace Hopper')
        ->and($live->status)
        ->toBe(RunStatus::Succeeded)
        ->and($reloaded->fullName)
        ->toBe('Grace Hopper')
        ->and($reloaded->firstName)
        ->toBe('Grace')
        ->and($reloaded->lastName)
        ->toBe('Hopper');
});
