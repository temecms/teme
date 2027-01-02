<?php

/**
 * What the admin does when Teme does not answer a save with a page. A proxy's
 * 503 during an update is carried on once Teme answers, and the save lands
 * once. A proxy's 502 is never replayed: the person is asked to save again.
 * A reply that may or may not have saved says so, and the form keeps what was
 * typed. No raw reply is drawn in Inertia's overlay.
 *
 * The browser's save requests to the General settings screen are rerouted,
 * while a window flag is set, to a route that fails the way a proxy, a broken
 * server or a dropped line does. The route is registered by the test, so the
 * same process answers it.
 *
 * @package Teme
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Backups\Operations\Input\RequestBackupInput;
use App\Domain\Backups\Operations\RequestBackup;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Backups\FixedRecoveryKeys;
use Tests\Fixtures\Backups\RunnableBackups;
use Tests\Fixtures\Backups\TemporaryRepository;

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

    // A proxy answering for a container being swapped: a 503 that Teme does not send.
    Route::any('/_proxy-unavailable', fn () => abort(503));
    // A proxy's bad gateway while the container is swapped.
    Route::any('/_proxy-bad-gateway', fn () => abort(502));
    // Teme's own failure: a server error.
    Route::any('/_server-error', fn () => abort(500));
    // A proxy's plain 404 while the container is swapped.
    Route::any('/_proxy-missing', fn () => response('404 page not found', 404)->header('Content-Type', 'text/plain'));
    // Teme's own 404 for a page that is gone, such as an item someone deleted.
    Route::any('/_missing', fn () => abort(404));
    // A proxy that holds the save open for a few seconds before it answers with a 503.
    Route::any('/_slow-unavailable', function (): void {
        sleep(3);

        abort(503);
    });
    // The session has expired.
    Route::any('/_session-expired', fn () => abort(419));
    // More requests in a minute than the button allows.
    Route::any('/_too-many', fn () => abort(429));

    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
});

/** The site title as the database holds it, so a test can tell a save from a reply. */
function calmSiteTitle(): ?string
{
    $held = json_decode((string) (DB::table('settings')->where('group_key', 'general')->value('overrides') ?? '{}'), true);

    return is_array($held) ? ($held['site_title'] ?? null) : null;
}

/** Opens General settings, types a new site title and clicks Save. */
function calmSave(mixed $page, string $title): void
{
    cmWaitUntil($page, "document.querySelectorAll('[data-test=\"settings-panel\"]').length === 5");

    $page->type('#field-site_title', $title);
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-bar\"]').hidden === false");
    $page->click('[data-test="save-bar"] button[type="submit"]');
}

it('carries a save on through a 503 once Teme answers, and the save lands once', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_proxy-unavailable');
    calmSave($page, 'The Garden City Ledger');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');
    $page->assertScript('document.body.innerText.includes("TemeCMS is updating. This page carries on in a moment.")')
        ->assertScript('document.getElementById("inertia-error-dialog") === null');

    expect(calmSiteTitle())->toBeNull();

    calmReroute($page, null);

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"]\') === null');

    expect(calmSiteTitle())->toBe('The Garden City Ledger');
    // The save's own callbacks ran, so the bar no longer says there are unsaved changes.
    $page->assertScript('document.querySelector(\'[data-test="save-bar"]\').hidden === true')
        ->assertScript('document.getElementById("inertia-error-dialog") === null')
        ->assertScript('document.querySelector("#field-site_title").value === "The Garden City Ledger"');
});

it('does not replay a save after a 502, asks for a save again, and keeps what was typed', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_proxy-bad-gateway');
    calmSave($page, 'The Garden City Ledger');

    // The save is not repeated: the check is a GET, and Teme answers it.
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="warn"]\') !== null');
    $page->assertScript('document.body.innerText.includes("Check your changes and save again.")')
        ->assertScript('document.getElementById("inertia-error-dialog") === null')
        ->assertScript('document.querySelector("#field-site_title").value === "The Garden City Ledger"');

    expect(calmSiteTitle())->toBeNull();
});

it('says the site did not answer after a 500 on a save, and keeps what was typed', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_server-error');
    calmSave($page, 'The Garden City Ledger');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="warn"]\') !== null');
    $page->assertScript('document.body.innerText.includes("The site didn’t answer, so this may not have saved. Check it, then try again.")')
        ->assertScript('document.getElementById("inertia-error-dialog") === null')
        ->assertScript('document.querySelector("#field-site_title").value === "The Garden City Ledger"');
});

