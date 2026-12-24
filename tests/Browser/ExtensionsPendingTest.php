<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Events\Validated;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Tests\Fixtures\Plugins\PluginFixtures;

// The buttons that ask the installer for a change show it is working from the moment they are pressed (issue 560).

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

    $root = extFolder(['tests/hello' => ['type' => 'teme-plugin', 'version' => '1.0.0']]);
    $release = $root.'/releases/'.basename((string) readlink($root.'/current'));
    File::copyDirectory(PluginFixtures::path('hello'), "{$release}/vendor/tests/hello");
    PluginFixtures::use("{$release}/vendor/tests/hello");
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->actingAs($this->admin)->get(route('plugins.index'))->assertOk();
});

/**
 * Makes recording a request take two seconds, as a slow server would, and notes each recording in the file $log.
 */
function pendingSlowAsks(string $log): void
{
    DB::listen(function ($query) use ($log): void {
        if (str_starts_with($query->sql, 'insert into "extension_requests"')) {
            file_put_contents($log, "recorded\n", FILE_APPEND);
            sleep(2);
        }
    });
}

it('shows the Update button working at once after the password, and sends nothing on a second click', function (): void {
    $log = sys_get_temp_dir().'/teme-pending-'.bin2hex(random_bytes(4)).'.log';
    pendingSlowAsks($log);
    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins');

    cmClick($page, '[data-test="plugin-menu"] >> nth=0');
    cmClick($page, '[data-test="plugin-version"]');
    shellSettled($page, '[data-test="extension-change-dialog"]');
    cmClick($page, '[data-test="extension-change-confirm"]');

    // The confirmation has lapsed: the first send is answered 423 and the password is asked for in place.
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    shellSettled($page, '[data-slot="dialog-content"]');
    $page->type('[data-test="fresh-password-input"]', 'password');
    cmClick($page, '[data-test="fresh-password-confirm"]');

    // The prompt closes and the button under it is busy again, with its words kept; a second press sends nothing.
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') === null');
    $page->assertScript('(() => { const button = document.querySelector(\'[data-test="extension-change-confirm"]\'); const busy = button?.getAttribute("aria-busy") === "true" && button.querySelector("[data-slot=spinner]") !== null; button?.click(); return busy; })()', true);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-request-sheet"]\') !== null');

    $page->assertDontSee('Another plugin or theme request is under way');

    expect(DB::table('extension_requests')->where('package', 'tests/hello')->count())->toBe(1)
        ->and(file($log, FILE_IGNORE_NEW_LINES))->toBe(['recorded']);

    @unlink($log);
});

it('sends one password confirmation when Enter is pressed twice in the password field', function (): void {
    $log = sys_get_temp_dir().'/teme-pending-'.bin2hex(random_bytes(4)).'.log';

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins');

    // Checking the password takes a second, as on a busy server, and each check is noted.
    Event::listen(Validated::class, function () use ($log): void {
        file_put_contents($log, "checked\n", FILE_APPEND);
        sleep(1);
    });
    cmClick($page, '[data-test="plugin-menu"] >> nth=0');
    cmClick($page, '[data-test="plugin-version"]');
    shellSettled($page, '[data-test="extension-change-dialog"]');
    cmClick($page, '[data-test="extension-change-confirm"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    shellSettled($page, '[data-slot="dialog-content"]');

    $page->type('[data-test="fresh-password-input"]', 'password')
        ->keys('[data-test="fresh-password-input"]', 'Enter')
        ->keys('[data-test="fresh-password-input"]', 'Enter');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-request-sheet"]\') !== null');

    expect(@file($log, FILE_IGNORE_NEW_LINES))->toBe(['checked']);

    @unlink($log);
});
