<?php

declare(strict_types=1);

use App\Domain\ManageApi\Apps\AppAccess;
use App\Domain\ManageApi\ManageApiSettings;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature\ManageApi\ManageApiFixture;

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
    $this->writer = User::factory()->create(['name' => 'Wyn Writer'])->assignRole('author');

    // Signs Ada in and confirms her password first, as making a key asks (I-1091).
    $this->signInConfirmed = fn (): mixed => cmSignIn($this->admin)
        ->navigate(route('password.confirm', [], false))
        ->type('#password', 'password')
        ->click('[data-test="confirm-password-button"]')
        ->assertPathIs('/admin');

    // The plugin's assertSee() looks once and answers at once (issue #83).
    $this->seen = fn (mixed $page, string $text): mixed => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($text, JSON_THROW_ON_ERROR).')');

    // Warm the screen before the browser's first visit (I-638).
    $this->actingAs($this->admin)->get(route('settings.management-api'))->assertOk();
});

it('turns it on, makes a token whose secret is shown once with Copy, and revokes it', function (): void {
    $page = ($this->signInConfirmed)()->navigate('/admin/settings/management_api');
    ($this->seen)($page, 'Nothing is connected yet.');

    $page->click('[data-test="management-api-switch"]');
    ($this->seen)($page, 'Apps and AI assistants are on.');

    expect(ManageApiSettings::on())->toBeTrue();
    // Saved at once, so nothing waits to be saved (issue 1640).
    cmSettled($page);
    $page->assertDontSee('unsaved change');

    $page->click('[data-test="api-key-add"]');
    shellSettled($page, '[data-test="api-key-dialog"]')
        ->type('#api-key-name', 'Importer')
        ->click('#api-key-person')
        ->click('[role="option"] >> text="Wyn Writer"');
    cmWaitUntil($page, "document.querySelector('[role=\"listbox\"]') === null");

    $page->click('[data-test="access-set-publish"]')
        ->click('[data-test="api-key-create"]');

    cmWaitUntil($page, "document.querySelector('[data-test=\"api-key-secret\"]') !== null");
    $secret = $page->script("document.querySelector('[data-test=\"api-key-secret\"]').value");

    expect($secret)->toMatch('/^teme_[0-9A-Za-z]{40}$/')
        ->and(DB::table('api_keys')->value('token_hash'))->toBe(hash('sha256', $secret));

    // Headless Chromium has no clipboard to grant; a stand-in keeps what Copy writes.
    $page->script('navigator.clipboard.writeText = (text) => { window.__copied = text; return Promise.resolve(); }');
    $page->click('[data-test="api-key-secret-copy"]');
    ($this->seen)($page, 'Copied');
    $page->assertScript('window.__copied', $secret);

    // Over plain http a browser offers no clipboard: Copy still copies the token (issue 1315).
    $page->script("Object.defineProperty(navigator, 'clipboard', { value: undefined, configurable: true }); document.addEventListener('copy', () => { window.__older = document.activeElement.value; }, { once: true });");
    $page->click('[data-test="api-key-secret-copy"]');
    cmWaitUntil($page, 'window.__older !== undefined');
    $page->assertScript('window.__older', $secret)
        ->assertScript('document.querySelector("[data-test=api-key-address]").value.endsWith("/mcp")', true)
        ->assertSee('you won’t see it again')
        ->click('[data-test="api-key-done"]');

    cmWaitUntil($page, "document.querySelector('[role=\"dialog\"]') === null && document.querySelector('[data-test=\"connection\"]') !== null");
    $page->assertScript('document.querySelector("[data-test=connection]").innerText.includes("Write and publish · as Wyn Writer")', true)
        ->assertScript('document.body.innerText.includes('.json_encode($secret, JSON_THROW_ON_ERROR).')', false)
        ->click('[data-test="connection-open"]');
    shellSettled($page, '[data-test="connection-sheet"]');
    ($this->seen)($page, 'Nothing yet. Each change it makes is listed here.');
    $page->click('[data-test="connection-stop"]');

    ($this->seen)($page, 'Stop “Importer”?');
    $page->click('[role="dialog"] >> text="Keep it"');
    cmWaitUntil($page, '!document.body.innerText.includes("Stop “Importer”?")');
    $page->click('[data-test="connection-stop"]');
    ($this->seen)($page, 'Stop “Importer”?');
    // The sheet's own button has the same words.
    $page->click('[data-slot="dialog-content"] >> text="Revoke token"');
    ($this->seen)($page, 'Stopped. It is refused from now on.');
    ($this->seen)($page, 'Nothing is connected yet.');

    expect(DB::table('api_keys')->whereNotNull('revoked_at')->count())->toBe(1);
});

