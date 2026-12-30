<?php

/**
 * Tests that a plugin's own picture stands beside its name in the menu, in Go to and at the
 * head of its page, and that its menu icon stands there when it ships none (issue 1193).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;

// The fixture's own classes first: loaded from the copy made below, a later file in the same worker couldn't load them.
foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/workbench/src/*.php') ?: [] as $file) {
    require_once $file;
}

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (CommentsScreenTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    $this->start = function (bool $pictured): void {
        $image = imagecreatetruecolor(64, 64);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 13, 110, 90));
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        PluginFixtures::use($pictured
            ? PluginFixtures::copy('workbench', ['icon' => 'art/icon.png'], files: ['art/icon.png' => $png])
            : PluginFixtures::copy('workbench'));
        $manifest = app(PluginRegistry::class)->find('tests/workbench')->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/workbench', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
        app(PluginLoader::class)->load();
        lscrPrefer($this->admin, ['nav.pinned' => ['plugin.workbench']]);

        // Warm the screen before the browser's first visit (I-638, B-356).
        $this->actingAs($this->admin)->get(route('plugins.area.settings', ['code' => 'workbench']))->assertOk();
    };

    // What stands before the plugin's name in one place: a loaded picture, an icon, or neither.
    $this->mark = fn (mixed $page, string $within): string => $page->script(<<<JS
        () => {
            const place = document.querySelector('{$within}');
            const picture = place?.querySelector('img');

            return picture ? (picture.naturalWidth > 0 && picture.alt === '' ? 'picture' : 'broken') : place?.querySelector('svg') ? 'icon' : 'neither';
        }
        JS);
});

afterEach(function (): void {
    PluginFixtures::forget();
});

it('shows a plugin the same way in the menu, at the head of its page and in Go to', function (bool $pictured, int $width, string $scheme): void {
    ($this->start)($pictured);
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $expected = $pictured ? 'picture' : 'icon';
    $loaded = '[...document.images].every((image) => image.complete)';
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/plugin/workbench/settings');
    shellSettled($page, '[data-slot="page-header"] [data-slot="plugin-icon"]');
    cmWaitUntil($page, $loaded);

    expect(($this->mark)($page, '[data-slot="page-header"] [data-slot="plugin-icon"]'))->toBe($expected);

    if ($width < 768) {
        $page->click('button[aria-label="Open menu"]');
    }

    cmWaitUntil($page, 'document.querySelector(\'[data-test="nav-plugin.workbench"]\') !== null && '.$loaded);
    expect(($this->mark)($page, '[data-test="nav-plugin.workbench"]'))->toBe($expected);
    cmNoAccessibilityIssues($page, 3);

    $page = cmNavigate($page, '/admin/tools');
    // As its button does, which stands in the menu or in a phone's top bar.
    $page->script("() => window.dispatchEvent(new Event('teme:palette'))");
    shellSettled($page, '[data-slot="dialog-content"]');
    $page->type('[role="combobox"]', 'workbench');
    cmWaitUntil($page, 'document.querySelector(\'[role="group"][aria-label="Go to"] [role="option"]\')?.textContent.includes("Workbench") === true && '.$loaded);
    expect(($this->mark)($page, '[role="group"][aria-label="Go to"] [role="option"]'))->toBe($expected);
})->with([[true, 1280, 'light'], [true, 375, 'dark'], [false, 1280, 'dark'], [false, 375, 'light']]);
