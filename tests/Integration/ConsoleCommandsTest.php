<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Jobs\RunPipeline;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Plugin;
use CraftCms\Cms\Support\Facades\Plugins;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;

it('lists pipelines with status filters and JSON output via pipeline:list', function (): void {
    $active = Pipeline::query()->create(['name' => 'Active Flow', 'enabled' => true, 'steps' => []]);
    $active->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $paused = Pipeline::query()->create([
        'name' => 'Paused Flow',
        'enabled' => true,
        'pausedAt' => now(),
        'pausedReason' => 'Paused manually.',
        'steps' => [],
    ]);

    $paused->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $disabled = Pipeline::query()->create(['name' => 'Disabled Flow', 'enabled' => false, 'steps' => []]);
    $disabled->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $this
        ->artisan('pipeline:list')
        ->expectsOutputToContain('Active Flow')
        ->expectsOutputToContain('Paused Flow')
        ->expectsOutputToContain('Disabled Flow')
        ->assertSuccessful();

    Artisan::call('pipeline:list', ['--paused' => true, '--json' => true]);
    $pausedPayload = json_decode(Artisan::output(), associative: true);

    expect($pausedPayload)->toHaveCount(1)->and($pausedPayload[0]['name'])->toBe('Paused Flow');

    Artisan::call('pipeline:list', ['--disabled' => true, '--json' => true]);
    $disabledPayload = json_decode(Artisan::output(), associative: true);

    expect($disabledPayload)->toHaveCount(1)->and($disabledPayload[0]['name'])->toBe('Disabled Flow');
});

it('queues live runs and executes dry runs via pipeline:run', function (): void {
    Bus::fake();

    $pipeline = Pipeline::query()->create([
        'name' => 'CLI Runner',
        'enabled' => true,
        'steps' => [
            ['handle' => 'ai', 'type' => 'agent', 'settings' => ['prompt' => 'Hello {{ manual.type }}']],
        ],
    ]);

    $pipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $this
        ->artisan('pipeline:run', ['pipeline' => (string) $pipeline->id])
        ->expectsOutputToContain('Queued run #')
        ->assertSuccessful();

    Bus::assertDispatched(RunPipeline::class);

    Artisan::call('pipeline:run', [
        'pipeline' => $pipeline->uid,
        '--dry-run' => true,
        '--skip-ai' => true,
        '--json' => true,
    ]);
    $dryPayload = json_decode(Artisan::output(), associative: true);

    expect($dryPayload['status'])
        ->toBe('succeeded')
        ->and($dryPayload['dryRun'])
        ->toBeTrue()
        ->and($dryPayload['steps'][0]['output']['skippedAi'])
        ->toBeTrue();

    $this
        ->artisan('pipeline:run', ['pipeline' => '999999'])
        ->expectsOutputToContain('Pipeline not found')
        ->assertFailed();

    $this
        ->artisan('pipeline:run', ['pipeline' => (string) $pipeline->id, '--entry' => 'abc'])
        ->expectsOutputToContain('The --entry option must be a positive integer.')
        ->assertFailed();

    $this
        ->artisan('pipeline:run', ['pipeline' => (string) $pipeline->id, '--site' => '0'])
        ->expectsOutputToContain('The --site option must be a positive integer.')
        ->assertFailed();
});