it('says nothing was saved when Teme answers a save with its own 404', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_missing');
    calmSave($page, 'The Garden City Ledger');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="warn"]\') !== null');
    $page->assertScript('document.body.innerText.includes("Something went wrong, so nothing was saved. Try again.")')
        ->assertScript('document.querySelector("#field-site_title").value === "The Garden City Ledger"');
});

it('says the session expired after a 419 on a save', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_session-expired');
    calmSave($page, 'The Garden City Ledger');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="warn"]\') !== null');
    $page->assertScript('document.body.innerText.includes("Your session has expired, so nothing was saved. Sign in again.")');
});

it('asks for a save again after a dropped connection on a save, and writes nothing', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    // A port nothing listens on: the browser reports a dropped connection.
    calmReroute($page, 'http://127.0.0.1:9/');
    calmSave($page, 'The Garden City Ledger');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="warn"]\') !== null');
    $page->assertScript('document.body.innerText.includes("Check your changes and save again.")')
        ->assertScript('document.querySelector("#field-site_title").value === "The Garden City Ledger"');

    expect(calmSiteTitle())->toBeNull();
});

it('carries a save on through a proxy\'s plain 404 once Teme answers, and the save lands once', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_proxy-missing');
    calmSave($page, 'The Garden City Ledger');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');
    expect(calmSiteTitle())->toBeNull();

    calmReroute($page, null);

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"]\') === null');
    expect(calmSiteTitle())->toBe('The Garden City Ledger');
});

it('lets a sidebar prefetch go while a save is in flight, and does not mistake it for the save\'s failure', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    // The proxy holds the save for three seconds, so the hover happens while it is in flight.
    calmReroute($page, '/_slow-unavailable');
    calmSave($page, 'The Garden City Ledger');

    // The hovered page's prefetch is sent to a closed port, so it fails: a network error for another URL.
    calmReroute($page, 'http://127.0.0.1:9/', '/admin/comments', 'GET');
    cmAnswer($page, "() => { document.querySelector('a[href=\"/admin/comments\"]').dispatchEvent(new MouseEvent('mouseover', { bubbles: true })); return true; }");

    cmWaitUntil($page, '(window.__calmSeen || 0) >= 2');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');

    calmReroute($page, null);

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"]\') === null');

    expect(calmSiteTitle())->toBe('The Garden City Ledger');
    $page->assertScript('window.location.pathname === "/admin/settings/general"')
        ->assertScript('!document.body.innerText.includes("Check your changes and save again.")');
});

it('stops retrying a save after two minutes, then says nothing was saved', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_proxy-unavailable');
    calmSave($page, 'The Garden City Ledger');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');

    // The clock moves on by more than two minutes, so the next retry finds the time spent is too long.
    cmAnswer($page, '() => { const real = Date.now; Date.now = () => real() + 150000; return true; }');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="warn"]\') !== null');
    $page->assertScript('document.body.innerText.includes("Something went wrong, so nothing was saved. Try again.")');

    expect(calmSiteTitle())->toBeNull();
});

it('drops a waiting save when the person starts another visit, and sends no more saves', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_proxy-unavailable');
    calmSave($page, 'The Garden City Ledger');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');

    $posts = cmAnswer($page, '() => window.__calmSeen');
    expect($posts)->toBe(1);

    // Leaving a form with unsaved changes asks first; the person answers Discard and leave.
    cmAnswer($page, "() => { document.querySelector('a[href=\"/admin/comments\"]').click(); return true; }");
    cmWaitUntil($page, "[...document.querySelectorAll('button')].some((button) => button.textContent.trim() === 'Discard and leave')");
    cmAnswer($page, "() => { [...document.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Discard and leave').click(); return true; }");

    cmWaitUntil($page, 'window.location.pathname === "/admin/comments"');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"]\') === null');

    calmReroute($page, null);
    usleep(4000000);

    expect(cmAnswer($page, '() => window.__calmSeen'))->toBe(1);
    expect(calmSiteTitle())->toBeNull();
});

it('shows the notice when Teme\'s own HTML 404 answers a save, not the overlay', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/admin/no-such-page-for-calm');
    calmSave($page, 'The Garden City Ledger');

    // Teme's own 404 on a save: the overlay is cancelled, and the notice says nothing was saved.
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="warn"]\') !== null');

    $page->assertScript('document.getElementById("inertia-error-dialog") === null')
        ->assertScript('document.body.innerText.includes("Something went wrong, so nothing was saved. Try again.")');
    expect(calmSiteTitle())->toBeNull();
});

