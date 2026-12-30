<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Plugin;
use aodihis\craftpipeline\Services\Steps;
use aodihis\craftpipeline\Tests\Support\NotifySlackStep;
use CraftCms\Cms\Ai\Assistant\McpTools;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Mcp\AdminInstructions;
use CraftCms\Cms\Mcp\CapabilityDiscovery;
use CraftCms\Cms\Mcp\Enums\McpScope;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Facades\UserPermissions;
use CraftCms\Cms\User\Elements\User;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Passport\Contracts\ScopeAuthorizable;

/**
 * Returns the path to Craft's built-in MCP capability directory.
 */
function craft_mcp_capabilities_dir(): string
{
    return dirname(new ReflectionClass(CapabilityDiscovery::class)->getFileName()) . '/Capabilities';
}

/**
 * Creates a non-admin Craft user with the given permissions.
 *
 * @param list<string> $permissions
 */
function create_mcp_user(string $username, array $permissions = []): User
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
 * Creates an admin Craft user for MCP tests.
 */
function create_mcp_admin(string $username): User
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
 * Extracts sorted pipeline tool names from a list of tool names.
 *
 * @param list<string> $names
 * @return list<string>
 */
function pipeline_tool_names(array $names): array
{
    $filtered = array_values(array_filter($names, static fn(string $name): bool => str_starts_with(
        $name,
        'pipeline_',
    )));

    sort($filtered);

    return $filtered;
}

/**
 * Enables or disables the plugin's MCP setting.
 */
function set_mcp_enabled(bool $enabled): void
{
    Plugins::savePluginSettings(Plugin::getInstance(), ['enableMcp' => $enabled]);
}

/**
 * Sets the active Craft user on the current request for MCP and AI assistant calls.
 */
function act_as_mcp_user(User $user): void
{
    request()->setUserResolver(static fn(): User => $user);
}

/**
 * Attaches an OAuth scope authorizer to the current request for HTTP MCP discovery tests.
 *
 * @param list<string> $grantedScopes
 */
function act_as_mcp_oauth_user(User $user, array $grantedScopes): void
{
    $authorizer = new class($grantedScopes) implements ScopeAuthorizable {
        /** @param list<string> $scopes */
        public function __construct(
            private readonly array $scopes,
        ) {}

        public function can(string $scope): bool
        {
            return in_array($scope, $this->scopes, strict: true);
        }

        public function cant(string $scope): bool
        {
            return !$this->can($scope);
        }
    };

    request()->setUserResolver(static fn(?string $guard = null) => (
        $guard === 'craft-mcp'
            ? new class($authorizer) {
                public function __construct(
                    private readonly ScopeAuthorizable $authorizer,
                ) {}

                public function currentAccessToken(): ScopeAuthorizable
                {
                    return $this->authorizer;
                }
            }
            : $user
    ));
}

/**
 * Calls a Craft AI assistant MCP tool and decodes its JSON response.
 *
 * @param array<string, mixed> $arguments
 * @return array<string, mixed>
 */
function call_mcp_tool(string $name, array $arguments = []): array
{
    $raw = app(McpTools::class)->call($name, $arguments);
    $decoded = json_decode($raw, associative: true);

    expect($decoded)->toBeArray("Expected JSON from {$name}, got: {$raw}");

    return $decoded;
}

beforeEach(function (): void {
    Edition::set(Edition::Pro);
});

it('hides all pipeline tools and instructions by default when enableMcp is disabled', function (): void {
    $admin = create_mcp_admin('mcp-disabled-admin');
    act_as_mcp_user($admin);

    $discovered = app(CapabilityDiscovery::class)->discoverWithoutToken(craft_mcp_capabilities_dir(), ['.']);
    $aiToolNames = array_map(static fn($tool): string => $tool->name(), app(McpTools::class)->tools());

    expect(pipeline_tool_names(array_keys($discovered->getTools())))
        ->toBe([])
        ->and(pipeline_tool_names($aiToolNames))
        ->toBe([])
        ->and(app(AdminInstructions::class)->get(withGuidance: false))
        ->not->toContain('pipeline_schema');
});

