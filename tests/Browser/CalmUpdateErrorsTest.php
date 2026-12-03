<?php

/**
 * What the admin does when Teme does not answer a save with a page: a proxy's
 * 502 during an update shows a calm bar that carries the save on once Teme
 * answers, a Teme 500 shows its own notice, and the form keeps what was typed.
 * No raw reply is drawn in Inertia's overlay.
 *
 * The browser's requests to the General settings screen are rerouted, while a
 * window flag is set, to a route that fails the way a proxy or a broken server
 * does. The route is registered by the test, so the same process answers it.
 *
 * @package Teme
 * @license MIT
 */

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    // A proxy answering for a container being swapped: a plain 502, not an Inertia page.
    Route::any('/_proxy-reply', fn () => abort(502));
    // Teme's own failure: a server error that is not an Inertia page.
    Route::any('/_server-error', fn () => abort(500));

    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
});

/**
 * Sends the General settings requests to $target while it is set, or to the
 * real server when $target is null. Installed once per page; the window flag
 * is what the test flips.
 */
function calmReroute(mixed $page, ?string $target): void
{
    cmAnswer($page, "() => {
        const open = XMLHttpRequest.prototype.open;

        if (!window.__calmInstalled) {
            window.__calmInstalled = true;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                if (window.__calmTarget && String(url).includes('/admin/settings/general')) {
                    url = window.__calmTarget;
                }

                return open.call(this, method, url, ...rest);
            };
        }

        window.__calmTarget = ".json_encode($target).';
        return true;
    }', 'calmReroute');
}

it('shows the calm bar and no overlay while a proxy answers, then carries the save on when Teme answers', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');
    cmWaitUntil($page, "document.querySelectorAll('[data-test=\"settings-panel\"]').length === 4");

    calmReroute($page, '/_proxy-reply');

    $page->type('#field-site_title', 'The Garden City Ledger');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-bar\"]').hidden === false");
    $page->click('[data-test="save-bar"] button[type="submit"]');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');

    $page->assertScript('document.body.innerText.includes("TemeCMS is updating. This page carries on in a moment.")')
        ->assertScript('document.getElementById("inertia-error-dialog") === null');

    calmReroute($page, null);

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"]\') === null');

    $page->assertScript('document.getElementById("inertia-error-dialog") === null')
        ->assertScript('document.querySelector("#field-site_title").value === "The Garden City Ledger"');
});

it('keeps what was typed after a 500 and says nothing was saved, with no overlay', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');
    cmWaitUntil($page, "document.querySelectorAll('[data-test=\"settings-panel\"]').length === 4");

    calmReroute($page, '/_server-error');

    $page->type('#field-site_title', 'The Garden City Ledger');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-bar\"]').hidden === false");
    $page->click('[data-test="save-bar"] button[type="submit"]');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="warn"]\') !== null');

    $page->assertScript('document.body.innerText.includes("Something went wrong, so nothing was saved. Try again.")')
        ->assertScript('document.getElementById("inertia-error-dialog") === null')
        ->assertScript('document.querySelector("#field-site_title").value === "The Garden City Ledger"');
});
