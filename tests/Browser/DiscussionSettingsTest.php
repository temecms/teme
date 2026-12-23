<?php

declare(strict_types=1);

use App\Domain\Settings\Modules;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Teme\Contracts\Settings\SettingsReader;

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

    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    // Warm the screen before the browser's first visit (I-638, B-356).
    $this->actingAs($this->admin)->get(route('settings.discussion'))->assertOk();
});

it('passes axe on Settings › Discussion, every target 24 pixels or more, in the light and dark schemes (D17)', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmSignIn($this->admin)
        ->navigate('/admin/settings/discussion')
        ->assertSee('Comments on this site')
        ->assertSee('Privacy');
    cmNoAccessibilityIssues($page, 3);

    $targets = cmSmallTargets($page);

    expect($targets['small'])->toBe([])
        ->and($targets['checked'])->toBeGreaterThan(0);
})->with(['light', 'dark']);

it('switches comments off, leaving the switch alone on the page, and on again (E1)', function (): void {
    cmSignIn($this->admin)
        ->navigate('/admin/settings/discussion')
        ->click('#field-comments')
        ->assertSee('Comments switched off.')
        ->assertSee('Comments are off, so the settings for them are hidden.')
        ->assertDontSee('Where comments are open')
        ->click('#field-comments')
        ->assertSee('Comments switched on.')
        ->assertSee('Where comments are open');

    expect(Modules::on(Modules::COMMENTS))->toBeTrue();
});

it('greys the settings another one makes useless, says why, and keeps them (issues 1203 and 1204)', function (): void {
    $state = fn (string $key): string => "(() => { const one = document.getElementById('field-{$key}'); return (one.matches(':disabled') ? 'grey ' : 'live ') + one.getAttribute('aria-checked'); })()";

    $page = cmSignIn($this->admin)->navigate('/admin/settings/discussion')
        ->assertScript($state('ask_website'), 'live true')
        ->assertScript($state('approve_returning'), 'live true')
        ->click('#field-signed_in_only')
        ->assertSee('Only guests are asked, and guests can’t comment now.')
        ->assertScript($state('ask_website'), 'grey true')
        ->assertScript($state('approve_returning'), 'live true')
        ->click('#field-hold_all')
        ->assertSee('Not used while every comment is held.')
        ->assertScript($state('approve_returning'), 'grey true')
        // The hold list and the links rule still work, so they stay live.
        ->assertScript("document.getElementById('field-hold_links').matches(':disabled') || document.getElementById('field-hold_list').matches(':disabled')", false);
    cmNoAccessibilityIssues($page, 3);

    $page->click('[data-test="settings-save"]')->assertSee('Settings saved.');

    $saved = app(SettingsReader::class)->group('discussion');
    expect($saved['signed_in_only'])->toBeTrue()
        ->and($saved['ask_website'])->toBeTrue()
        ->and($saved['approve_returning'])->toBeTrue();
});