it('exposes pipeline tools strictly according to Craft permissions when enabled', function (): void {
    set_mcp_enabled(true);

    $basic = create_mcp_user('mcp-basic', permissions: ['accessCp']);
    act_as_mcp_user($basic);
    $basicTools = array_map(static fn($tool): string => $tool->name(), app(McpTools::class)->tools());

    expect(pipeline_tool_names($basicTools))
        ->toBe([])
        ->and(app(AdminInstructions::class)->get(withGuidance: false))
        ->not->toContain('Pipeline plugin tools');

    $viewer = create_mcp_user('mcp-viewer', permissions: ['accessCp', Plugin::PERMISSION_VIEW_RUNS]);
    act_as_mcp_user($viewer);
    $viewerTools = array_map(static fn($tool): string => $tool->name(), app(McpTools::class)->tools());
    $viewerInstructions = app(AdminInstructions::class)->get(withGuidance: false);

    expect(pipeline_tool_names($viewerTools))
        ->toBe(['pipeline_runs_get', 'pipeline_runs_list'])
        ->and($viewerInstructions)
        ->toContain('pipeline_runs_list')
        ->and($viewerInstructions)
        ->not->toContain('pipeline_create');

    $manager = create_mcp_user('mcp-manager', permissions: ['accessCp', Plugin::PERMISSION_MANAGE_PIPELINES]);
    act_as_mcp_user($manager);
    $managerTools = array_map(static fn($tool): string => $tool->name(), app(McpTools::class)->tools());
    $managerInstructions = app(AdminInstructions::class)->get(withGuidance: false);

    expect(pipeline_tool_names($managerTools))
        ->toBe([
            'pipeline_create',
            'pipeline_delete',
            'pipeline_dry_run',
            'pipeline_get',
            'pipeline_list',
            'pipeline_pause',
            'pipeline_resume',
            'pipeline_run',
            'pipeline_runs_retry',
            'pipeline_schema',
            'pipeline_update',
        ])
        ->and($managerInstructions)
        ->toContain('pipeline_create')
        ->and($managerInstructions)
        ->not->toContain('pipeline_runs_list');

    $admin = create_mcp_admin('mcp-admin');
    act_as_mcp_user($admin);
    $adminTools = array_map(static fn($tool): string => $tool->name(), app(McpTools::class)->tools());

    expect(pipeline_tool_names($adminTools))->toBe([
        'pipeline_create',
        'pipeline_delete',
        'pipeline_dry_run',
        'pipeline_get',
        'pipeline_list',
        'pipeline_pause',
        'pipeline_resume',
        'pipeline_run',
        'pipeline_runs_get',
        'pipeline_runs_list',
        'pipeline_runs_retry',
        'pipeline_schema',
        'pipeline_update',
    ]);
});

it('enforces MCP OAuth read and write scopes and never exposes tools publicly', function (): void {
    set_mcp_enabled(true);

    $admin = create_mcp_admin('mcp-scope-admin');
    act_as_mcp_user($admin);

    $public = app(CapabilityDiscovery::class)->discoverPublic(craft_mcp_capabilities_dir(), ['.']);
    expect(pipeline_tool_names(array_keys($public->getTools())))->toBe([]);

    act_as_mcp_oauth_user($admin, [McpScope::Read->value]);
    $readDiscovered = app(CapabilityDiscovery::class)->discover(craft_mcp_capabilities_dir(), ['.']);

    expect(pipeline_tool_names(array_keys($readDiscovered->getTools())))->toBe([
        'pipeline_get',
        'pipeline_list',
        'pipeline_runs_get',
        'pipeline_runs_list',
        'pipeline_schema',
    ]);

    act_as_mcp_oauth_user($admin, [McpScope::Read->value, McpScope::Write->value]);
    $writeDiscovered = app(CapabilityDiscovery::class)->discover(craft_mcp_capabilities_dir(), ['.']);

    expect(pipeline_tool_names(array_keys($writeDiscovered->getTools())))->toHaveCount(13);
});

