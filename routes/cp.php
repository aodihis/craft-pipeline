<?php

declare(strict_types=1);

use aodihis\craftpipeline\Http\Controllers\IndexController;
use Illuminate\Support\Facades\Route;

Route::get('pipeline', IndexController::class)->name('pipeline.index');
