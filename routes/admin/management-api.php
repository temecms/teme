<?php

/**
 * The routes of Settings › Apps and AI assistants, where tokens are made and
 * what is connected is changed, looked into and stopped.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

use App\Http\Admin\Settings\ManagementApiController;
use Illuminate\Support\Facades\Route;

// Settings › Apps and AI assistants (docs/proposals/management-api.md), at its
// group's own address, before settings/{group}, which would otherwise catch it.
Route::middleware('can:api.keys.manage')->group(function (): void {
    Route::get('settings/management_api', [ManagementApiController::class, 'show'])->name('settings.management-api');
    Route::put('settings/management_api', [ManagementApiController::class, 'update'])->name('settings.management-api.update');
    Route::post('settings/management_api/keys', [ManagementApiController::class, 'store'])->name('settings.management-api.keys.store');
    Route::prefix('settings/management_api/keys/{key}')->where(['key' => '[0-9A-Za-z]{26}'])->group(function (): void {
        Route::patch('/', [ManagementApiController::class, 'change'])->name('settings.management-api.keys.change');
        Route::delete('/', [ManagementApiController::class, 'destroy'])->name('settings.management-api.keys.destroy');
        Route::get('changes', [ManagementApiController::class, 'changes'])->name('settings.management-api.keys.changes');
    });
    Route::post('settings/management_api/changes/{change}/undo', [ManagementApiController::class, 'undo'])
        ->where('change', '[0-9A-Za-z]{26}')
        ->name('settings.management-api.changes.undo');
});
