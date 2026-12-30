<?php

/**
 * The page an app sends its person to when it connects by signing in, and its
 * two answers (issue 1880). Under the MCP server's address, not /admin: it is
 * the address the site gives apps.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Http\Mcp\AppPermissionController;
use Illuminate\Support\Facades\Route;

// The first is named as Passport names it: the MCP package gives apps that route's address.
Route::prefix('mcp/oauth')->middleware(['admin', 'auth', 'verified'])->group(function (): void {
    Route::get('authorize', [AppPermissionController::class, 'show'])->name('passport.authorizations.authorize');
    Route::post('allow', [AppPermissionController::class, 'allow'])->name('apps.allow');
    Route::post('refuse', [AppPermissionController::class, 'refuse'])->name('apps.refuse');
});