it('exposes trigger and step settings schemas and Twig reference via pipeline_schema', function (): void {
    set_mcp_enabled(true);
    app(Steps::class)->register(NotifySlackStep::class);

    $admin = create_mcp_admin('mcp-schema-detail-admin');
    act_as_mcp_user($admin);

    $schema = call_mcp_tool('pipeline_schema');
    $triggersByType = array_column($schema['triggers'], column_key: null, index_key: 'type');
    $stepsByType = array_column($schema['steps'], column_key: null, index_key: 'type');

    foreach (TriggerType::cases() as $triggerType) {
        expect($triggersByType)->toHaveKey($triggerType->value);
        expect($triggersByType[$triggerType->value])->toHaveKeys(['settings', 'outputs']);
    }

    foreach ($stepsByType as $type => $step) {
        expect($step)->toHaveKeys(['settings', 'outputs']);

        if ($type !== 'loopEnd') {
            expect($step['settings'])->not->toBeEmpty("Expected non-empty settings schema for {$type}");
        }
    }

    expect($triggersByType['schedule']['settings']['frequency']['required'])
        ->toBeTrue()
        ->and($triggersByType['entrySaved']['outputs'])
        ->toBe(['entry', 'changedFields'])
        ->and($triggersByType['userCreated']['outputs'])
        ->toBe(['user'])
        ->and($triggersByType['userSaved']['outputs'])
        ->toBe(['user', 'changedFields'])
        ->and($triggersByType['userSaved']['settings'])
        ->toHaveKeys(['groups', 'changedFields'])
        ->and($stepsByType['findUsers']['settings']['limit']['required'])
        ->toBeTrue()
        ->and($stepsByType['findUsers']['outputs'])
        ->toBe(['users', 'ids', 'count'])
        ->and($stepsByType['updateUser']['outputs'])
        ->toBe(['userId', 'username', 'email', 'fullName', 'status', 'groups'])
        ->and($stepsByType['clearCache']['outputs'])
        ->toBe(['targets', 'tags', 'cleared'])
        ->and($stepsByType['clearCache']['settings']['targets']['enum'])
        ->not
        ->toContain('data')
        ->and($stepsByType['runPipeline']['settings']['pipeline']['required'])
        ->toBeTrue()
        ->and($stepsByType['runPipeline']['outputs'])
        ->toBe(['pipelineId', 'pipelineName', 'triggerHandle', 'runId', 'status', 'dispatched'])
        ->and($stepsByType['delay']['outputs'])
        ->toBe(['seconds', 'resumeAt', 'delayed', 'resumedAt', 'note'])
        ->and($schema)
        ->toHaveKeys(['userGroups', 'userFields', 'pipelines'])
        ->and($schema['twig']['trigger'])
        ->toContain('data.user')
        ->and($stepsByType['transform']['outputs'])
        ->toBe([])
        ->and($stepsByType['createEntry']['settings']['section']['required'])
        ->toBeTrue()
        ->and($stepsByType['notifySlack']['settings']['channel']['required'])
        ->toBeTrue()
        ->and($stepsByType['notifySlack']['settings']['threadTs']['required'])
        ->toBeFalse()
        ->and($stepsByType['notifySlack']['outputs'])
        ->toBe(['messageTs', 'ok'])
        ->and($schema['twig'])
        ->toHaveKeys(['trigger', 'stepOutput', 'loop'])
        ->and(array_column($schema['customSteps'], 'type'))
        ->toContain('notifySlack');
});

