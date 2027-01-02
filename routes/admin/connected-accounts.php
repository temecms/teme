<?php

/**
 * The routes of Settings › Connected accounts, where accounts on other
 * services are connected, signed in again, disconnected, and the site's own
 * app keys kept, or the apps Teme registered on a server forgotten.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

use App\Http\Admin\Settings\ConnectedAccountsController;
use Illuminate\Support\Facades\Route;

// At the group's own address, before settings/{group}, which would otherwise catch it.
Route::middleware('can:settings.accounts.manage')->group(function (): void {
    Route::get('settings/connected_accounts', [ConnectedAccountsController::class, 'show'])->name('settings.accounts');
    Route::post('settings/connected_accounts/connect', [ConnectedAccountsController::class, 'connect'])->middleware('throttle:20,1,account-connect:')->name('settings.accounts.connect');
    Route::get('settings/connected_accounts/callback', [ConnectedAccountsController::class, 'callback'])->name('settings.accounts.callback');
    Route::put('settings/connected_accounts/keys/{provider}', [ConnectedAccountsController::class, 'keys'])
        ->where('provider', '[a-z][a-z0-9-]{1,31}')
        ->name('settings.accounts.keys');
    Route::delete('settings/connected_accounts/registrations/{provider}/{server}', [ConnectedAccountsController::class, 'forget'])
        ->where('provider', '[a-z][a-z0-9-]{1,31}')
        ->where('server', '[A-Za-z0-9.-]{1,253}')
        ->name('settings.accounts.forget');
    Route::post('settings/connected_accounts/{account}/reconnect', [ConnectedAccountsController::class, 'reconnect'])
        ->where('account', '[0-9A-Za-z]{26}')
        ->middleware('throttle:20,1,account-reconnect:')
        ->name('settings.accounts.reconnect');
    Route::delete('settings/connected_accounts/{account}', [ConnectedAccountsController::class, 'destroy'])
        ->where('account', '[0-9A-Za-z]{26}')
        ->name('settings.accounts.destroy');
});