it('queues run retries via pipeline:retry', function (): void {
    Bus::fake();

    $pipeline = Pipeline::query()->create([
        'name' => 'Retry CLI',
        'enabled' => true,
        'steps' => [
            ['handle' => 'first', 'type' => 'transform', 'settings' => ['value' => 'a']],
            ['handle' => 'second', 'type' => 'transform', 'settings' => ['value' => 'b']],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $failed = $pipeline
        ->runs()
        ->create([
            'triggerId' => $trigger->id,
            'dryRun' => false,
            'status' => RunStatus::Failed,
            'error' => 'Step failed',
        ]);

    $failed
        ->steps()
        ->create(['position' => 0, 'handle' => 'first', 'status' => 'succeeded', 'output' => ['value' => 'a']]);
    $failed->steps()->create(['position' => 1, 'handle' => 'second', 'status' => 'failed', 'error' => 'Step failed']);

    $this
        ->artisan('pipeline:retry', ['run' => (string) $failed->id])
        ->expectsOutputToContain('Queued retry run #')
        ->assertSuccessful();

    Artisan::call('pipeline:retry', ['run' => $failed->uid, '--from-failed' => true, '--json' => true]);
    $retried = json_decode(Artisan::output(), associative: true);

    expect($retried['status'])->toBe('queued');
    Bus::assertDispatchedTimes(RunPipeline::class, times: 2);

    $this->artisan('pipeline:retry', ['run' => '999999'])->expectsOutputToContain('Run not found')->assertFailed();
});

it('prunes old runs via pipeline:prune', function (): void {
    $pipeline = Pipeline::query()->create(['name' => 'Prune CLI', 'enabled' => true, 'steps' => []]);
    $trigger = $pipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $old = $pipeline->runs()->create(['triggerId' => $trigger->id, 'status' => RunStatus::Succeeded]);
    Run::query()
        ->whereKey($old->id)
        ->update(['dateCreated' => now()->subDays(45)]);

    $recent = $pipeline->runs()->create(['triggerId' => $trigger->id, 'status' => RunStatus::Succeeded]);

    $this
        ->artisan('pipeline:prune', ['--days' => '30'])
        ->expectsOutputToContain('Deleted 1 pipeline run(s)')
        ->assertSuccessful();

    expect(Run::query()->find($old->id))->toBeNull()->and(Run::query()->find($recent->id))->not->toBeNull();

    Plugins::savePluginSettings(Plugin::getInstance(), ['pruneDays' => 0]);

    $this->artisan('pipeline:prune')->expectsOutputToContain('Run pruning is disabled')->assertSuccessful();

    $this->artisan('pipeline:prune', ['--days' => 'abc'])->expectsOutputToContain('positive integer')->assertFailed();
});

it('exports and imports pipelines via pipeline:export and pipeline:import', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'Portable Flow',
        'enabled' => true,
        'steps' => [
            ['handle' => 'shout', 'type' => 'transform', 'settings' => ['value' => '{{ manual.type }}']],
        ],
    ]);

    $pipeline->triggers()->create(['handle' => 'manual', 'type' => TriggerType::Manual]);

    $tempPath = tempnam(sys_get_temp_dir(), prefix: 'pipe-export-');

    try {
        $this
            ->artisan('pipeline:export', ['pipeline' => (string) $pipeline->id, '--output' => $tempPath])
            ->expectsOutputToContain('Exported pipeline "Portable Flow"')
            ->assertSuccessful();

        $this
            ->artisan('pipeline:import', ['file' => $tempPath])
            ->expectsOutputToContain('(disabled)')
            ->assertSuccessful();

        Artisan::call('pipeline:import', ['file' => $tempPath, '--enable' => true, '--json' => true]);
        $enabledImport = json_decode(Artisan::output(), associative: true);

        expect($enabledImport['name'])->toBe('Portable Flow')->and($enabledImport['enabled'])->toBeTrue();
    } finally {
        if (is_string($tempPath) && is_file($tempPath)) {
            unlink($tempPath);
        }
    }

    $this
        ->artisan('pipeline:import', ['file' => '/nonexistent/pipeline.json'])
        ->expectsOutputToContain('not found or unreadable')
        ->assertFailed();

    $oversizedPath = tempnam(sys_get_temp_dir(), prefix: 'pipe-big-');

    try {
        file_put_contents($oversizedPath, str_repeat(' ', times: 524_300));

        $this
            ->artisan('pipeline:import', ['file' => $oversizedPath])
            ->expectsOutputToContain('512 KiB size limit')
            ->assertFailed();
    } finally {
        if (is_string($oversizedPath) && is_file($oversizedPath)) {
            unlink($oversizedPath);
        }
    }
});