it('opens one that is connected, undoes what it did and changes what it may do', function (string $scheme, int $width): void {
    ManageApiFixture::on(1000);
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $secret = ManageApiFixture::key($this->admin, AppAccess::abilitiesOf(['read', 'draft', 'trash', 'delete']), 'My AI app');
    $ask = fn (string $method, string $path, array $body = []) => $this->json($method, '/api/manage/v1/'.$path, $body, ManageApiFixture::headers($secret));
    $id = $ask('POST', 'items', ['type' => 'post', 'title' => 'Winter market opens on Friday', 'html' => '<p>Boats.</p>'])->assertCreated()->json('data.id');
    $gone = $ask('POST', 'items', ['type' => 'post', 'title' => 'A test', 'html' => '<p>x</p>'])->json('data.id');
    $ask('POST', "items/{$gone}/trash")->assertOk();
    $ask('DELETE', "items/{$gone}")->assertOk();
    $revision = $ask('GET', 'items/'.$id)->json('data.revision');
    $ask('PATCH', 'items/'.$id, ['based_on' => $revision, 'title' => 'Wrong title'])->assertOk();

    $page = ($this->signInConfirmed)()->resize($width, 900)->navigate('/admin/settings/management_api');
    ($this->seen)($page, '5 changes');
    $page->click('[data-test="connection-open"]');
    shellSettled($page, '[data-test="connection-sheet"]');
    ($this->seen)($page, 'Changed the title of “Wrong title”');
    $page->assertScript('document.querySelector("[data-test=connection-changes]").innerText.includes("Can’t be undone")', true);
    cmNoAccessibilityIssues($page, 3);
    $page->screenshot(false, "connection-sheet-{$scheme}-{$width}");

    $page->click('[data-test="connection-changes"] li:first-child [data-test="connection-undo"]');
    cmWaitUntil($page, 'document.querySelector("[data-test=connection-changes] li").innerText.includes("Undone")');
    expect(DB::table('content_revisions')->where('id', DB::table('contents')->where('id', $id)->value('working_revision_id'))->value('title'))->toBe('Winter market opens on Friday');

    // The one before it: the post has moved on since, so it says so in its place.
    $page->click('[data-test="connection-changes"] li:last-child [data-test="connection-undo"]');
    ($this->seen)($page, 'It has been changed since, so nothing was undone.');

    $page->assertScript('document.querySelector("[data-test=connection-save]").disabled', true)
        ->click('[data-test="connection-sheet"] [data-test="access-set-read"]')
        ->click('[data-test="connection-save"]');
    ($this->seen)($page, 'My AI app may do this from now on.');
    expect(json_decode((string) DB::table('api_keys')->value('abilities')))->toBe(['site.read', 'content.read', 'media.read']);
    cmNoJavaScriptErrors($page);
})->with(['light', 'dark'])->with([1280, 390]);

it('asks for the password on one ground, its buttons included, and passes axe (issue 1927)', function (string $scheme, int $width): void {
    ManageApiFixture::on();
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 800), '/admin/settings/management_api');
    ($this->seen)($page, 'Connect an app');
    $page->click('[data-test="api-key-add"]');
    shellSettled($page, '[data-test="api-key-dialog"]')->type('#api-key-name', 'Importer')
        ->assertSee('For apps that ask for a token, and for scripts.')
        ->click('[data-test="api-key-create"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-slot="fresh-password"]\') !== null');

    // Nothing between a button and the panel has a ground of its own, and the buttons stay inside it.
    $page->assertScript(<<<'JS'
        (() => {
            const panel = document.querySelector('[data-slot="fresh-password"]');
            const button = panel.querySelector('[data-test="fresh-password-confirm"]');
            const grounds = [];
            for (let part = button.parentElement; part !== panel; part = part.parentElement) grounds.push(getComputedStyle(part).backgroundColor);
            return grounds.every((ground) => ground === 'rgba(0, 0, 0, 0)') && button.getBoundingClientRect().bottom < panel.getBoundingClientRect().bottom;
        })()
        JS, true);
    cmNoAccessibilityIssues($page, 3);
    $page->screenshot(false, "fresh-password-inline-{$scheme}-{$width}");
})->with(['light', 'dark'])->with([1280, 390]);

it('passes axe on Settings › Apps and AI assistants, every target 24 pixels or more, at 1280 and 375 pixels, in both schemes', function (string $scheme, int $width): void {
    ManageApiFixture::key($this->writer, ['site.read'], 'Importer');
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmNavigate(cmSignIn($this->admin)->resize($width, $width === 375 ? 812 : 900), '/admin/settings/management_api');
    ($this->seen)($page, 'Importer');

    $page->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
    cmNoAccessibilityIssues($page, 3);

    $targets = cmSmallTargets($page);

    expect($targets['small'])->toBe([])
        ->and($targets['checked'])->toBeGreaterThan(0);
    $page->screenshot(true, "apps-{$scheme}-{$width}");
})->with(['light', 'dark'])->with([1280, 375]);
