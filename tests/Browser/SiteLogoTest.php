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

    cmWaitUntil($page, "document.querySelector('[data-test=\"design-publish\"]') === null");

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

    cmWaitUntil($page, "document.querySelector('[data-test=\"logo-and-icon\"] [data-test=\"media-preview\"]') !== null");

    $page->assertSeeIn('[data-test="logo-and-icon"]', 'A PNG, JPEG or WebP picture.')
        ->assertNoAccessibilityIssues(3);
})->with(['light', 'dark']);