it('creates disabled pipelines by default, supports CRUD and dry run via Craft AI MCP tools', function (): void {
    set_mcp_enabled(true);

    $admin = create_mcp_admin('mcp-crud-admin');
    act_as_mcp_user($admin);

    $created = call_mcp_tool('pipeline_create', [
        'name' => 'AI Draft Pipeline',
        'triggers' => [['type' => 'manual']],
        'steps' => [
            ['handle' => 'greet', 'type' => 'transform', 'settings' => ['value' => 'Hello world']],
        ],
    ]);

    $pipeline = $created['pipeline'];
    expect($pipeline['name'])
        ->toBe('AI Draft Pipeline')
        ->and($pipeline['enabled'])
        ->toBeFalse()
        ->and($pipeline['triggers'])
        ->toHaveCount(1)
        ->and($pipeline['steps'])
        ->toHaveCount(1);

    $dryRun = call_mcp_tool('pipeline_dry_run', ['id' => $pipeline['id']]);
    expect($dryRun['run']['dryRun'])
        ->toBeTrue()
        ->and($dryRun['run']['status'])
        ->toBe('succeeded')
        ->and($dryRun['run']['steps'][0]['handle'])
        ->toBe('greet')
        ->and($dryRun['run']['steps'][0]['output'])
        ->toBe(['data' => 'Hello world']);

    $fetchedByUid = call_mcp_tool('pipeline_get', ['uid' => $pipeline['uid']]);
    expect($fetchedByUid['pipeline']['id'])->toBe($pipeline['id']);

    $updated = call_mcp_tool('pipeline_update', [
        'id' => $pipeline['id'],
        'name' => 'AI Enabled Pipeline',
        'enabled' => true,
    ]);

    expect($updated['pipeline']['name'])
        ->toBe('AI Enabled Pipeline')
        ->and($updated['pipeline']['enabled'])
        ->toBeTrue()
        ->and($updated['pipeline']['steps'])
        ->toHaveCount(1);

    $listedEnabled = call_mcp_tool('pipeline_list', ['enabled' => true]);
    expect($listedEnabled['count'])
        ->toBe(1)
        ->and($listedEnabled['pipelines'][0]['id'])
        ->toBe($pipeline['id'])
        ->and($listedEnabled['pipelines'][0]['latestRun']['dryRun'])
        ->toBeTrue();

    $listedDisabled = call_mcp_tool('pipeline_list', ['enabled' => false]);
    expect($listedDisabled['count'])->toBe(0);

    $deleted = call_mcp_tool('pipeline_delete', ['id' => $pipeline['id']]);
    expect($deleted['deleted'])->toBeTrue()->and(Pipeline::query()->find($pipeline['id']))->toBeNull();
});

it('returns readable tool errors for invalid step types and bad identifiers', function (): void {
    set_mcp_enabled(true);

    $admin = create_mcp_admin('mcp-error-admin');
    act_as_mcp_user($admin);

    $tools = app(McpTools::class);

    $unknownStep = $tools->call('pipeline_create', [
        'name' => 'Bad Step',
        'triggers' => [['type' => 'manual']],
        'steps' => [['handle' => 'bad', 'type' => 'nonExistentStep']],
    ]);

    expect($unknownStep)->toContain('Error:')->toContain('Unknown step type: nonExistentStep.');

    $missingId = $tools->call('pipeline_get', []);
    expect($missingId)->toContain('Error:')->toContain('Provide exactly one of: id, uid.');

    $notFound = $tools->call('pipeline_get', ['id' => 999_999]);
    expect($notFound)->toContain('Error:')->toContain('Pipeline not found.');
});

