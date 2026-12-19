<?php

declare(strict_types=1);

use aodihis\craftpipeline\Http\Controllers\EditController;
use aodihis\craftpipeline\Http\Controllers\IndexController;
use aodihis\craftpipeline\Http\Controllers\RunsController;
use aodihis\craftpipeline\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('pipeline', IndexController::class)->name('pipeline.index');

Route::get('pipeline/new', EditController::class)->name('pipeline.new');

Route::get('pipeline/runs', RunsController::class)->name('pipeline.runs');

Route::get('pipeline/settings', SettingsController::class)->name('pipeline.settings');

Route::get('pipeline/{id}', EditController::class)->whereNumber('id')->name('pipeline.edit');
