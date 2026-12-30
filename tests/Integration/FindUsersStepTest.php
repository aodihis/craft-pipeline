<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\UserPayload;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Field\Matrix;
use CraftCms\Cms\Field\PlainText;
use CraftCms\Cms\FieldLayout\FieldLayoutTab;
use CraftCms\Cms\FieldLayout\LayoutElements\CustomField;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\UserGroups;
use CraftCms\Cms\Support\Facades\Users;
use CraftCms\Cms\User\Data\UserGroup;
use CraftCms\Cms\User\Elements\User;

beforeEach(function (): void {
    Edition::set(Edition::Pro);
});

/**
 * Attaches department and Matrix custom fields to the User field layout.
 */
function attach_find_users_fields(): void
{
    $department = Fields::getFieldByHandle('userDepartment') ?? new PlainText([
        'name' => 'Department',
        'handle' => 'userDepartment',
    ]);

    if ($department->id === null) {
        Fields::saveField($department);
    }

    $matrixType = EntryTypes::getEntryTypeByHandle('userNoteBlock') ?? new EntryType([
        'name' => 'User Note Block',
        'handle' => 'userNoteBlock',
    ]);

    if ($matrixType->id === null) {
        EntryTypes::saveEntryType($matrixType);
    }

    $notes = Fields::getFieldByHandle('userNotesMatrix') ?? new Matrix([
        'name' => 'User Notes',
        'handle' => 'userNotesMatrix',
        'entryTypes' => [$matrixType],
    ]);

    if ($notes->id === null) {
        Fields::saveField($notes);
    }

    $layout = Fields::getLayoutByType(User::class);

    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Profile',
            'elements' => [new CustomField($department), new CustomField($notes)],
        ]),
    ]);

    Users::saveLayout($layout);
}

/**
 * Sets up groups and diverse users for FindUsers tests.
 *
 * @return array{
 *     groupA: UserGroup,
 *     groupB: UserGroup,
 *     alice: User,
 *     bob: User,
 *     carol: User,
 *     adminUser: User,
 * }
 */
function find_users_fixture(): array
{
    attach_find_users_fields();

    $groupA = UserGroups::getGroupByHandle('engineering') ?? new UserGroup([
        'name' => 'Engineering',
        'handle' => 'engineering',
    ]);

    if ($groupA->id === null) {
        UserGroups::saveGroup($groupA);
    }

    $groupB = UserGroups::getGroupByHandle('support') ?? new UserGroup([
        'name' => 'Support',
        'handle' => 'support',
    ]);

    if ($groupB->id === null) {
        UserGroups::saveGroup($groupB);
    }

    $alice = new User();
    $alice->username = 'find_alice';
    $alice->email = 'find_alice@example.com';
    $alice->fullName = 'Alice Engineer';
    $alice->active = true;
    $alice->setFieldValue('userDepartment', 'platform');
    Elements::saveElement($alice, runValidation: false);
    Users::assignUserToGroups((int) $alice->id, [(int) $groupA->id]);

    $bob = new User();
    $bob->username = 'find_bob';
    $bob->email = 'find_bob@example.com';
    $bob->fullName = 'Bob Support';
    $bob->active = true;
    $bob->setFieldValue('userDepartment', 'helpdesk');
    Elements::saveElement($bob, runValidation: false);
    Users::assignUserToGroups((int) $bob->id, [(int) $groupB->id]);
    Users::suspendUser($bob);

    $carol = new User();
    $carol->username = 'find_carol';
    $carol->email = 'find_carol@example.com';
    $carol->fullName = 'Carol Inactive';
    $carol->active = false;
    $carol->setFieldValue('userDepartment', 'platform');
    Elements::saveElement($carol, runValidation: false);
    Users::assignUserToGroups((int) $carol->id, [(int) $groupA->id]);

    $adminUser = new User();
    $adminUser->username = 'find_admin';
    $adminUser->email = 'find_admin@example.com';
    $adminUser->fullName = 'Site Admin';
    $adminUser->admin = true;
    $adminUser->active = true;
    $adminUser->setFieldValue('userDepartment', 'ops');
    Elements::saveElement($adminUser, runValidation: false);

    return compact('groupA', 'groupB', 'alice', 'bob', 'carol', 'adminUser');
}