it('filters and paginates runs via pipeline_runs_list', function (): void {
    set_mcp_enabled(true);

    $pipelineA = Pipeline::query()->create(['name' => 'Alpha', 'enabled' => true, 'steps' => []]);
    $triggerA = $pipelineA->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $pipelineB = Pipeline::query()->create(['name' => 'Beta', 'enabled' => true, 'steps' => []]);
    $triggerB = $pipelineB->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $run1 = $pipelineA
        ->runs()
        ->create([
            'triggerId' => $triggerA->id,
            'status' => RunStatus::Succeeded,
            'startedAt' => now()->subMinutes(3),
            'finishedAt' => now()->subMinutes(2),
        ]);

    $run2 = $pipelineA
        ->runs()
        ->create([
            'triggerId' => $triggerA->id,
            'status' => RunStatus::Failed,
            'error' => 'Timeout',
            'startedAt' => now()->subMinutes(2),
            'finishedAt' => now()->subMinute(),
        ]);

    $pipelineB
        ->runs()
        ->create([
            'triggerId' => $triggerB->id,
            'status' => RunStatus::Succeeded,
            'startedAt' => now()->subMinute(),
            'finishedAt' => now(),
        ]);

    $viewer = create_mcp_user('mcp-runs-viewer', permissions: ['accessCp', Plugin::PERMISSION_VIEW_RUNS]);
    act_as_mcp_user($viewer);

    $page1 = call_mcp_tool('pipeline_runs_list', [
        'filters' => ['pipelineId' => $pipelineA->id],
        'limit' => 1,
        'offset' => 0,
    ]);

    expect($page1['total'])
        ->toBe(2)
        ->and($page1['count'])
        ->toBe(1)
        ->and($page1['nextOffset'])
        ->toBe(1)
        ->and($page1['runs'][0]['id'])
        ->toBe($run2->id);

    $page2 = call_mcp_tool('pipeline_runs_list', [
        'filters' => ['pipelineId' => $pipelineA->id],
        'limit' => 1,
        'offset' => 1,
    ]);

    expect($page2['count'])
        ->toBe(1)
        ->and($page2['nextOffset'])
        ->toBeNull()
        ->and($page2['runs'][0]['id'])
        ->toBe($run1->id);

    $failedOnly = call_mcp_tool('pipeline_runs_list', ['filters' => ['status' => 'failed']]);
    expect($failedOnly['total'])->toBe(1)->and($failedOnly['runs'][0]['id'])->toBe($run2->id);

    $badDate = app(McpTools::class)->call('pipeline_runs_list', ['filters' => ['from' => '2026/12/01']]);
    expect($badDate)->toContain('Error:')->toContain('YYYY-MM-DD');

    $impossibleDate = app(McpTools::class)->call('pipeline_runs_list', ['filters' => ['from' => '2026-02-30']]);
    expect($impossibleDate)->toContain('Error:')->toContain('YYYY-MM-DD');
});

it('returns run details and step history via pipeline_runs_get', function (): void {
    set_mcp_enabled(true);

    $pipeline = Pipeline::query()->create(['name' => 'Detail', 'enabled' => true, 'steps' => []]);
    $trigger = $pipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $run = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'status' => RunStatus::Failed,
            'error' => 'Timeout',
            'startedAt' => now()->subMinutes(2),
            'finishedAt' => now()->subMinute(),
        ]);

    $run->steps()->create([
        'position' => 0,
        'handle' => 'fetch',
        'status' => 'failed',
        'input' => ['url' => 'https://example.test'],
        'output' => null,
        'error' => 'Timeout',
        'tokens' => 0,
        'durationMs' => 1500,
    ]);

    $viewer = create_mcp_user('mcp-detail-viewer', permissions: ['accessCp', Plugin::PERMISSION_VIEW_RUNS]);
    act_as_mcp_user($viewer);

    $detail = call_mcp_tool('pipeline_runs_get', ['uid' => $run->uid]);

    expect($detail['run']['id'])
        ->toBe($run->id)
        ->and($detail['run']['error'])
        ->toBe('Timeout')
        ->and($detail['run']['steps'])
        ->toHaveCount(1)
        ->and($detail['run']['steps'][0]['handle'])
        ->toBe('fetch')
        ->and($detail['run']['steps'][0]['durationMs'])
        ->toBe(1500);

    $notFound = app(McpTools::class)->call('pipeline_runs_get', ['id' => 999_999]);
    expect($notFound)->toContain('Error:')->toContain('Run not found.');
});

