<?php

/**
 * The page an app sends its person to when it connects by signing in, its
 * answers and the page after them (issue 1880). Under the MCP server's
 * address, not /admin: it is the address the site gives apps.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

use App\Http\Mcp\AppPermissionController;
use Illuminate\Support\Facades\Route;

Route::prefix('mcp/oauth')->middleware('admin')->group(function (): void {
    // The first is named as Passport names it: the MCP package gives apps that route's address.
    Route::middleware(['auth', 'verified'])->group(function (): void {
        Route::get('authorize', [AppPermissionController::class, 'show'])->name('passport.authorizations.authorize');
        Route::post('allow', [AppPermissionController::class, 'allow'])->name('apps.allow');
        Route::post('refuse', [AppPermissionController::class, 'refuse'])->name('apps.refuse');
    });

    // A no needs nobody signed in.
    Route::post('decline', [AppPermissionController::class, 'decline'])->name('apps.decline');
    Route::get('answer', [AppPermissionController::class, 'answer'])->name('apps.answer');
});
