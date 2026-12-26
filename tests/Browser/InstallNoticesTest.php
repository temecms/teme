<?php

declare(strict_types=1);

use App\Domain\Deployment\Health\Heartbeats;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Fixtures\Plugins\PluginFixtures;

// What the Install requests tab held, where it is looked for (issue 1751).

require_once __DIR__.'/../Feature/Extensions/Admin/support.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (CommentsScreenTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    Cache::flush();
    config(['teme.extensions.packagist' => true]);
    $this->root = extFolder(['tests/hello' => ['type' => 'teme-plugin', 'version' => '1.1.0']], earlier: 1);
    [$this->from, $this->now] = extReleases($this->root);
    extRelease($this->root, $this->from, ['tests/hello' => '1.0.0']);
    $folder = "{$this->root}/releases/{$this->now}/vendor/tests/hello";
    File::copyDirectory(PluginFixtures::path('hello'), $folder);
    PluginFixtures::use($folder);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->actingAs($this->admin)->get(route('plugins.index'))->assertOk();
    $this->actingAs($this->admin)->get(route('themes.index'))->assertOk();
});

afterEach(fn () => File::deleteDirectory($this->root));

it('shows an install that failed where it was asked for, asks again, follows it and says it is waiting, with axe', function (string $kind, int $width): void {
    $path = $kind === 'plugin' ? '/admin/plugins' : '/admin/themes';
    $fits = 'document.documentElement.scrollWidth <= document.documentElement.clientWidth';
    app(Heartbeats::class)->beat(Heartbeats::INSTALLER);
    extRequestRow('failed', ['kind' => $kind, 'package' => 'acme/tips', 'error' => 'The download didn’t match what the directory lists.']);

    $page = cmSignIn($this->admin)->resize($width, 900)->navigate($path)
        ->assertSee('acme/tips couldn’t be installed')
        ->assertSee('The download didn’t match what the directory lists.')
        ->assertDontSee('Install requests')
        ->assertScript($fits, true);
    cmNoAccessibilityIssues($page, 3);

    // The other page says nothing of it.
    $page->navigate($kind === 'plugin' ? '/admin/themes' : '/admin/plugins')->assertDontSee('acme/tips')->navigate($path);

    cmClick($page, '[data-test="install-failed"] [data-test="install-open"]');
    shellSettled($page, '[data-test="extension-request-sheet"]');
    $page->keys('[data-test="extension-request-sheet"]', 'Escape');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-request-sheet"]\') === null');

    cmClick($page, '[data-test="install-again"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    shellSettled($page, '[data-slot="dialog-content"]');
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="install-running"]\') !== null');
    $page->assertSee('acme/tips is being installed')->assertMissing('[data-test="install-failed"]');

    // It follows the installer by itself, through a question, to the end.
    DB::table('extension_requests')->where('status', 'requested')->update(['status' => 'waiting', 'step' => 'validating', 'needs' => json_encode(['files' => ['acme/tips' => ['helpers.php']]])]);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="install-waiting"]\') !== null');
    $page->assertSee('acme/tips waits for your agreement')->assertScript($fits, true);
    DB::table('extension_requests')->where('status', 'waiting')->update(['status' => 'done', 'finished_at' => now()]);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="install-waiting"]\') === null');
    $page->assertSee('acme/tips is installed.');
})->with(['plugin', 'theme'])->with([1366, 390]);

it('says that an install waits for an installer that isn’t running, and how to start it', function (): void {
    extRequestRow('requested', ['package' => 'acme/tips']);

    $page = cmSignIn($this->admin)->resize(390, 844)->navigate('/admin/plugins')
        ->assertSee('acme/tips is waiting: the installer isn’t running');
    cmNoAccessibilityIssues($page, 3);
    cmClick($page, '[data-test="install-stopped"] [data-test="install-open"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-commands"]\') !== null');
});

it('closes a failure for good', function (): void {
    extRequestRow('failed', ['package' => 'acme/tips', 'error' => 'No.']);

    $page = cmSignIn($this->admin)->navigate('/admin/plugins');
    cmClick($page, '[data-test="install-failed"] [aria-label="Dismiss"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="install-failed"]\') === null');
    $page->navigate('/admin/plugins')->assertMissing('[data-test="install-failed"]');
});

it('undoes the last change from More, naming it, and only on the page it belongs to', function (int $width): void {
    app(Heartbeats::class)->beat(Heartbeats::INSTALLER);
    extRequestRow('done', ['action' => 'update', 'package' => 'tests/hello', 'from_release' => $this->from, 'to_release' => $this->now]);

    $page = cmSignIn($this->admin)->resize($width, 900)->navigate('/admin/themes')->assertMissing('[data-test="themes-more"]')->navigate('/admin/plugins');
    cmClick($page, '[data-test="plugins-more"]');
    cmClick($page, '[data-test="extension-undo"]');
    shellSettled($page, '[data-slot="dialog-content"]');
    $page->assertSee('Undo the last change?')->assertSee('Hello was changed from 1.0.0 to 1.1.0')->assertSee('Version 1.0.0 comes back.');
    cmNoAccessibilityIssues($page, 3);
    $page->press('Undo it');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    shellSettled($page, '[data-slot="dialog-content"]');
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="install-running"]\') !== null');
    $page->assertSee('The last change is being undone');

    expect(DB::table('extension_requests')->where('action', 'rollback')->where('status', 'requested')->count())->toBe(1);
})->with([1366, 390]);

it('offers the undo of a theme’s change on Themes', function (): void {
    extRequestRow('done', ['action' => 'install', 'kind' => 'theme', 'package' => 'acme/harbour', 'from_release' => $this->from, 'to_release' => $this->now]);
    $page = cmSignIn($this->admin)->navigate('/admin/themes');
    cmClick($page, '[data-test="themes-more"]');
    $page->assertPresent('[data-test="extension-undo"]');
});

it('lists the saved sources where one is added, and removes one', function (string $path): void {
    DB::table('extension_sources')->insert(['id' => strtolower((string) Str::ulid()), 'kind' => 'composer', 'label' => 'Fine Forms', 'url' => 'https://packages.example.com', 'username' => null, 'credential' => encrypt('key', false), 'created_at' => now(), 'updated_at' => now()]);

    $page = cmSignIn($this->admin)->resize(390, 844)->navigate($path);
    $page->click('[data-test="add-zip-tab"]')->click('[data-test="add-advanced"]')
        ->assertSee('Fine Forms')->assertSee('key kept')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    cmNoAccessibilityIssues($page, 3);
    cmClick($page, '[data-test="extension-source-remove"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null || document.querySelector(\'[data-test="extension-sources"]\') === null');

    if (DB::table('extension_sources')->exists()) {
        shellSettled($page, '[data-slot="dialog-content"]');
        $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
        cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-sources"]\') === null');
    }

    expect(DB::table('extension_sources')->count())->toBe(0);
})->with(['/admin/plugins/add', '/admin/themes/add']);