it('serializes empty MCP settings as JSON objects and exposes valid MCP tool schemas', function (): void {
    set_mcp_enabled(true);
    $admin = create_mcp_admin('mcp-schema-admin');
    act_as_mcp_user($admin);

    $created = call_mcp_tool('pipeline_create', [
        'name' => 'Empty settings round-trip',
        'triggers' => [['type' => 'manual']],
        'steps' => [
            ['handle' => 'loop_start', 'type' => 'loopStart', 'settings' => ['items' => '1..2']],
            ['handle' => 'loop_end', 'type' => 'loopEnd'],
        ],
    ]);

    $pipeline = Pipeline::query()->with('triggers')->findOrFail($created['pipeline']['id']);
    $detailJson = json_encode(\aodihis\craftpipeline\Mcp\McpSerializer::pipelineDetail($pipeline));

    expect($detailJson)->toContain('"settings":{}')->not->toContain('"settings":[]');

    $discovered = app(CapabilityDiscovery::class)->discover(craft_mcp_capabilities_dir(), ['.']);
    $tools = $discovered->getTools();

    foreach (pipeline_tool_names(array_keys($tools)) as $toolName) {
        $tool = $tools[$toolName]->tool;

        expect($tool->description)->toBeString()->not->toBeEmpty();

        foreach ((array) ($tool->inputSchema['properties'] ?? []) as $property) {
            expect($property['description'] ?? '')->toBeString()->not->toBeEmpty();

            $nested = $property['items']['properties'] ?? $property['properties'] ?? [];

            foreach ($nested as $nestedProperty) {
                expect($nestedProperty['description'] ?? '')->toBeString()->not->toBeEmpty();
            }
        }
    }

    $aiTools = array_filter(app(McpTools::class)->tools(), static fn($tool): bool => str_starts_with(
        $tool->name(),
        'pipeline_',
    ));

    $schemaFactory = new JsonSchemaTypeFactory();

    foreach ($aiTools as $aiTool) {
        expect($aiTool->description())->not->toBeEmpty();
        expect($aiTool->schema($schemaFactory))->toBeArray();
    }

    $runsStatusEnum = $tools['pipeline_runs_list']->tool->inputSchema['properties']['filters']['properties']['status']['enum']
    ?? [];

    expect($runsStatusEnum)->not->toContain('skipped');

    $updated = call_mcp_tool('pipeline_update', [
        'id' => $pipeline->id,
        'name' => 'Renamed with nulls',
        'triggers' => null,
        'steps' => null,
    ]);

    expect($updated['pipeline']['name'])->toBe('Renamed with nulls');
});

it('supports triggerHandle, siteId, and aiMode=skip on pipeline_dry_run', function (): void {
    set_mcp_enabled(true);
    act_as_mcp_user(create_mcp_admin('mcp-dryrun-admin'));

    $pipeline = Pipeline::query()->create([
        'name' => 'MCP Preview Flow',
        'enabled' => false,
        'steps' => [
            ['handle' => 'ai', 'type' => 'agent', 'settings' => ['prompt' => 'From {{ second_trigger.type }}']],
        ],
    ]);

    $pipeline->triggers()->create(['handle' => 'first_trigger', 'type' => TriggerType::EntrySaved]);
    $pipeline->triggers()->create(['handle' => 'second_trigger', 'type' => TriggerType::Manual]);

    $result = call_mcp_tool('pipeline_dry_run', [
        'id' => $pipeline->id,
        'options' => [
            'triggerHandle' => 'second_trigger',
            'siteId' => 1,
            'aiMode' => 'skip',
        ],
    ]);

    expect($result['run']['status'])
        ->toBe('succeeded')
        ->and($result['run']['steps'][0]['output'])
        ->toMatchArray([
            'dryRun' => true,
            'skippedAi' => true,
            'prompt' => 'From manual',
        ]);

    $missing = app(McpTools::class)->call('pipeline_dry_run', [
        'id' => $pipeline->id,
        'options' => ['triggerHandle' => 'missing_handle'],
    ]);

    expect($missing)->toContain('Trigger not found: missing_handle.');

    $targetUser = create_mcp_user('mcp-dryrun-user');

    $userPipeline = Pipeline::query()->create([
        'name' => 'MCP User Dry Run',
        'enabled' => false,
        'steps' => [
            ['handle' => 'echo', 'type' => 'transform', 'settings' => ['value' => '{{ user_saved.data.user.email }}']],
        ],
    ]);

    $userPipeline->triggers()->create(['handle' => 'user_saved', 'type' => TriggerType::UserSaved]);

    $userDryRun = call_mcp_tool('pipeline_dry_run', [
        'id' => $userPipeline->id,
        'options' => ['userId' => $targetUser->id],
    ]);

    expect($userDryRun['run']['status'])
        ->toBe('succeeded')
        ->and($userDryRun['run']['steps'][0]['output'])
        ->toBe(['data' => 'mcp-dryrun-user@example.com']);
});

