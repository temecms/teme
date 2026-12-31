<?php

/**
 * The site logo end to end (issue 22): chosen under Logo and icon on the
 * default theme's settings, published, and drawn in the public header;
 * the section passes axe in both schemes.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Teme\Contracts\Settings\SettingsReader;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; a real browser needs core's built script and styles.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    config(['teme.theme_paths' => []]);
    themeActivate('default');
    // As on a site that chose its theme on the screen (ThemesScreenTest).
    DB::table('settings')->where('group_key', 'design')->update(['version' => 1]);
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->admin)->get('/admin/themes/default/settings')->assertOk();
});

it('chooses a logo on the theme settings, publishes it, and the header shows it', function (): void {
    $logo = pageImage($this->admin, 480, 120);

    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/themes/default/settings');

    cmWaitUntil($page, "document.querySelector('[data-group=\"theme-settings-logo-and-icon\"]') !== null");
    $page->click('[data-group="theme-settings-logo-and-icon"]');

    cmWaitUntil($page, "document.querySelector('[data-test=\"logo-and-icon\"] [data-test=\"media-choose\"]') !== null");

    $page->assertSeeIn('[data-test="logo-hint"]', 'Your theme shows the logo in its header.')
        ->click('[aria-label="Choose picture for Logo"]')
        ->assertPresent('[role="listbox"]')
        // Wait for the dialog to settle before clicking inside it (issue 60).
        ->assertScript("Array.from(document.querySelectorAll('[data-slot=\"dialog-content\"], [data-slot=\"dialog-overlay\"]')).every((element) => element.getAnimations().length === 0)")
        ->click('[role="option"]')
        ->click('[data-test="media-modal-use"]')
        ->assertPresent('[data-test="logo-and-icon"] [data-test="media-preview"]');

    cmWaitUntil($page, "document.querySelector('[data-test=\"design-publish\"]') !== null && !document.querySelector('[data-test=\"design-publish\"]').disabled");

    $page->click('[data-test="design-publish"]');

    cmWaitUntil($page, "document.querySelector('[data-test=\"design-publish\"]').disabled");

    expect(app(SettingsReader::class)->string('design', 'site_logo'))->toBe($logo->id);

    $public = visit('/')->resize(1440, 900);

    $public->assertScript("document.querySelector('header h1 a img.site-logo')?.getAttribute('alt')", app(SettingsReader::class)->string('general', 'site_title'))
        ->assertScript("document.querySelector('header h1 a img.site-logo').getBoundingClientRect().height <= 56");
});

it('passes axe on Logo and icon in both schemes', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $logo = pageImage($this->admin, 480, 120);
    cmSettings(['site_logo' => $logo->id], 'design');

    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/themes/default/settings');

    cmWaitUntil($page, "document.querySelector('[data-group=\"theme-settings-logo-and-icon\"]') !== null");
    $page->click('[data-group="theme-settings-logo-and-icon"]');

    cmWaitUntil($page, "document.querySelector('[data-test=\"logo-and-icon\"] [data-test=\"media-preview\"]') !== null");

    $page->assertSeeIn('[data-test="logo-and-icon"]', 'A PNG, JPEG, WebP or SVG picture.');

    // The site in the preview frame is the theme's, and has its own checks.
    expect(cmAxeViolations($page))->toBe([]);
})->with(['light', 'dark']);

it('says on a text-only theme\'s settings that it shows the site title, not a logo', function (): void {
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    DB::table('settings')->where('group_key', 'design')->update(['version' => 1]);
    $this->actingAs($this->admin)->get('/admin/themes/good/settings')->assertOk();

    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/themes/good/settings');

    cmWaitUntil($page, "document.querySelector('[data-group=\"theme-settings-logo-and-icon\"]') !== null");
    $page->click('[data-group="theme-settings-logo-and-icon"]');

    cmWaitUntil($page, "document.querySelector('[data-test=\"logo-hint\"]') !== null");

    $page->assertSeeIn('[data-test="logo-hint"]', 'Your current theme shows the site title, not a logo. The logo is still used for search engines, and by any theme that shows one.');
});

/**
 * A logo of this size, its files copied to where the test server serves
 * them (the fake media disk is not served), chosen as the site's logo;
 * its ID, for removing those files afterwards.
 */
function logoServed(User $admin, int $width, int $height): string
{
    $media = pageImage($admin, $width, $height);

    // The public disk is served from public/storage, the link `storage:link` makes.
    if (! file_exists(public_path('storage'))) {
        File::link(storage_path('app/public'), public_path('storage'));
    }

    foreach (Storage::disk('media')->allFiles($media->id) as $path) {
        Storage::disk('public')->put($path, (string) Storage::disk('media')->get($path));
    }

    cmSettings(['site_logo' => $media->id], 'design');

    return $media->id;
}

it('caps the logo\'s height on a phone in every header layout, a tall square mark too', function (string $layout, int $width, int $height): void {
    $served = logoServed($this->admin, $width, $height);
    cmSettings(['header_layout' => $layout], 'theme.default');

    // The theme's built styles are served from public/themes, the link `teme:themes:link` makes.
    $styles = public_path('themes/default');
    $linked = ! file_exists($styles);

    if ($linked) {
        File::ensureDirectoryExists(public_path('themes'));
        File::link(base_path('themes/default/public'), $styles);
    }

    try {
        visit('/')->resize(375, 812)
            ->assertScript("(() => { const logo = document.querySelector('header h1 a img.site-logo'); return logo !== null && logo.complete && logo.naturalWidth > 0; })()")
            ->assertScript("(() => { const box = document.querySelector('header h1 a img.site-logo').getBoundingClientRect(); return box.height > 0 && box.height <= 40.5 && box.right <= window.innerWidth; })()")
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    } finally {
        Storage::disk('public')->deleteDirectory($served);

        if ($linked && is_link($styles)) {
            unlink($styles);
        }
    }
})->with([
    'stacked, a wide logo' => ['stacked', 960, 240],
    'centred, a wide logo' => ['centred', 960, 240],
    'left, a wide logo' => ['left', 960, 240],
    'stacked, a tall square mark' => ['stacked', 800, 800],
    'centred, a tall square mark' => ['centred', 800, 800],
]);
