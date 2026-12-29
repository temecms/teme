<?php

/**
 * The management API's routes, signed in with a key.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

use App\Http\Api\Manage\ItemsController;
use App\Http\Api\Manage\LookupController;
use App\Http\Api\Manage\MeController;
use App\Http\Api\Manage\MediaController;
use App\Http\Api\Manage\Middleware\RequireApiAbility;
use App\Http\Api\Manage\TermsController;
use App\Http\Api\Manage\ToolsController;
use Illuminate\Support\Facades\Route;

// The management API's routes (docs/proposals/management-api.md), inside
// the group routes/api.php gives them: signed in with a key, never cached.
// Each route names the abilities a key needs; the person's own permission
// is the Operation's to decide.

Route::get('me', MeController::class)->name('api.manage.me');

Route::middleware(RequireApiAbility::class.':site.read')->group(function (): void {
    Route::get('taxonomies/{taxonomy}/terms', [LookupController::class, 'terms'])
        ->where('taxonomy', '[a-z][a-z0-9_-]*')
        ->name('api.manage.terms');
    Route::get('people', [LookupController::class, 'people'])->name('api.manage.people');
    Route::get('languages', [LookupController::class, 'languages'])->name('api.manage.languages');
    Route::get('tools', [ToolsController::class, 'index'])->name('api.manage.tools');
});

// Plugins' tools (issue 785): tools.run is the Operations' to check, so a
// call without it is logged as a refusal like any other.
Route::post('tools/{plugin}/{tool}/preview', [ToolsController::class, 'preview'])
    ->where(['plugin' => '[a-z0-9][a-z0-9-]*', 'tool' => '[a-z][a-z0-9-]*'])
    ->name('api.manage.tools.preview');
Route::post('tools/{plugin}/{tool}/run', [ToolsController::class, 'run'])
    ->where(['plugin' => '[a-z0-9][a-z0-9-]*', 'tool' => '[a-z][a-z0-9-]*'])
    ->name('api.manage.tools.run');

Route::middleware(RequireApiAbility::class.':media.write')->group(function (): void {
    Route::post('media', [MediaController::class, 'store'])->name('api.manage.media.store');
    Route::patch('media/{media}', [MediaController::class, 'update'])->where('media', '[0-9A-Za-z]{26}')->name('api.manage.media.update');
});

// ApiMedia and TermActions ask for the rest's abilities (issue 1880).
Route::get('media', [MediaController::class, 'index'])->name('api.manage.media.index');
Route::get('media/{media}', [MediaController::class, 'show'])->where('media', '[0-9A-Za-z]{26}')->name('api.manage.media.show');
Route::post('media/{media}/trash', [MediaController::class, 'trash'])->where('media', '[0-9A-Za-z]{26}')->name('api.manage.media.trash');
Route::post('media/{media}/restore', [MediaController::class, 'untrash'])->where('media', '[0-9A-Za-z]{26}')->name('api.manage.media.restore');
Route::delete('media/{media}', [MediaController::class, 'destroy'])->where('media', '[0-9A-Za-z]{26}')->name('api.manage.media.destroy');

Route::post('taxonomies/{taxonomy}/terms', [TermsController::class, 'store'])->where('taxonomy', '[a-z][a-z0-9_-]*')->name('api.manage.terms.store');
Route::patch('taxonomies/{taxonomy}/terms/{term}', [TermsController::class, 'update'])
    ->where(['taxonomy' => '[a-z][a-z0-9_-]*', 'term' => '[0-9A-Za-z]{26}'])->name('api.manage.terms.update');
Route::delete('taxonomies/{taxonomy}/terms/{term}', [TermsController::class, 'destroy'])
    ->where(['taxonomy' => '[a-z][a-z0-9_-]*', 'term' => '[0-9A-Za-z]{26}'])->name('api.manage.terms.destroy');

// content.publish too, to publish or schedule: ApiItems asks for it then.
Route::post('items', [ItemsController::class, 'store'])
    ->middleware(RequireApiAbility::class.':content.write')
    ->name('api.manage.items.store');

// Items that exist (issues 1878, 1880): SiteItems and ItemActions ask for
// each ability, since some depend on whether the item is live.
Route::get('items', [ItemsController::class, 'index'])->name('api.manage.items.index');
Route::prefix('items/{item}')->where(['item' => '[0-9A-Za-z]{26}'])->name('api.manage.items.')->group(function (): void {
    Route::get('/', [ItemsController::class, 'show'])->name('show');
    Route::patch('/', [ItemsController::class, 'update'])->name('update');
    Route::delete('/', [ItemsController::class, 'destroy'])->name('destroy');
    Route::get('revisions', [ItemsController::class, 'revisions'])->name('revisions');
    Route::get('revisions/{revision}', [ItemsController::class, 'revision'])->where('revision', '[0-9A-Za-z]{26}')->name('revision');
    Route::post('revisions/{revision}/restore', [ItemsController::class, 'restoreRevision'])->where('revision', '[0-9A-Za-z]{26}')->name('restore-revision');
    Route::post('publish', [ItemsController::class, 'publish'])->name('publish');
    Route::post('unpublish', [ItemsController::class, 'unpublish'])->name('unpublish');
    Route::post('unschedule', [ItemsController::class, 'unschedule'])->name('unschedule');
    Route::post('trash', [ItemsController::class, 'trash'])->name('trash');
    Route::post('restore', [ItemsController::class, 'untrash'])->name('restore');
});
