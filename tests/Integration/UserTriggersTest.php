<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\UserPayload;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\DryRunController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Field\Checkboxes;
use CraftCms\Cms\Field\Dropdown;
use CraftCms\Cms\Field\PlainText;
use CraftCms\Cms\FieldLayout\FieldLayoutTab;
use CraftCms\Cms\FieldLayout\LayoutElements\CustomField;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\UserGroups;
use CraftCms\Cms\Support\Facades\Users;
use CraftCms\Cms\User\Data\UserGroup;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    Edition::set(Edition::Pro);
    Settings::current()->entryCooldownSeconds = 0;
});

afterEach(function (): void {
    Settings::current()->entryCooldownSeconds = new Settings()->entryCooldownSeconds;
});

/**
 * Creates a Craft user group and returns it.
 */
function make_user_group(string $handle, ?string $name = null): UserGroup
{
    $existing = UserGroups::getGroupByHandle($handle);

    if ($existing instanceof UserGroup) {
        return $existing;
    }

    $group = new UserGroup([
        'name' => $name ?? ucfirst($handle),
        'handle' => $handle,
    ]);

    expect(UserGroups::saveGroup($group))->toBeTrue();

    return $group;
}

/**
 * Attaches custom fields to the User field layout.
 */
function attach_user_custom_fields(): void
{
    $company = Fields::getFieldByHandle('userCompany') ?? new PlainText([
        'name' => 'Company',
        'handle' => 'userCompany',
    ]);

    if ($company->id === null) {
        Fields::saveField($company);
    }

    $tier = Fields::getFieldByHandle('userTier') ?? new Dropdown([
        'name' => 'Tier',
        'handle' => 'userTier',
        'options' => [
            ['label' => 'Free', 'value' => 'free', 'default' => false],
            ['label' => 'Pro', 'value' => 'pro', 'default' => false],
        ],
    ]);

    if ($tier->id === null) {
        Fields::saveField($tier);
    }

    $topics = Fields::getFieldByHandle('userTopics') ?? new Checkboxes([
        'name' => 'Topics',
        'handle' => 'userTopics',
        'options' => [
            ['label' => 'News', 'value' => 'news', 'default' => false],
            ['label' => 'Alerts', 'value' => 'alerts', 'default' => false],
        ],
    ]);

    if ($topics->id === null) {
        Fields::saveField($topics);
    }

    $layout = Fields::getLayoutByType(User::class);

    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Profile',
            'elements' => [new CustomField($company), new CustomField($tier), new CustomField($topics)],
        ]),
    ]);

    Users::saveLayout($layout);
}

/**
 * Creates a saved Craft user for trigger tests.
 */
function make_trigger_user(string $username, ?string $fullName = null, bool $active = true): User
{
    $user = new User();
    $user->username = $username;
    $user->email = $username . '@example.com';
    $user->fullName = $fullName;
    $user->active = $active;

    expect(Elements::saveElement($user, runValidation: false))->toBeTrue();

    return $user;
}

it('fires userCreated once on first save and userSaved on create and updates with redacted payload and custom fields', function (): void {
    attach_user_custom_fields();
    $editors = make_user_group('editors', name: 'Editors');

    $created = Pipeline::query()->create([
        'name' => 'On User Created',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'keys',
                'type' => 'transform',
                'settings' => [
                    'value' => '{{ user_created.data.user|keys|join(",") }}',
                ],
            ],
            [
                'handle' => 'profile',
                'type' => 'transform',
                'settings' => [
                    'value' => '{{ user_created.data.user.id }}|{{ user_created.data.user.username }}|{{ user_created.data.user.email }}|{{ user_created.data.user.name }}|{{ user_created.data.user.fullName }}|{{ user_created.data.user.firstName }}|{{ user_created.data.user.lastName }}|{{ user_created.data.user.status }}|{{ user_created.data.user.userCompany }}|{{ user_created.data.user.userTier }}|{{ user_created.data.user.userTopics|join(",") }}',
                ],
            ],
        ],
    ]);

    $created->triggers()->create(['type' => TriggerType::UserCreated]);

    $saved = Pipeline::query()->create([
        'name' => 'On User Saved',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'capture',
                'type' => 'transform',
                'settings' => [
                    'value' => '{{ user_saved.data.user.fullName }}|{{ user_saved.data.user.userCompany }}|{{ user_saved.data.user.userTier }}|{{ user_saved.data.user.userTopics|join(",") }}|{{ user_saved.data.user.groups|column("handle")|join(",") }}',
                ],
            ],
        ],
    ]);

    $saved->triggers()->create(['type' => TriggerType::UserSaved]);

    $user = new User();
    $user->username = 'ada';
    $user->email = 'ada@example.com';
    $user->fullName = 'Ada Lovelace';
    $user->active = true;
    $user->setFieldValue('userCompany', 'Analytical Engines');
    $user->setFieldValue('userTier', 'pro');
    $user->setFieldValue('userTopics', ['news', 'alerts']);
    Elements::saveElement($user, runValidation: false);

    Users::assignUserToGroups((int) $user->id, [(int) $editors->id]);

    $fresh = User::find()->id($user->id)->status(null)->one();
    $fresh->fullName = 'Augusta Ada';
    $fresh->firstName = null;
    $fresh->lastName = null;
    Elements::saveElement($fresh, runValidation: false);

    $createdRun = $created->runs()->firstOrFail();
    $createdSteps = $createdRun->steps()->orderBy('position')->get();
    $exposedKeys = explode(',', (string) $createdSteps[0]->output['data']);
    $savedLatest = $saved->runs()->latest('id')->firstOrFail()->steps()->firstOrFail()->output['data'];

    expect($createdRun->error)
        ->toBeNull()
        ->and($created->runs()->count())
        ->toBe(1)
        ->and($saved->runs()->count())
        ->toBe(2)
        ->and($createdSteps[1]->output['data'])
        ->toBe(
            "{$user->id}|ada|ada@example.com|Ada Lovelace|Ada Lovelace|Ada|Lovelace|active|Analytical Engines|pro|news,alerts",
        )
        ->and($exposedKeys)
        ->toContain('id', 'uid', 'username', 'email', 'fullName', 'firstName', 'lastName', 'groups', 'userCompany')
        ->and($savedLatest)
        ->toBe('Augusta Ada|Analytical Engines|pro|news,alerts|editors');

    foreach (UserPayload::SENSITIVE_ATTRIBUTES as $sensitive) {
        expect($exposedKeys)->not->toContain($sensitive);
    }
});

