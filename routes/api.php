<?php

/**
 * The API's routes, under /api, answered before the public site.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

use App\Http\Api\Manage\Middleware\AnswerManageApi;
use App\Http\Api\Manage\Middleware\AuthenticateApiKey;
use App\Http\Api\Manage\Middleware\EnsureManageApiOn;
use App\Http\Api\Manage\Middleware\ThrottleManageAddress;
use App\Http\Api\Manage\Middleware\ThrottleManageKey;
use App\Http\Api\Middleware\AnswerAsApi;
use App\Http\Api\Middleware\EnsureApiOn;
use App\Http\Api\V1\NotFoundController;
use App\Http\Mcp\Middleware\AuthenticateApp;
use App\Http\Mcp\RegisterAppController;
use App\Http\Mcp\SiteServer;
use App\Http\Site\Middleware\MarkCacheable;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Controllers\AccessTokenController;

// The API (I-3324): loaded in the api group, before routes/public.php, so
// every address under /api is answered here and never by the public site.

// A part's routes go in routes/api/*.php, required here, so they are added
// before the catch-all. A route registered anywhere else names its middleware
// in one call, Route::middleware(['api', 'throttle:api', …])->prefix('api/v1'):
// a second middleware() call on the registrar replaces the first. The limit
// comes first, so an api_off answer is counted too.
Route::prefix('api/v1')->middleware(['throttle:api', EnsureApiOn::class])->group(function (): void {
    require __DIR__.'/api/catalogue.php';
    require __DIR__.'/api/items.php';
});

// The management API (docs/proposals/management-api.md): its own switch,
// signed in with a key, limited per address and per key, and never stored
// by the page cache, so the API group's ETag and cache mark are left out.
Route::prefix('api/manage/v1')
    ->middleware([AnswerManageApi::class, ThrottleManageAddress::class, EnsureManageApiOn::class, AuthenticateApiKey::class, ThrottleManageKey::class])
    ->withoutMiddleware([AnswerAsApi::class, MarkCacheable::class])
    ->group(base_path('routes/api/manage.php'));

// The site as an MCP server (issue 1880), behind the management API's switch,
// signed in and limited as it is. A GET is routes/public.php's: a page of the
// site's own may have this address.
Route::middleware([AnswerManageApi::class, ThrottleManageAddress::class, EnsureManageApiOn::class])
    ->withoutMiddleware([AnswerAsApi::class, MarkCacheable::class])
    ->group(function (): void {
        Mcp::web('mcp', SiteServer::class)->middleware([AuthenticateApp::class, ThrottleManageKey::class])->name('mcp.server');
        // How an app without a token connects: it learns where to sign in, registers itself, sends its
        // person to routes/admin/apps.php and trades the code it gets for a token.
        Mcp::oauthRoutes('mcp/oauth', registration: false);
        Route::post('mcp/oauth/register', RegisterAppController::class)->middleware('throttle:30,1,app-register:')->name('mcp.oauth.register');
        Route::post('mcp/oauth/token', [AccessTokenController::class, 'issueToken'])->middleware('throttle:60,1,app-token:')->name('passport.token');
    });

// Anything else under /api, in any case: a problem, never the public site,
// whatever the switch says. The public site reads addresses in any case,
// so /API/… is the API's too.
Route::match(['GET', 'HEAD'], '{api}/{rest?}', NotFoundController::class)->where('api', '(?i:api)')->where('rest', '.*')->middleware('throttle:api')->name('api.not-found')->fallback();
