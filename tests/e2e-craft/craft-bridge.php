<?php

declare(strict_types=1);

use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Models\RunStep;
use aodihis\craftpipeline\Services\Scheduler;
use Carbon\CarbonImmutable;
use CraftCms\Cms\Ai\Assistant\McpTools;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/**
 * Bootstraps the local Craft CMS 6 project from the current working directory.
 */
function bridge_bootstrap(string $craftDir): void
{
    $trimmedDir = rtrim($craftDir, characters: '/\\');
    $autoload = $trimmedDir . '/vendor/autoload.php';
    $bootstrap = $trimmedDir . '/bootstrap/app.php';

    if (!is_file($autoload) || !is_file($bootstrap)) {
        fwrite(STDERR, "Craft 6 project not found at: {$craftDir}\n");

        exit(1);
    }

    require_once $autoload;

    $app = require $bootstrap;
    $app->make(Kernel::class)->bootstrap();
}

/**
 * Configures Craft's OpenAI provider to point at the local E2E dummy AI server.
 */
function bridge_configure_dummy_ai(string $dummyAiUrl): void
{
    if ($dummyAiUrl === '') {
        return;
    }

    config()->set('ai.providers.openai.driver', 'openai');
    config()->set('ai.providers.openai.key', 'e2e-dummy-key');
    config()->set('ai.providers.openai.url', rtrim($dummyAiUrl, characters: '/'));
}

/**
 * Processes queued Laravel/Craft jobs in-process so config overrides apply.
 */
function bridge_process_queue(): void
{
    Artisan::call('queue:work', [
        '--stop-when-empty' => true,
        '--tries' => 1,
        '--quiet' => true,
    ]);
}

/**
 * Serializes a pipeline run and all its recorded steps.
 *
 * @return array<string, mixed>
 */
function bridge_serialize_run(Run $run): array
{
    $steps = $run
        ->steps()
        ->orderBy('position')
        ->orderBy('id')
        ->get()
        ->map(static fn(RunStep $step): array => [
            'handle' => $step->handle,
            'status' => $step->status,
            'output' => $step->output,
            'error' => $step->error,
            'tokens' => $step->tokens,
        ])
        ->all();

    return [
        'id' => $run->id,
        'pipelineId' => $run->pipelineId,
        'triggerType' => $run->trigger?->type?->value,
        'status' => $run->status->value,
        'dryRun' => $run->dryRun,
        'entryId' => $run->entryId,
        'error' => $run->error,
        'steps' => $steps,
    ];
}

/**
 * Finds the latest run for a pipeline by ID, name, or explicit run ID.
 *
 * @param array<string, mixed> $params
 */
function bridge_find_run(array $params): ?Run
{
    if (is_int($params['runId'] ?? null)) {
        return Run::query()->with('trigger')->find($params['runId']);
    }

    $pipelineId = is_int($params['pipelineId'] ?? null) ? $params['pipelineId'] : null;

    if ($pipelineId === null && is_string($params['pipelineName'] ?? null)) {
        $pipelineId = Pipeline::query()->where('name', $params['pipelineName'])->latest('id')->value('id');
    }

    if ($pipelineId === null) {
        return null;
    }

    $query = Run::query()->with('trigger')->where('pipelineId', $pipelineId);

    if (is_bool($params['dryRun'] ?? null)) {
        $query->where('dryRun', $params['dryRun']);
    }

    return $query->latest('id')->first();
}

/**
 * Finds and serializes the matching pipeline run, or null when absent.
 *
 * @param array<string, mixed> $params
 * @return array{run: array<string, mixed>|null}
 */
function bridge_find_serialized_run(array $params): array
{
    $run = bridge_find_run($params);

    return ['run' => $run instanceof Run ? bridge_serialize_run($run) : null];
}

