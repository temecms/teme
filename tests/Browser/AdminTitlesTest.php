<?php

/**
 * Every admin tab names the page and then the site, so two sites open side
 * by side read apart (issue 167): each admin screen, a thing's own screens,
 * a rename that reaches the tab without a reload, and the pages before
 * sign-in.
 *
 * @package Teme
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteEntry;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Tests\Fixtures\Import\ImportRecords;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    cmSettings(['site_title' => 'The Garden City Ledger'], 'general');
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PlacardArea::reset();
    PluginFixtures::use('placard');
    $manifest = PluginFixtures::manifest('placard');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

/** Waits until the tab reads a page part and then $site, and returns the title. */
function titlesFor(mixed $page, string $site): string
{
    $pattern = json_encode('^.+ - '.preg_quote($site, '/').'$', JSON_THROW_ON_ERROR);
    cmWaitUntil($page, "document.readyState === 'complete' && new RegExp({$pattern}).test(document.title)");

    return (string) $page->script('() => document.title');
}

/**
 * Every admin GET address that takes no parameter and answers an
 * administrator with an admin page, as a path.
 *
 * @return list<string>
 */
function titlesAdminPaths(mixed $test, User $admin): array
{
    $paths = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        /** @var RouteEntry $route */
        $uri = $route->uri();

        if (! in_array('GET', $route->methods(), true) || str_contains($uri, '{') || ! ($uri === 'admin' || str_starts_with($uri, 'admin/'))) {
            continue;
        }

        $response = $test->actingAs($admin)->get('/'.$uri);
        $original = $response->baseResponse->getStatusCode() === 200 ? ($response->baseResponse->original ?? null) : null;

        if ($original instanceof View && array_key_exists('page', $original->getData())) {
            $paths[] = '/'.$uri;
        }
    }

    return array_values(array_unique($paths));
}

it('ends every admin screen\'s tab with the site title, after a page part of its own', function (): void {
    $post = aiDraft($this->admin, 'The ferry is late.', 'Fares rise on Monday.');
    $source = ImportRecords::source(['created_by' => $this->admin->id]);
    $paths = [
        ...titlesAdminPaths($this, $this->admin),
        "/admin/content/{$post->id}/edit",
        "/admin/tools/import/{$source}",
        '/admin/plugin/placard',
    ];

    // Enough of the admin that a route list gone wrong shows here.
    expect(count($paths))->toBeGreaterThan(30);

    $page = cmSignIn($this->admin)->resize(1440, 900);
    $titles = [];

    foreach ($paths as $path) {
        cmNavigate($page, $path);
        $titles[$path] = titlesFor($page, 'The Garden City Ledger');
    }

    expect($titles['/admin'])->toBe('Home - The Garden City Ledger')
        ->and($titles["/admin/content/{$post->id}/edit"])->toStartWith('Edit: ')
        ->and($titles["/admin/tools/import/{$source}"])->toBe('Import '.parse_url(ImportRecords::ADDRESS, PHP_URL_HOST).' - The Garden City Ledger');
});

it('names the site\'s new title in the tab as soon as it is saved, without a reload', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900);
    cmNavigate($page, '/admin/settings/general');
    titlesFor($page, 'The Garden City Ledger');
    cmWaitUntil($page, "document.querySelectorAll('[data-test=\"settings-panel\"]').length === 4");
    $page->script('() => { window.titlesSamePage = true; }');

    $page->type('#field-site_title', 'Harbour Notes');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-bar\"]').hidden === false");
    $page->click('[data-test="save-bar"] button[type="submit"]');

    expect(titlesFor($page, 'Harbour Notes'))->toEndWith(' - Harbour Notes');
    // Still the same document: the page was not loaded again.
    $page->assertScript('window.titlesSamePage === true');
});

it('names the site on the pages before sign-in', function (): void {
    $page = visit('/admin/login');
    expect(titlesFor($page, 'The Garden City Ledger'))->toBe('Sign in - The Garden City Ledger');

    cmNavigate($page, '/admin/forgot-password');
    expect(titlesFor($page, 'The Garden City Ledger'))->toBe('Forgotten your password? - The Garden City Ledger');

    cmNavigate($page, '/admin/reset-password/a-token?email=ada%40example.com');
    expect(titlesFor($page, 'The Garden City Ledger'))->toBe('Reset your password - The Garden City Ledger');
});
