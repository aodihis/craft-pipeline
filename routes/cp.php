<?php

declare(strict_types=1);

use aodihis\craftpipeline\Http\Controllers\DeletePipelineController;
use aodihis\craftpipeline\Http\Controllers\DryRunController;
use aodihis\craftpipeline\Http\Controllers\DuplicatePipelineController;
use aodihis\craftpipeline\Http\Controllers\EditController;
use aodihis\craftpipeline\Http\Controllers\ExportPipelineController;
use aodihis\craftpipeline\Http\Controllers\ImportPipelineController;
use aodihis\craftpipeline\Http\Controllers\IndexController;
use aodihis\craftpipeline\Http\Controllers\PausePipelineController;
use aodihis\craftpipeline\Http\Controllers\ResumePipelineController;
use aodihis\craftpipeline\Http\Controllers\RetryRunController;
use aodihis\craftpipeline\Http\Controllers\RunController;
use aodihis\craftpipeline\Http\Controllers\RunPipelineController;
use aodihis\craftpipeline\Http\Controllers\RunsController;
use aodihis\craftpipeline\Http\Controllers\RunStatusController;
use aodihis\craftpipeline\Http\Controllers\SavePipelineController;
use aodihis\craftpipeline\Http\Controllers\SettingsController;
use aodihis\craftpipeline\Http\Controllers\TestHttpRequestController;
use aodihis\craftpipeline\Plugin;
use CraftCms\Cms\Http\Middleware\RequireAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware('can:' . Plugin::PERMISSION_MANAGE_PIPELINES)->group(static function (): void {
    Route::get('pipeline', IndexController::class)->name('pipeline.index');

    Route::post('pipeline', SavePipelineController::class)->name('pipeline.store');

    Route::post('pipeline/import', ImportPipelineController::class)->name('pipeline.import');

    Route::get('pipeline/new', EditController::class)->name('pipeline.new');

    Route::get('pipeline/{id}', EditController::class)->whereNumber('id')->name('pipeline.edit');

    Route::put('pipeline/{id}', SavePipelineController::class)->whereNumber('id')->name('pipeline.update');

    Route::delete('pipeline/{id}', DeletePipelineController::class)->whereNumber('id')->name('pipeline.delete');

    Route::post('pipeline/{id}/duplicate', DuplicatePipelineController::class)
        ->whereNumber('id')
        ->name('pipeline.duplicate');

    Route::get('pipeline/{id}/export', ExportPipelineController::class)->whereNumber('id')->name('pipeline.export');

    Route::post('pipeline/{id}/pause', PausePipelineController::class)->whereNumber('id')->name('pipeline.pause');

    Route::post('pipeline/{id}/resume', ResumePipelineController::class)->whereNumber('id')->name('pipeline.resume');

    Route::post('pipeline/{id}/run', RunPipelineController::class)->whereNumber('id')->name('pipeline.run');

    Route::post('pipeline/{id}/dry-run', DryRunController::class)->whereNumber('id')->name('pipeline.dryRun');

    Route::post('pipeline/test-http', TestHttpRequestController::class)->name('pipeline.testHttp');

    Route::post('pipeline/runs/{id}/retry', RetryRunController::class)->whereNumber('id')->name('pipeline.runs.retry');
});

Route::middleware('can:' . Plugin::PERMISSION_VIEW_RUNS)->group(static function (): void {
    Route::get('pipeline/runs', RunsController::class)->name('pipeline.runs');

    Route::get('pipeline/runs/{id}', RunController::class)->whereNumber('id')->name('pipeline.runs.show');

    Route::get('pipeline/runs/{id}/status', RunStatusController::class)->whereNumber('id')->name(
        'pipeline.runs.status',
    );
});

Route::middleware(RequireAdmin::class)->group(static function (): void {
    Route::get('pipeline/settings', SettingsController::class)->name('pipeline.settings');
});