/**
 * Creates a live entry in Craft and processes any triggered pipeline jobs.
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function bridge_create_entry(array $params): array
{
    $section = Sections::getSectionByHandle((string) ($params['section'] ?? ''));
    $type = EntryTypes::getEntryTypeByHandle((string) ($params['entryType'] ?? ''));

    if ($section === null || $type === null) {
        throw new RuntimeException('Section or entry type not found.');
    }

    $entry = new Entry();
    $entry->sectionId = $section->id;
    $entry->typeId = $type->id;
    $entry->title = (string) ($params['title'] ?? 'E2E Trigger Entry');
    $entry->enabled = (bool) ($params['enabled'] ?? true);

    foreach (is_array($params['fields'] ?? null) ? $params['fields'] : [] as $handle => $value) {
        $entry->setFieldValue((string) $handle, $value);
    }

    if (!Elements::saveElement($entry)) {
        throw new RuntimeException('Failed to create trigger entry.');
    }

    bridge_process_queue();

    return [
        'entryId' => $entry->id,
        'title' => $entry->title,
    ];
}

/**
 * Updates an existing live entry in Craft and processes any triggered pipeline jobs.
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function bridge_update_entry(array $params): array
{
    $entry = Entry::find()->id((int) ($params['entryId'] ?? 0))->status(null)->one();

    if (!$entry instanceof Entry) {
        throw new RuntimeException('Entry not found for update.');
    }

    if (is_string($params['title'] ?? null)) {
        $entry->title = $params['title'];
    }

    foreach (is_array($params['fields'] ?? null) ? $params['fields'] : [] as $handle => $value) {
        $entry->setFieldValue((string) $handle, $value);
    }

    if (!Elements::saveElement($entry)) {
        throw new RuntimeException('Failed to update trigger entry.');
    }

    bridge_process_queue();

    return [
        'entryId' => $entry->id,
        'title' => $entry->title,
    ];
}

/**
 * Deletes an entry in Craft and processes any triggered pipeline jobs.
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function bridge_delete_entry(array $params): array
{
    $entry = Entry::find()->id((int) ($params['entryId'] ?? 0))->status(null)->one();

    if (!$entry instanceof Entry) {
        throw new RuntimeException('Entry not found for deletion.');
    }

    if (!Elements::deleteElement($entry)) {
        throw new RuntimeException('Failed to delete trigger entry.');
    }

    bridge_process_queue();

    return ['deleted' => true, 'entryId' => $entry->id];
}

/**
 * Dispatches due scheduled pipelines for a given timestamp and processes the queue.
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function bridge_dispatch_schedule(array $params): array
{
    $at = is_string($params['at'] ?? null) && $params['at'] !== ''
        ? CarbonImmutable::parse($params['at'])
        : CarbonImmutable::now()->addMinutes(10);

    CarbonImmutable::setTestNow($at);

    try {
        $dispatched = app(Scheduler::class)->dispatchDue();
        bridge_process_queue();
    } finally {
        CarbonImmutable::setTestNow();
    }

    return [
        'dispatched' => $dispatched,
        'at' => $at->toIso8601String(),
    ];
}

/**
 * Inspects an entry (canonical or draft) and selected field values.
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>|null
 */
function bridge_inspect_entry(array $params): ?array
{
    $entryId = (int) ($params['entryId'] ?? 0);

    $entry = Entry::find()->id($entryId)->drafts(null)->status(null)->one();

    if (!$entry instanceof Entry) {
        return null;
    }

    $fields = [];

    foreach (is_array($params['fields'] ?? null) ? $params['fields'] : [] as $handle) {
        $raw = $entry->getFieldValue((string) $handle);

        $fields[(string) $handle] = match (true) {
            is_scalar($raw) || $raw === null || is_array($raw) => $raw,
            is_object($raw) && method_exists($raw, 'getValue') => $raw->getValue(),
            $raw instanceof Stringable => (string) $raw,
            default => null,
        };
    }

    return [
        'id' => $entry->id,
        'title' => $entry->title,
        'enabled' => $entry->enabled,
        'isDraft' => $entry->getIsDraft(),
        'draftId' => $entry->draftId,
        'sectionId' => $entry->sectionId,
        'fields' => $fields,
    ];
}

/**
 * Inspects a Craft asset and verifies its backing file exists on disk.
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>|null
 */
function bridge_inspect_asset(array $params): ?array
{
    $assetId = (int) ($params['assetId'] ?? 0);
    $asset = Asset::find()->id($assetId)->status(null)->one();

    if (!$asset instanceof Asset) {
        return null;
    }

    $volume = $asset->getVolume();
    $path = ltrim(($asset->getFolder()->path ?? '') . $asset->filename, characters: '/');
    $fullPath = ltrim(trim((string) $volume->subpath, characters: '/') . '/' . $path, characters: '/');
    $disk = $volume->getDisk();
    $fileExists = $disk !== null && Storage::disk($disk)->exists($fullPath);

    return [
        'id' => $asset->id,
        'filename' => $asset->filename,
        'volume' => $volume->handle,
        'folder' => $asset->getFolder()->path ?? '',
        'mimeType' => $asset->getMimeType(),
        'size' => $asset->size,
        'fileExists' => $fileExists,
    ];
}

/**
 * Deletes pipelines matching a name or prefix so E2E runs stay isolated.
 *
 * @param array<string, mixed> $params
 * @return array<string, int>
 */