it('pauses, resumes, queues manual runs, and retries runs via operational MCP tools', function (): void {
    Illuminate\Support\Facades\Bus::fake();
    set_mcp_enabled(true);
    act_as_mcp_user(create_mcp_admin('mcp-ops-admin'));

    $pipeline = Pipeline::query()->create([
        'name' => 'Ops Pipeline',
        'enabled' => true,
        'steps' => [
            ['handle' => 'first', 'type' => 'transform', 'settings' => ['value' => 'one']],
            ['handle' => 'second', 'type' => 'transform', 'settings' => ['value' => 'two']],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['handle' => 'manual_one', 'type' => TriggerType::Manual]);

    $paused = call_mcp_tool('pipeline_pause', ['id' => $pipeline->id, 'reason' => 'Maintenance window']);

    expect($paused['pipeline']['pausedAt'])
        ->not
        ->toBeNull()
        ->and($paused['pipeline']['pausedReason'])
        ->toBe('Maintenance window');

    $blockedRun = app(McpTools::class)->call('pipeline_run', ['id' => $pipeline->id]);
    expect($blockedRun)->toContain('Maintenance window');

    $resumed = call_mcp_tool('pipeline_resume', ['uid' => $pipeline->uid]);

    expect($resumed['pipeline']['pausedAt'])->toBeNull()->and($resumed['pipeline']['pausedReason'])->toBeNull();

    $queued = call_mcp_tool('pipeline_run', [
        'id' => $pipeline->id,
        'options' => ['triggerHandle' => 'manual_one', 'siteId' => 1],
    ]);

    expect($queued['run']['status'])->toBe('queued')->and($queued['run']['pipelineId'])->toBe($pipeline->id);

    $failedRun = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'dryRun' => false,
            'status' => RunStatus::Failed,
            'error' => 'Boom',
        ]);

    $failedRun
        ->steps()
        ->create(['position' => 0, 'handle' => 'first', 'status' => 'succeeded', 'output' => ['value' => 'one']]);
    $failedRun->steps()->create(['position' => 1, 'handle' => 'second', 'status' => 'failed', 'error' => 'Boom']);

    $retryAll = call_mcp_tool('pipeline_runs_retry', ['id' => $failedRun->id]);
    expect($retryAll['run']['status'])->toBe('queued')->and($retryAll['run']['id'])->not->toBe($failedRun->id);

    $retryFromFailed = call_mcp_tool('pipeline_runs_retry', [
        'uid' => $failedRun->uid,
        'mode' => 'fromFailed',
    ]);

    expect($retryFromFailed['run']['status'])->toBe('queued');

    $badMode = app(McpTools::class)->call('pipeline_runs_retry', [
        'id' => $failedRun->id,
        'mode' => 'invalid',
    ]);

    expect($badMode)->toContain('Error:')->toContain('fromFailed');
});

it('filters waiting runs via pipeline_runs_list', function (): void {
    set_mcp_enabled(true);
    act_as_mcp_user(create_mcp_admin('mcp-waiting-admin'));

    $pipeline = Pipeline::query()->create(['name' => 'Waiting Pipeline', 'enabled' => true, 'steps' => []]);
    $trigger = $pipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $waitingRun = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'dryRun' => false,
            'status' => RunStatus::Waiting,
            'startedAt' => now(),
        ]);

    $waitingList = call_mcp_tool('pipeline_runs_list', ['filters' => ['status' => 'waiting']]);

    expect($waitingList['count'])
        ->toBe(1)
        ->and($waitingList['runs'][0]['id'])
        ->toBe($waitingRun->id)
        ->and($waitingList['runs'][0]['status'])
        ->toBe('waiting');
});