it('filters userSaved by groups and changedFields while stripping sensitive attributes', function (): void {
    attach_user_custom_fields();
    $vip = make_user_group('vip', name: 'VIP');
    $members = make_user_group('members', name: 'Members');

    $vipWatcher = Pipeline::query()->create([
        'name' => 'VIP fullName watcher',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'capture',
                'type' => 'transform',
                'settings' => ['value' => '{{ user_saved.data.changedFields|join(",") }}'],
            ],
        ],
    ]);

    $vipWatcher
        ->triggers()
        ->create([
            'type' => TriggerType::UserSaved,
            'settings' => [
                'groups' => [$vip->id],
                'changedFields' => ['fullName', 'userCompany'],
            ],
        ]);

    $secretWatcher = Pipeline::query()->create([
        'name' => 'Sensitive watcher',
        'enabled' => true,
        'steps' => [['handle' => 'capture', 'type' => 'transform', 'settings' => ['value' => 'fired']]],
    ]);

    $secretWatcher
        ->triggers()
        ->create([
            'type' => TriggerType::UserSaved,
            'settings' => ['changedFields' => ['password', 'invalidLoginCount']],
        ]);

    $vipUser = make_trigger_user('vip_alice', fullName: 'Alice One');
    $memberUser = make_trigger_user('member_bob', fullName: 'Bob One');

    Users::assignUserToGroups((int) $vipUser->id, [(int) $vip->id]);
    Users::assignUserToGroups((int) $memberUser->id, [(int) $members->id]);

    expect($vipWatcher->runs()->count())->toBe(0);

    $reloadMember = User::find()->id($memberUser->id)->status(null)->one();
    $reloadMember->fullName = 'Bob Two';
    $reloadMember->firstName = null;
    $reloadMember->lastName = null;
    Elements::saveElement($reloadMember, runValidation: false);

    expect($vipWatcher->runs()->count())->toBe(0);

    $reloadVip = User::find()->id($vipUser->id)->status(null)->one();
    $reloadVip->newPassword = bin2hex(random_bytes(12));
    $reloadVip->fullName = 'Alice Two';
    $reloadVip->firstName = null;
    $reloadVip->lastName = null;
    Elements::saveElement($reloadVip, runValidation: false);

    $changedFieldsText = $vipWatcher->runs()->latest('id')->firstOrFail()->steps()->firstOrFail()->output['data'];

    expect($vipWatcher->runs()->count())
        ->toBe(1)
        ->and($secretWatcher->runs()->count())
        ->toBe(0)
        ->and($changedFieldsText)
        ->toContain('fullName')
        ->not->toContain('password')
        ->not->toContain('lastPasswordChangeDate');
});

