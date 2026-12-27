<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Plugin;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Http\Middleware\CheckRequirements;
use CraftCms\Cms\Http\Middleware\PreventRequestForgery;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\UserPermissions;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Support\Facades\Queue;

use function CraftCms\Cms\craftAuth;

beforeEach(function (): void {
    Edition::set(Edition::Pro);
    config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);
    $this->withoutMiddleware([PreventRequestForgery::class, CheckRequirements::class]);
});

/**
 * Creates a non-admin Craft user with the given direct permissions.
 *
 * @param list<string> $permissions
 */
function create_cp_user(string $username, array $permissions = []): User
{
    $user = new User();
    $user->username = $username;
    $user->email = $username . '@example.com';
    $user->admin = false;
    $user->active = true;

    Elements::saveElement($user, runValidation: false);

    if ($permissions !== []) {
        UserPermissions::saveUserPermissions($user->id, $permissions);
    }

    return $user;
}

/**
 * Creates an admin Craft user.
 */
function create_admin_user(string $username): User
{
    $user = new User();
    $user->username = $username;
    $user->email = $username . '@example.com';
    $user->admin = true;
    $user->active = true;

    Elements::saveElement($user, runValidation: false);

    return $user;
}

/**
 * Creates a pipeline with a manual trigger and one failed run.
 *
 * @return array{pipeline: Pipeline, run: \aodihis\craftpipeline\Models\Run}
 */