it('finds users by groups, status, admin, allowlisted criteria and custom fields with redacted rows', function (): void {
    [
        'groupA' => $groupA,
        'alice' => $alice,
        'bob' => $bob,
        'carol' => $carol,
        'adminUser' => $adminUser,
    ] = find_users_fixture();

    $pipeline = Pipeline::query()->create([
        'name' => 'Find users queries',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'by_group_and_field',
                'type' => 'findUsers',
                'settings' => [
                    'limit' => 10,
                    'groups' => ['engineering'],
                    'status' => 'active',
                    'criteria' => ['userDepartment' => '{{ "platform" }}'],
                ],
            ],
            [
                'handle' => 'suspended_only',
                'type' => 'findUsers',
                'settings' => [
                    'limit' => 10,
                    'status' => 'suspended',
                ],
            ],
            [
                'handle' => 'admins_only',
                'type' => 'findUsers',
                'settings' => [
                    'limit' => 10,
                    'admin' => true,
                    'criteria' => ['username' => 'find_admin'],
                ],
            ],
            [
                'handle' => 'any_with_offset',
                'type' => 'findUsers',
                'settings' => [
                    'limit' => 2,
                    'groups' => [$groupA->id],
                    'status' => 'any',
                    'admin' => false,
                    'criteriaTwig' => "{ orderBy: 'username asc', offset: 1 }",
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));
    $records = $run->steps()->orderBy('position')->get();

    expect($run->error)
        ->toBeNull()
        ->and($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($records[0]->output['ids'])
        ->toBe([$alice->id])
        ->and($records[0]->output['count'])
        ->toBe(1)
        ->and($records[0]->output['users'][0])
        ->toMatchArray([
            'id' => $alice->id,
            'username' => 'find_alice',
            'email' => 'find_alice@example.com',
            'fullName' => 'Alice Engineer',
            'status' => 'active',
            'admin' => false,
            'userDepartment' => 'platform',
            'groups' => [
                ['id' => $groupA->id, 'handle' => 'engineering', 'name' => 'Engineering'],
            ],
        ])
        ->and($records[1]->output['ids'])
        ->toContain($bob->id)
        ->not
        ->toContain($alice->id)
        ->and($records[2]->output['ids'])
        ->toBe([$adminUser->id])
        ->and($records[3]->output['ids'])
        ->toBe([$carol->id]);

    foreach (UserPayload::SENSITIVE_ATTRIBUTES as $sensitive) {
        expect($records[0]->output['users'][0])->not->toHaveKey($sensitive);
    }
});

it('rejects invalid limits, unknown groups, invalid status/admin and disallowed criteria including can and Matrix fields', function (
    array $settings,
    string $expectedError,
): void {
    find_users_fixture();

    $pipeline = Pipeline::query()->create([
        'name' => 'Invalid FindUsers',
        'enabled' => true,
        'steps' => [['handle' => 'found', 'type' => 'findUsers', 'settings' => $settings]],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toContain($expectedError);
})->with([
    'missing limit' => [[], 'Limit is required and must be a positive integer.'],
    'zero limit' => [['limit' => 0], 'Limit is required and must be a positive integer.'],
    'excessive limit' => [['limit' => 1001], 'Limit cannot exceed 1000.'],
    'unknown group' => [['limit' => 5, 'groups' => ['missingGroup']], 'User group must exist.'],
    'unsupported status' => [['limit' => 5, 'status' => 'deleted'], 'Unsupported user status: deleted.'],
    'non-boolean admin' => [['limit' => 5, 'admin' => 'maybe'], 'Admin filter must be a boolean.'],
    'blocked can criterion' => [
        ['limit' => 5, 'criteria' => ['can' => 'accessCp']],
        'Unsupported user query criterion: can.',
    ],
    'blocked where criterion' => [
        ['limit' => 5, 'criteriaTwig' => "{ where: '1=1' }"],
        'Unsupported user query criterion: where.',
    ],
    'blocked matrix custom field' => [
        ['limit' => 5, 'criteria' => ['userNotesMatrix' => 'test']],
        'Unsupported user query criterion: userNotesMatrix.',
    ],
    'negative offset' => [
        ['limit' => 5, 'criteria' => ['offset' => -1]],
        'Offset must be a non-negative integer.',
    ],
    'invalid affiliatedSiteId' => [
        ['limit' => 5, 'criteria' => ['affiliatedSiteId' => 'bad']],
        'Affiliated site ID must be a positive integer.',
    ],
    'non-object criteriaTwig' => [
        ['limit' => 5, 'criteriaTwig' => '"just-a-string"'],
        'Twig criteria must evaluate to a JSON object.',
    ],
]);