it('ignores resaving, propagating and active chain saves to prevent infinite loops', function (): void {
    $createdUpdater = Pipeline::query()->create([
        'name' => 'Enrich created user',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'rename',
                'type' => 'updateUser',
                'settings' => ['fullName' => 'Welcomed {{ user_created.data.user.username }}'],
            ],
        ],
    ]);

    $createdUpdater->triggers()->create(['type' => TriggerType::UserCreated]);

    $savedWatcher = Pipeline::query()->create([
        'name' => 'Count user saves',
        'enabled' => true,
        'steps' => [[
            'handle' => 'echo',
            'type' => 'transform',
            'settings' => ['value' => '{{ user_saved.data.user.id }}'],
        ]],
    ]);

    $savedWatcher->triggers()->create(['type' => TriggerType::UserSaved]);

    $user = make_trigger_user('chained_user', fullName: 'Initial');

    expect($createdUpdater->runs()->count())
        ->toBe(1)
        ->and($savedWatcher->runs()->count())
        ->toBe(1)
        ->and(User::find()->id($user->id)->status(null)->one()->fullName)
        ->toBe('Welcomed chained_user');

    $fresh = User::find()->id($user->id)->status(null)->one();
    $fresh->resaving = true;
    $fresh->fullName = 'Resaved';
    Elements::saveElement($fresh, runValidation: false);

    $fresh->resaving = false;
    $fresh->propagating = true;
    $fresh->fullName = 'Propagated';
    Elements::saveElement($fresh, runValidation: false);

    expect($savedWatcher->runs()->count())->toBe(1);
});

it('enforces per-user debounce, active-run lock and transaction rollback safety in LoopGuard', function (): void {
    Settings::current()->entryCooldownSeconds = 10;

    $watcher = Pipeline::query()->create([
        'name' => 'Debounced user watcher',
        'enabled' => true,
        'steps' => [[
            'handle' => 'echo',
            'type' => 'transform',
            'settings' => ['value' => '{{ user_saved.data.user.username }}'],
        ]],
    ]);

    $watcher->triggers()->create(['type' => TriggerType::UserSaved]);

    $first = make_trigger_user('rapid_one', fullName: 'Rapid One');
    $second = make_trigger_user('rapid_two', fullName: 'Rapid Two');

    expect($watcher->runs()->count())->toBe(2);

    $firstReloaded = User::find()->id($first->id)->status(null)->one();
    $firstReloaded->fullName = 'Rapid One Again';
    Elements::saveElement($firstReloaded, runValidation: false);

    expect($watcher->runs()->count())->toBe(2);

    $this->travel(11)->seconds();

    expect(static function () use ($first): void {
        DB::transaction(static function () use ($first): void {
            $u = User::find()->id($first->id)->status(null)->one();
            $u->fullName = 'Rolled back';
            Elements::saveElement($u, runValidation: false);

            throw new RuntimeException('Abort user save');
        });
    })->toThrow(RuntimeException::class);

    expect($watcher->runs()->count())->toBe(2);

    Bus::fake();

    $u1 = User::find()->id($first->id)->status(null)->one();
    $u1->fullName = 'Queued First';
    Elements::saveElement($u1, runValidation: false);

    $this->travel(11)->seconds();

    $u2 = User::find()->id($first->id)->status(null)->one();
    $u2->fullName = 'Blocked By Active Lock';
    Elements::saveElement($u2, runValidation: false);

    expect($watcher->runs()->count())->toBe(3);

    $uOther = User::find()->id($second->id)->status(null)->one();
    $uOther->fullName = 'Different User Allowed';
    Elements::saveElement($uOther, runValidation: false);

    expect($watcher->runs()->count())->toBe(4);
});

it('supports optional userId on dry runs via DryRunController and pipeline:run --user', function (): void {
    $user = make_trigger_user('dry_user', fullName: 'Dry Runner');

    $pipeline = Pipeline::query()->create([
        'name' => 'Dry Run User Flow',
        'enabled' => false,
        'steps' => [
            [
                'handle' => 'greet',
                'type' => 'transform',
                'settings' => ['value' => 'Hi {{ user_saved.data.user.fullName }} ({{ user_saved.data.user.email }})'],
            ],
        ],
    ]);

    $pipeline->triggers()->create(['handle' => 'user_saved', 'type' => TriggerType::UserSaved]);

    $request = Request::create('/pipeline/' . $pipeline->id . '/dry-run', 'POST', [
        'userId' => $user->id,
    ]);

    $response = app(DryRunController::class)($request, app(Pipelines::class), app(Runner::class), $pipeline->id);
    $data = $response->getData(true);

    expect($response->getStatusCode())
        ->toBe(200)
        ->and($data['status'])
        ->toBe('succeeded')
        ->and($data['steps'][0]['output'])
        ->toBe(['data' => 'Hi Dry Runner (dry_user@example.com)']);

    $exitCode = Artisan::call('pipeline:run', [
        'pipeline' => (string) $pipeline->id,
        '--dry-run' => true,
        '--user' => (string) $user->id,
        '--json' => true,
    ]);

    $cliPayload = json_decode(Artisan::output(), associative: true);

    expect($exitCode)
        ->toBe(0)
        ->and($cliPayload['status'])
        ->toBe('succeeded')
        ->and($cliPayload['steps'][0]['output'])
        ->toBe(['data' => 'Hi Dry Runner (dry_user@example.com)']);
});