function bridge_delete_pipeline(array $params): array
{
    $name = is_string($params['pipelineName'] ?? null) ? trim($params['pipelineName']) : '';
    $prefix = is_string($params['prefix'] ?? null) ? trim($params['prefix']) : '';

    if ($name === '' && $prefix === '') {
        return ['deleted' => 0];
    }

    $query = Pipeline::query();

    if ($name !== '') {
        return ['deleted' => (int) $query->where('name', $name)->delete()];
    }

    return ['deleted' => (int) $query->where('name', 'like', $prefix . '%')->delete()];
}

/**
 * Deletes entries and assets created during an E2E test.
 *
 * @param array<string, mixed> $params
 * @return array<string, int>
 */
function bridge_cleanup_elements(array $params): array
{
    $deletedEntries = 0;
    $deletedAssets = 0;

    foreach (is_array($params['entryIds'] ?? null) ? $params['entryIds'] : [] as $entryId) {
        $entry = Entry::find()
            ->id((int) $entryId)
            ->drafts(null)
            ->status(null)
            ->trashed(null)
            ->one();

        if ($entry instanceof Entry && Elements::deleteElement($entry, hardDelete: true)) {
            $deletedEntries++;
        }
    }

    foreach (is_array($params['assetIds'] ?? null) ? $params['assetIds'] : [] as $assetId) {
        $asset = Asset::find()
            ->id((int) $assetId)
            ->status(null)
            ->trashed(null)
            ->one();

        if ($asset instanceof Asset && Elements::deleteElement($asset, hardDelete: true)) {
            $deletedAssets++;
        }
    }

    return [
        'deletedEntries' => $deletedEntries,
        'deletedAssets' => $deletedAssets,
    ];
}

/**
 * Lists or invokes Craft AI MCP tools as the specified Craft user.
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function bridge_mcp_tools(array $params): array
{
    $username = is_string($params['username'] ?? null) ? $params['username'] : '';
    $user = $username !== '' ? User::find()->username($username)->one() : User::find()->admin()->one();

    if (!$user instanceof User) {
        throw new RuntimeException('MCP test user not found.');
    }

    request()->setUserResolver(static fn(): User => $user);

    $mcpTools = app(McpTools::class);
    $names = [];

    foreach ($mcpTools->tools() as $toolDefinition) {
        $toolName = $toolDefinition->name();

        if (str_starts_with($toolName, 'pipeline_')) {
            $names[] = $toolName;
        }
    }

    sort($names);

    $tool = is_string($params['tool'] ?? null) ? $params['tool'] : null;

    if ($tool === null || $tool === '') {
        return ['tools' => $names];
    }

    $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
    $raw = $mcpTools->call($tool, $arguments);
    $decoded = json_decode($raw, associative: true);

    return [
        'tools' => $names,
        'raw' => $raw,
        'result' => is_array($decoded) ? $decoded : null,
    ];
}

$encodedPayload = $argv[1] ?? '';

$rawPayload = $encodedPayload !== '' ? base64_decode($encodedPayload, strict: true) : false;

if (!is_string($rawPayload) || $rawPayload === '') {
    $usage = "Usage: php -- <base64JsonPayload> < craft-bridge.php\n";
    fwrite(STDERR, $usage);

    exit(1);
}

/** @var array{action: string, dummyAiUrl?: string, params?: array<string, mixed>} $payload */
$payload = json_decode($rawPayload, associative: true, flags: JSON_THROW_ON_ERROR);

$action = $payload['action'] ?? '';

$params = is_array($payload['params'] ?? null) ? $payload['params'] : [];

$dummyAiUrl = is_string($payload['dummyAiUrl'] ?? null) ? $payload['dummyAiUrl'] : '';

bridge_bootstrap((string) getcwd());

bridge_configure_dummy_ai($dummyAiUrl);

$result = match ($action) {
    'run-queue' => (static function () use ($params): array {
        bridge_process_queue();

        return bridge_find_serialized_run($params);
    })(),
    'dispatch-schedule' => bridge_dispatch_schedule($params),
    'create-entry' => bridge_create_entry($params),
    'update-entry' => bridge_update_entry($params),
    'delete-entry' => bridge_delete_entry($params),
    'inspect-run' => bridge_find_serialized_run($params),
    'inspect-entry' => ['entry' => bridge_inspect_entry($params)],
    'inspect-asset' => ['asset' => bridge_inspect_asset($params)],
    'delete-pipeline' => bridge_delete_pipeline($params),
    'cleanup-elements' => bridge_cleanup_elements($params),
    'mcp-tools' => bridge_mcp_tools($params),
    default => throw new InvalidArgumentException("Unsupported craft-bridge action: {$action}."),
};

fwrite(STDOUT, "\n__CRAFT_BRIDGE_JSON__" . json_encode($result, JSON_THROW_ON_ERROR) . "\n");