it('says to wait a minute when there were too many requests, and keeps what was typed (issue 2121)', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_too-many');
    calmSave($page, 'The Garden City Ledger');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="warn"]\') !== null');
    $page->assertScript('document.querySelector(\'[data-test="connection-notice"]\').innerText.trim() === "Too many tries. Wait a minute, then try again."')
        ->assertScript('document.querySelector("#field-site_title").value === "The Garden City Ledger"');
    expect(calmSiteTitle())->toBeNull();
});

it('keeps a page visit waiting while the connection drops,then opens the page once Teme answers', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    // A port nothing listens on: the visit's request is a dropped connection.
    calmReroute($page, 'http://127.0.0.1:9/', '/admin/comments', 'GET');
    cmAnswer($page, "() => { document.querySelector('a[href=\"/admin/comments\"]').click(); return true; }");

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');
    $page->assertScript('document.getElementById("inertia-error-dialog") === null');

    calmReroute($page, null, '/admin/comments', 'GET');

    cmWaitUntil($page, 'window.location.pathname === "/admin/comments"');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"]\') === null');
});

it('shows the validation errors of a carried-on save, clears the notice, and writes nothing invalid', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_proxy-unavailable');
    // Spaces are not a title: the server trims them, finds it empty, and answers with the validation error.
    calmSave($page, '   ');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');

    calmReroute($page, null);

    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"]\') === null');
    cmWaitUntil($page, 'document.body.innerText.includes("The Site title field is required.")');

    expect(calmSiteTitle())->toBeNull();
    $page->assertScript('document.querySelector("#field-site_title").value.trim() === ""');
});

/** Records every request the page sends, with its status, so a test can tell a poll from a save. */
function calmLogRequests(mixed $page): void
{
    cmAnswer($page, "() => { window.__calmLog = []; const open = XMLHttpRequest.prototype.open; XMLHttpRequest.prototype.open = function (method, url, ...rest) { const entry = { method: String(method), url: String(url), openedAt: Date.now(), status: null }; window.__calmLog.push(entry); this.addEventListener('loadend', () => { entry.status = this.status; }); return open.call(this, method, url, ...rest); }; return true; }", 'calmLog');
}

/** The page's poll requests that were answered, opened after $after and before $before (or any time when $before is null). */
function calmPollsBetween(array $log, int $after, ?int $before): array
{
    return array_values(array_filter($log, fn (array $entry): bool => $entry['method'] === 'GET'
        && str_ends_with($entry['url'], '/admin/tools/backups')
        && $entry['status'] === 200
        && $entry['openedAt'] > $after
        && ($before === null || $entry['openedAt'] < $before)));
}

it('carries a save on a polling page through a 503 once, while the poll asks during the wait and sends no second save', function (): void {
    FixedRecoveryKeys::bind([3, 7]);
    config(['teme.backups.cache_path' => '']);
    $folder = TemporaryRepository::freshFolder();
    $backups = RunnableBackups::atFolders(1);
    app(RequestBackup::class)->execute(new RequestBackupInput((string) $this->admin->id));

    try {
        // A backup waits, so the page polls, and its Cancel is the save.
        $page = cmSignIn($this->admin)->navigate('/admin/tools/backups');
        cmWaitUntil($page, 'document.querySelector(\'[data-test="backup-job-cancel"]\') !== null');
        calmLogRequests($page);

        calmReroute($page, '/_proxy-unavailable', '/cancel', 'POST');
        $page->click('[data-test="backup-job-cancel"]');
        cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');

        // Let the page poll at least once while the save waits, before Teme answers the save again.
        cmWaitUntil($page, "(() => { const first = window.__calmLog.find((entry) => entry.method === 'POST'); return first !== undefined && window.__calmLog.some((entry) => entry.method === 'GET' && entry.url.endsWith('/admin/tools/backups') && entry.status === 200 && entry.openedAt > first.openedAt); })()");

        calmReroute($page, null, '/cancel', 'POST');
        cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"]\') === null');

        $state = cmAnswer($page, '() => ({ log: window.__calmLog, real: window.__calmReal || 0 })');
        $saves = array_values(array_filter($state['log'], fn (array $entry): bool => $entry['method'] === 'POST'));
        $statuses = array_column($saves, 'status');

        // Only the proxy's 503s until Teme answers, then once, carried on, to Teme: the save reaches Teme exactly once.
        expect(array_pop($statuses))->toBe(200)
            ->and(array_values(array_unique($statuses)))->toBe([503]);
        expect($state['real'])->toBe(1);

        // A poll asked for the page while the save waited. The save cancels the job, so the page stops polling after it.
        expect(calmPollsBetween($state['log'], $saves[0]['openedAt'], $saves[array_key_last($saves)]['openedAt']))->not->toBeEmpty();
    } finally {
        $backups->delete();
        TemporaryRepository::remove($folder);
    }
});

