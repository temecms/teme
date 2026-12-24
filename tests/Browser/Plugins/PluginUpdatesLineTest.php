<?php

declare(strict_types=1);

use App\Domain\Deployment\Health\Heartbeats;
use App\Domain\Plugins\Models\PluginRecord;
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

// The buttons that ask the installer for a change show it is working from the moment they are pressed (issue 560).

require_once __DIR__.'/../../Feature/Extensions/Admin/support.php';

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

    $this->root = extFolder(array_fill_keys(['tests/hello', 'tests/tables', 'tests/slotted'], ['type' => 'teme-plugin', 'version' => '1.0.0']));
    $release = $this->root.'/releases/'.basename((string) readlink($this->root.'/current'));

    foreach (['hello', 'tables', 'slotted'] as $plugin) {
        File::copyDirectory(PluginFixtures::path($plugin), "{$release}/vendor/tests/{$plugin}");
    }

    PluginFixtures::use(...array_map(fn (string $plugin): string => "{$release}/vendor/tests/{$plugin}", ['hello', 'tables', 'slotted']));
    app(Heartbeats::class)->beat(Heartbeats::INSTALLER);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->newer = fn (string $package, array $values = []) => DB::table('extension_updates')->insert(['package' => $package, 'kind' => 'plugin', 'installed' => '1.0.0', 'latest' => '1.3.0', 'released_at' => '2026-12-23 09:00:00+00', 'core' => 'x', 'found_at' => now(), ...$values]);
    $this->asked = function (string $package, string $status, array $values = []): string {
        $id = strtolower((string) Str::ulid());
        DB::table('extension_requests')->insert(['id' => $id, 'action' => 'update', 'kind' => 'plugin', 'package' => $package, 'constraint' => '^1.3.0', 'source_kind' => 'git', 'status' => $status, 'requested_by' => $this->admin->id, 'requested_at' => now(), ...$values]);

        return $id;
    };
    $this->strip = fn (string $code, string $words): string => "document.querySelector('[data-test=\"plugin-{$code}\"] [data-test=\"plugin-update-line\"]')?.innerText.includes(".json_encode($words).') === true';
    $this->actingAs($this->admin)->get(route('plugins.index'))->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('says a newer version is ready and what changed, and puts several in line with one button', function (): void {
    ($this->newer)('tests/hello', ['notes' => "- Picks stories by what they say\n- Fixes a **slow** page"]);
    ($this->newer)('tests/tables');
    ($this->newer)('tests/slotted', ['blocked' => 'It needs a newer Teme.']);

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins');
    cmWaitUntil($page, ($this->strip)('hello', 'Version 1.3.0 is ready'));
    $page->assertSee('2 plugins have updates.')
        ->assertSee('doesn’t work with this Teme yet')
        ->assertScript("document.querySelector('[data-test=\"plugins-tab-updates\"]').textContent === 'Updates2'")
        ->click('[data-test="plugin-hello"] [data-test="plugin-update-news"]')
        ->assertSee('Fixes a slow page');
    expect(cmAxeViolations($page))->toBe([])->and(cmSmallTargets($page)['small'])->toBe([]);
    $page->screenshot(true, 'plugins-updates-1280');

    $page->resize(375, 812);
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    expect(cmAxeViolations($page))->toBe([]);
    $page->screenshot(true, 'plugins-updates-375');
});

it('asks before a version that wants more access changes anything, and no keeps the one that runs', function (): void {
    PluginRecord::factory()->enabled()->create(['name' => 'tests/hello', 'code' => 'hello', 'version' => '1.0.0', 'consent' => PluginFixtures::agreed(PluginFixtures::manifest('hello'))]);
    $id = ($this->asked)('tests/hello', 'waiting', ['step' => 'validating', 'started_at' => now(), 'needs' => json_encode(['access' => ['package' => 'tests/hello', 'version' => '1.3.0', 'words' => ['See your pictures and files'], 'capabilities' => ['content.read', 'media.read'], 'hosts' => [], 'hooks' => []]])]);

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins');
    cmWaitUntil($page, ($this->strip)('hello', 'It needs your yes. Until then 1.0.0 stays.'));
    $page->click('[data-test="plugin-update-read"]');
    shellSettled($page, '[data-test="access-dialog"]');
    $page->assertSee('Hello 1.3.0 asks for more access')->assertSee('See your pictures and files')->assertSee('You agreed to this before');
    expect(cmAxeViolations($page))->toBe([]);
    $page->screenshot(false, 'plugins-access-1280');

    $page->click('[data-test="access-stay"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"fresh-password-input\"]') !== null");
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"access-dialog\"]') === null");
    expect(DB::table('extension_requests')->where('id', $id)->value('status'))->toBe('cancelled');
});

it('follows an update while the old version runs, says when one failed, and offers the way back', function (): void {
    ($this->asked)('tests/hello', 'running', ['step' => 'fetching', 'started_at' => now()]);
    ($this->asked)('tests/tables', 'failed', ['error' => 'It didn’t fit.', 'finished_at' => now()]);
    ($this->asked)('tests/slotted', 'done', ['finished_at' => now(), 'report' => json_encode(['before' => '0.9.0'])]);

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins');
    cmWaitUntil($page, ($this->strip)('hello', 'stays until this is done'));
    $page->assertScript(($this->strip)('tables', 'The update didn’t work. You still have 1.0.0.'))
        ->assertScript(($this->strip)('slotted', 'Go back to 0.9.0'));
    expect(cmAxeViolations($page))->toBe([]);
    $page->screenshot(true, 'plugins-progress-1280');
});

it('turns every plugin off from More, and back on', function (): void {
    foreach (['hello', 'slotted'] as $plugin) {
        PluginRecord::factory()->enabled()->create(['name' => "tests/{$plugin}", 'code' => $plugin, 'version' => '1.0.0', 'consent' => PluginFixtures::agreed(PluginFixtures::manifest($plugin))]);
    }

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins');
    $page->click('[data-test="plugins-more"]')->click('[data-test="plugins-all-off"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugins-all-off-confirm\"]') !== null");
    $page->click('[data-test="plugins-all-off-confirm"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugins-are-off\"]') !== null");
    expect(PluginRecord::query()->where('state', 'enabled')->count())->toBe(0);
    $page->screenshot(false, 'plugins-all-off');

    $page->click('[data-test="plugins-all-back"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"fresh-password-input\"]') !== null");
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugins-are-off\"]') === null");
    expect(PluginRecord::query()->where('state', 'enabled')->count())->toBe(2);
});