function create_failed_run(string $name): array
{
    $pipeline = Pipeline::query()->create([
        'name' => $name,
        'enabled' => true,
        'steps' => [['handle' => 'step1', 'type' => 'transform', 'settings' => ['template' => 'ok']]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $run = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Failed,
            'startedAt' => now(),
            'finishedAt' => now(),
        ]);

    return ['pipeline' => $pipeline, 'run' => $run];
}

it('registers manage pipelines and view runs permissions in Craft', function (): void {
    $groups = UserPermissions::getAllPermissions();
    $pluginGroup = $groups->firstWhere('handle', 'plugin:pipeline');

    expect($pluginGroup)->not->toBeNull();

    $keys = $pluginGroup->permissions->pluck('key')->all();

    expect($keys)->toBe([
        Plugin::PERMISSION_MANAGE_PIPELINES,
        Plugin::PERMISSION_VIEW_RUNS,
    ]);
});

it('filters the CP nav subnav items based on user permissions', function (): void {
    $plugin = Plugin::getInstance();

    expect($plugin->getCpNavItem())->toBeNull();

    $noAccess = create_cp_user('no-access', permissions: ['accessCp', 'accessPlugin-pipeline']);
    craftAuth()->login($noAccess);
    expect($plugin->getCpNavItem())->toBeNull();

    $viewer = create_cp_user('runs-viewer', permissions: [
        'accessCp',
        'accessPlugin-pipeline',
        Plugin::PERMISSION_VIEW_RUNS,
    ]);

    craftAuth()->login($viewer);
    $viewerNav = $plugin->getCpNavItem();
    expect($viewerNav)
        ->not
        ->toBeNull()
        ->and($viewerNav->href)
        ->toBe('pipeline/runs')
        ->and(array_map(static fn($child) => $child->label, $viewerNav->subnav))
        ->toBe(['Runs']);

    $manager = create_cp_user('pipeline-manager', permissions: [
        'accessCp',
        'accessPlugin-pipeline',
        Plugin::PERMISSION_MANAGE_PIPELINES,
    ]);

    craftAuth()->login($manager);
    $managerNav = $plugin->getCpNavItem();
    expect($managerNav)
        ->not
        ->toBeNull()
        ->and($managerNav->href)
        ->toBe('pipeline')
        ->and(array_map(static fn($child) => $child->label, $managerNav->subnav))
        ->toBe(['Pipelines']);

    $admin = create_admin_user('pipeline-admin');
    craftAuth()->login($admin);
    $adminNav = $plugin->getCpNavItem();
    expect($adminNav)
        ->not
        ->toBeNull()
        ->and($adminNav->href)
        ->toBe('pipeline')
        ->and(array_map(static fn($child) => $child->label, $adminNav->subnav))
        ->toBe(['Pipelines', 'Runs', 'Settings']);
});

it('forbids CP users without pipeline permissions from all plugin routes', function (): void {
    ['pipeline' => $pipeline, 'run' => $run] = create_failed_run('Protected');

    $user = create_cp_user('basic-cp', permissions: ['accessCp']);
    $this->actingAs($user);

    $this->getJson(Url::cpUrl('pipeline'))->assertForbidden();
    $this->getJson(Url::cpUrl('pipeline/new'))->assertForbidden();
    $this->getJson(Url::cpUrl('pipeline/' . $pipeline->id))->assertForbidden();
    $this->postJson(Url::cpUrl('pipeline'))->assertForbidden();
    $this->deleteJson(Url::cpUrl('pipeline/' . $pipeline->id))->assertForbidden();
    $this->postJson(Url::cpUrl('pipeline/' . $pipeline->id . '/run'))->assertForbidden();
    $this->postJson(Url::cpUrl('pipeline/' . $pipeline->id . '/dry-run'))->assertForbidden();
    $this->postJson(Url::cpUrl('pipeline/' . $pipeline->id . '/pause'))->assertForbidden();
    $this->postJson(Url::cpUrl('pipeline/' . $pipeline->id . '/resume'))->assertForbidden();
    $this->postJson(Url::cpUrl('pipeline/test-http'))->assertForbidden();
    $this->getJson(Url::cpUrl('pipeline/runs'))->assertForbidden();
    $this->getJson(Url::cpUrl('pipeline/runs/' . $run->id))->assertForbidden();
    $this->getJson(Url::cpUrl('pipeline/runs/' . $run->id . '/status'))->assertForbidden();
    $this->postJson(Url::cpUrl('pipeline/runs/' . $run->id . '/retry'))->assertForbidden();
    $this->getJson(Url::cpUrl('pipeline/settings'))->assertForbidden();
});

it('allows view-runs users to read runs but not manage pipelines, retry runs, or view settings', function (): void {
    ['run' => $run] = create_failed_run('Read Only');

    $viewer = create_cp_user('viewer-only', permissions: ['accessCp', Plugin::PERMISSION_VIEW_RUNS]);
    $this->actingAs($viewer);

    $this->getJson(Url::cpUrl('pipeline/runs'))->assertOk();
    $detail = $this->getJson(Url::cpUrl('pipeline/runs/' . $run->id))->assertOk();
    $this->getJson(Url::cpUrl('pipeline/runs/' . $run->id . '/status'))->assertOk();

    $this->getJson(Url::cpUrl('pipeline'))->assertForbidden();
    $this->postJson(Url::cpUrl('pipeline/runs/' . $run->id . '/retry'))->assertForbidden();
    $this->getJson(Url::cpUrl('pipeline/settings'))->assertForbidden();

    $html = (string) $detail->json('content');

    expect($html)
        ->not->toContain('Retry all')
        ->not->toContain('Retry from failed step')
        ->not->toContain('Edit Read Only')->toContain('Read Only');
});

it('allows manage-pipelines users to manage and retry runs, but forbids runs log and settings without permission', function (): void {
    Queue::fake();

    ['run' => $run] = create_failed_run('Managed');

    $manager = create_cp_user('manager-only', permissions: ['accessCp', Plugin::PERMISSION_MANAGE_PIPELINES]);
    $this->actingAs($manager);

    $this->getJson(Url::cpUrl('pipeline'))->assertOk();
    $this->postJson(Url::cpUrl('pipeline/runs/' . $run->id . '/retry'), ['mode' => 'all'])->assertSuccessful();

    $this->getJson(Url::cpUrl('pipeline/runs'))->assertForbidden();
    $this->getJson(Url::cpUrl('pipeline/runs/' . $run->id))->assertForbidden();
    $this->getJson(Url::cpUrl('pipeline/runs/' . $run->id . '/status'))->assertForbidden();
    $this->getJson(Url::cpUrl('pipeline/settings'))->assertForbidden();
});

it('allows admins to access pipelines, runs, retry, and settings', function (): void {
    Queue::fake();

    ['run' => $run] = create_failed_run('Admin Pipeline');

    $admin = create_admin_user('full-admin');
    $this->actingAs($admin);

    $this->getJson(Url::cpUrl('pipeline'))->assertOk();
    $this->getJson(Url::cpUrl('pipeline/runs'))->assertOk();
    $this->getJson(Url::cpUrl('pipeline/runs/' . $run->id))->assertOk();
    $this->getJson(Url::cpUrl('pipeline/runs/' . $run->id . '/status'))->assertOk();
    $this->postJson(Url::cpUrl('pipeline/runs/' . $run->id . '/retry'), ['mode' => 'all'])->assertSuccessful();
    $this->getJson(Url::cpUrl('pipeline/settings'))->assertOk();
});

it('scopes EditorOptions authors to active control-panel users', function (): void {
    $admin = create_admin_user('author-admin');
    $cpUser = create_cp_user('author-cp', permissions: ['accessCp']);
    $frontendUser = create_cp_user('frontend-member', permissions: []);

    $authors = app(\aodihis\craftpipeline\Services\EditorOptions::class)->authors();
    $ids = array_column($authors, 'id');

    expect($ids)->toContain($admin->id)->toContain($cpUser->id)->not->toContain($frontendUser->id);
});