it('says to check and save again when a poll runs during a save a proxy answered with a 502, and sends the save no more', function (): void {
    FixedRecoveryKeys::bind([3, 7]);
    config(['teme.backups.cache_path' => '']);
    $folder = TemporaryRepository::freshFolder();
    $backups = RunnableBackups::atFolders(1);
    app(RequestBackup::class)->execute(new RequestBackupInput((string) $this->admin->id));

    try {
        $page = cmSignIn($this->admin)->navigate('/admin/tools/backups');
        cmWaitUntil($page, 'document.querySelector(\'[data-test="backup-job-cancel"]\') !== null');
        calmLogRequests($page);

        calmReroute($page, '/_proxy-bad-gateway', '/cancel', 'POST');
        $page->click('[data-test="backup-job-cancel"]');
        cmWaitUntil($page, 'document.body.innerText.includes("Check your changes and save again.")');

        $state = cmAnswer($page, '() => ({ log: window.__calmLog, real: window.__calmReal || 0 })');
        $saves = array_values(array_filter($state['log'], fn (array $entry): bool => $entry['method'] === 'POST'));

        // The save was not repeated, and the poll kept asking during the wait.
        expect(array_column($saves, 'status'))->toBe([502]);
        expect($state['real'])->toBe(0);
        expect(calmPollsBetween($state['log'], $saves[0]['openedAt'], null))->not->toBeEmpty();
        $page->assertScript('document.getElementById("inertia-error-dialog") === null');
    } finally {
        $backups->delete();
        TemporaryRepository::remove($folder);
    }
});

/** Opens the personalise menu and ticks Media, which is a plain router.reload({ only: ['nav'] }) after its preference is saved. */
function calmTickMedia(mixed $page): void
{
    $page->click('[data-test="personalise-menu"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="personalise-menu-panel"]\') !== null');
    $page->click('[data-test="personalise-media"]');
}

it('keeps a save waiting through a plain router.reload() during its wait, and carries it on once', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_proxy-unavailable');
    calmSave($page, 'The Garden City Ledger');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');

    calmTickMedia($page);
    // Let the preference save and its plain reload finish, in the browser, while the save waits.
    cmAnswer($page, 'async () => { await new Promise((resolve) => setTimeout(resolve, 1500)); return true; }', 'calmPause');

    // The reload is not the save's visit, so the save still waits and its notice stays.
    $page->assertScript('document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');

    calmReroute($page, null);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"]\') === null');

    expect(calmSiteTitle())->toBe('The Garden City Ledger');
    expect(cmAnswer($page, '() => window.__calmReal || 0'))->toBe(1);
});

it('keeps a save waiting when a background reload during its wait fails, and carries it on once', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/settings/general');

    calmReroute($page, '/_proxy-unavailable');
    calmSave($page, 'The Garden City Ledger');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');

    // The page's own reload is answered with a server error while the save waits.
    calmReroute($page, '/_server-error', '/admin/settings/general', 'GET');
    calmTickMedia($page);
    cmWaitUntil($page, '(window.__calmSeen || 0) >= 2');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"][data-tone="info"]\') !== null');

    calmReroute($page, null);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="connection-notice"]\') === null');

    expect(calmSiteTitle())->toBe('The Garden City Ledger');
    expect(cmAnswer($page, '() => window.__calmReal || 0'))->toBe(1);
});

it('draws Teme\'s own 404 page for a signed-in GET, with its own text', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900);
    cmNavigate($page, '/admin/no-such-page-for-calm');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="error-404-in-admin"]\') !== null');
    $page->assertScript('document.body.innerText.includes("Error 404")');
});

it('draws Teme\'s own 403 page for a signed-in GET, with its own text', function (): void {
    $author = User::factory()->create(['name' => 'Ada Author'])->assignRole('author');

    $page = cmSignIn($author)->resize(1440, 900);
    cmNavigate($page, '/admin/settings/ai');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="error-403-in-admin"]\') !== null');
    $page->assertScript('document.body.innerText.includes("Settings is for administrators.")');
});
