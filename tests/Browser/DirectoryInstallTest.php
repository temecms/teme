<?php

declare(strict_types=1);

use App\Domain\Deployment\Health\Heartbeats;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Extensions\GitHubAnswers;
use Tests\Fixtures\Plugins\PluginFixtures;

// Installing a plugin from Teme's directory, from the Add sheet.

require_once __DIR__.'/../Feature/Extensions/Admin/support.php';
require_once __DIR__.'/../Feature/Extensions/Sources/directory-support.php';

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

    Cache::flush();
    extFolder();
    $keys = dirKeys();
    config(['teme.directory.public_keys' => [$keys['public']]]);
    dirServe(dirFiles($keys['secret'], [
        dirPackage('acme/links', listing: ['label' => 'Link suggestions', 'summary' => 'Suggests internal links.', 'picked' => true]),
        dirPackage('acme/quiet', 'theme', listing: ['label' => 'Quiet']),
    ]));
    $this->admin = User::factory()->create()->assignRole('administrator');

    // Warm the screen before the browser's first visit (I-638, B-356).
    $this->actingAs($this->admin)->get(route('plugins.index'))->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('opens Add a plugin on the directory, shows one plugin’s page, and follows its install to Turn it on, with axe, at each width and scheme', function (int $width, string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $fits = 'document.documentElement.scrollWidth <= document.documentElement.clientWidth';

    $page = cmSignIn($this->admin)->resize($width, $width === 375 ? 812 : 900)->navigate('/admin/plugins');
    $page->click('[data-test="plugins-add"]');
    cmWaitUntil($page, 'document.querySelectorAll(\'[data-test="directory-result"]\').length === 1');
    $page->assertPathIs('/admin/plugins/add')
        ->assertSee('Link suggestions')
        ->assertSee('Teme’s pick')
        ->assertSee('Upload a ZIP')
        ->assertSee('From GitHub')
        ->assertDontSee('Quiet');
    cmNoAccessibilityIssues($page, 3)
        ->assertScript($fits, true);
    $page->screenshot(true, "add-plugin-{$scheme}-{$width}");

    $page->click('[data-test="directory-result"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="package-permissions"]\') !== null');
    shellSettled($page, '[data-test="package-sheet"]');
    $page->assertSee('Read your posts, pages and other content, including drafts')
        ->assertSee('Connects to api.example.org');
    cmNoAccessibilityIssues($page, 3)
        ->assertScript($fits, true);
    $page->screenshot(false, "add-plugin-sheet-{$scheme}-{$width}");

    app(Heartbeats::class)->beat(Heartbeats::INSTALLER);
    $page->click('[data-test="package-install"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="install-dialog"]\') !== null');
    shellSettled($page, '[data-test="install-dialog"]');
    $page->assertSee('Installing Link suggestions')->assertSee('Checking it is safe to add');
    cmNoAccessibilityIssues($page, 3);

    $row = DB::table('extension_requests')->where('package', 'acme/links')->first();
    expect($row->source_kind)->toBe('directory')->and($row->constraint)->toBe('^1.2.0');

    // The installer ends with the plugin in place: the page offers to turn it on.
    PluginFixtures::use(PluginFixtures::copy('hello', ['name' => 'acme/links', 'label' => 'Link suggestions'], files: ['composer.json' => str_replace('tests/hello', 'acme/links', (string) file_get_contents(PluginFixtures::path('hello').'/composer.json'))]));
    DB::table('extension_requests')->where('id', $row->id)->update(['status' => 'done', 'finished_at' => now()]);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="consent-dialog"]\') !== null');
    shellSettled($page, '[data-test="consent-dialog"]');
    $page->assertSee('Link suggestions is ready')->assertSee('It is installed and still off.');
    cmNoAccessibilityIssues($page, 3);
    $page->screenshot(false, "add-plugin-ready-{$scheme}-{$width}");

    $page->click('[data-test="consent-confirm"]');
    cmWaitUntil($page, 'location.pathname === "/admin/plugins"');
    expect(DB::table('plugins')->where('name', 'acme/links')->value('state'))->toBe('enabled');
})->with([1280, 375])->with(['light', 'dark']);

it('stays in the directory when an installed plugin is left for later (issue 2048)', function (): void {
    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins/add');
    cmWaitUntil($page, 'document.querySelectorAll(\'[data-test="directory-result"]\').length === 1');
    $page->click('[data-test="directory-result"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="package-permissions"]\') !== null');
    shellSettled($page, '[data-test="package-sheet"]');
    app(Heartbeats::class)->beat(Heartbeats::INSTALLER);
    $page->click('[data-test="package-install"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="install-dialog"]\') !== null');
    PluginFixtures::use(PluginFixtures::copy('hello', ['name' => 'acme/links', 'label' => 'Link suggestions'], files: ['composer.json' => str_replace('tests/hello', 'acme/links', (string) file_get_contents(PluginFixtures::path('hello').'/composer.json'))]));
    DB::table('extension_requests')->where('package', 'acme/links')->update(['status' => 'done', 'finished_at' => now()]);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="consent-dialog"]\') !== null');
    shellSettled($page, '[data-test="consent-dialog"]');

    $page->click('[data-test="consent-dialog"] button:text-is("Later")');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="consent-dialog"]\') === null && document.querySelector(\'[data-test="directory-result"]\')?.textContent.includes("Installed") === true');
    $page->assertPathIs('/admin/plugins/add');
    expect(DB::table('plugins')->where('name', 'acme/links')->where('state', 'enabled')->exists())->toBeFalse();
});

it('leaves a password manager’s own panel to be used over the open panel, and tells it whose password is asked (issue 1749)', function (): void {
    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins/add');
    cmWaitUntil($page, 'document.querySelectorAll(\'[data-test="directory-result"]\').length === 1');
    $page->click('[data-test="directory-result"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="package-permissions"]\') !== null');
    shellSettled($page, '[data-test="package-sheet"]');

    // As an extension adds one: beside the admin, over everything.
    $page->script(<<<'JS'
        () => {
            const panel = document.createElement('div');
            const close = document.createElement('button');
            panel.id = 'an-extension';
            panel.style.cssText = 'position:fixed;top:0;left:0;width:200px;height:200px;z-index:2147483647;background:white';
            close.textContent = 'Close it';
            close.addEventListener('click', () => { window.closedByHand = true; panel.remove(); });
            panel.append(close);
            document.body.append(panel);
        }
        JS);
    $page->click('#an-extension button');
    cmWaitUntil($page, 'window.closedByHand === true && document.querySelector("#an-extension") === null');
    cmSettled($page);
    $page->assertPresent('[data-test="package-sheet"]');

    app(Heartbeats::class)->beat(Heartbeats::INSTALLER);
    $page->click('[data-test="package-install"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    $page->assertScript('document.querySelector(\'[autocomplete="username"]\')?.value', $this->admin->email);
});

it('keeps the plugin opened last when an earlier one’s answer comes late (issue 1638)', function (): void {
    $keys = dirKeys();
    config(['teme.directory.public_keys' => [$keys['public']]]);
    dirServe(dirFiles($keys['secret'], [
        dirPackage('acme/links', listing: ['label' => 'Link suggestions', 'picked' => true]),
        dirPackage('acme/slow', listing: ['label' => 'Slow one']),
    ]));
    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins/add');
    cmWaitUntil($page, 'document.querySelectorAll(\'[data-test="directory-result"]\').length === 2');

    // The slow one's answer is held until the other is open.
    $page->script(<<<'JS'
        () => {
            const send = XMLHttpRequest.prototype.send;
            const open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) { this.asked = String(url); return open.call(this, method, url, ...rest); };
            XMLHttpRequest.prototype.send = function (body) {
                if (decodeURIComponent(this.asked).includes('acme/slow')) {
                    this.addEventListener('loadend', () => { window.slowAnswered = true; });
                    setTimeout(() => send.call(this, body), 3000);
                } else {
                    send.call(this, body);
                }
            };
        }
        JS);
    $page->click('[data-test="directory-result"]:has-text("Slow one")');
    shellSettled($page, '[data-test="package-sheet"]');
    $page->keys('[data-test="package-sheet"]', 'Escape');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="package-sheet"]\') === null');
    $page->click('[data-test="directory-result"]:has-text("Link suggestions")');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="package-sheet"]\')?.textContent.includes("Link suggestions") === true');
    cmWaitUntil($page, 'window.slowAnswered === true');
    cmSettled($page);

    expect((string) $page->script('() => document.querySelector(\'[data-test="package-sheet"]\').textContent'))->toContain('Link suggestions')->not->toContain('Slow one');
});

it('reads a plugin from its address on GitHub, and says why when it can’t', function (): void {
    dirServe([
        ...app('teme.test.directory-files'),
        GitHubAnswers::address('acme/tips') => GitHubAnswers::tags(['v1.1.0', 'v1.0.0']),
        'https://raw.githubusercontent.com/acme/tips/v1.1.0/composer.json' => (string) json_encode(['name' => 'acme/tips', 'type' => 'teme-plugin']),
        'https://raw.githubusercontent.com/acme/tips/v1.1.0/teme-plugin.json' => (string) json_encode(['label' => 'Tip Jar', 'description' => 'A button for readers to support the site.', 'capabilities' => ['content.read']]),
    ]);

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins/add');
    // The directory checked what it lists, not what an address brings.
    $page->assertSee('Every plugin here was checked by Teme’s directory.')
        ->click('[data-test="add-github-tab"]')->assertDontSee('Every plugin here was checked by Teme’s directory.')
        ->type('[data-test="add-github-address"]', 'https://github.com/acme/nothing')->click('[data-test="add-github-look"]');
    cmWaitUntil($page, 'document.body.innerText.includes("Teme can’t read that address.")');

    $page->clear('[data-test="add-github-address"]')->type('[data-test="add-github-address"]', 'https://github.com/acme/tips')->click('[data-test="add-github-look"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="package-permissions"]\') !== null');
    $page->assertSee('Tip Jar')->assertSee('Version 1.1.0')->assertSee('Teme’s directory hasn’t checked it.');

    $page->click('[data-test="package-install"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    // No installer runs on this server, so it says so in place of waiting for ever.
    cmWaitUntil($page, 'document.querySelector(\'[data-test="install-stuck"]\') !== null');

    expect(DB::table('extension_sources')->value('url'))->toBe('https://github.com/acme/tips')
        ->and(DB::table('extension_requests')->where('package', 'acme/tips')->value('constraint'))->toBe('^1.1.0');
});

it('opens Add a theme on the directory’s themes, and installs one from its card, with axe, at each width', function (int $width): void {
    $page = cmSignIn($this->admin)->resize($width, 900)->navigate('/admin/themes');
    $page->click('[data-test="themes-add"]');
    cmWaitUntil($page, 'location.pathname === "/admin/themes/add" && document.querySelectorAll(\'[data-test="directory-result"]\').length === 1');
    $page->assertSee('Quiet')->assertDontSee('Link suggestions')
        // One screen of them needs no topics to choose from.
        ->assertMissing('[data-test="directory-topics"]')->assertMissing('[data-test="directory-more"]')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    cmNoAccessibilityIssues($page, 3);

    // Its name opens what it is, and closing that comes back.
    $page->click('[data-test="directory-open"]');
    shellSettled($page, '[data-test="package-sheet"]');
    $page->assertSee('Version 1.2.0');
    $page->keys('[data-test="package-sheet"]', 'Escape');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="package-sheet"]\') === null');

    // How often Themes is read from the server; a pointer over its link in the sidebar reads it ahead.
    $reads = 0;
    Event::listen(RequestHandled::class, function (RequestHandled $handled) use (&$reads): void {
        $reads += $handled->request->path() === 'admin/themes' ? 1 : 0;
    });

    if ($width > 768) {
        $page->hover('[data-slot="sidebar-menu-button"][href="/admin/themes"]');
        cmWaitUntil($page, "performance.getEntriesByType('resource').some((entry) => new URL(entry.name).pathname === '/admin/themes' && entry.responseEnd > 0)");
        expect($reads)->toBe(1);
    }

    app(Heartbeats::class)->beat(Heartbeats::INSTALLER);
    $page->click('[data-test="directory-install"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="install-dialog"]\') !== null');

    $row = DB::table('extension_requests')->where('package', 'acme/quiet')->first();
    expect($row->kind)->toBe('theme')->and($row->source_kind)->toBe('directory')->and($row->constraint)->toBe('^1.2.0');

    // The installer ends: Themes opens, read afresh, where the new theme is activated or previewed (issue 1931).
    $before = $reads;
    DB::table('extension_requests')->where('id', $row->id)->update(['status' => 'done', 'finished_at' => now()]);
    cmWaitUntil($page, 'location.pathname === "/admin/themes"');
    cmWaitUntil($page, 'document.body.innerText.includes("Quiet is installed.")');
    expect($reads)->toBeGreaterThan($before);
})->with([390, 1280]);

it('shows twelve at a time, and topics to choose from, once the directory is long', function (): void {
    $keys = dirKeys();
    config(['teme.directory.public_keys' => [$keys['public']]]);
    dirServe(dirFiles($keys['secret'], array_map(fn (int $n): array => dirPackage("acme/theme-{$n}", 'theme', listing: ['label' => sprintf('Theme %02d', $n), 'categories' => [$n % 2 === 0 ? 'blog' : 'magazine']]), range(1, 30))));
    Cache::flush();

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/themes/add');
    $count = fn (int $n): string => 'document.querySelectorAll(\'[data-test="directory-result"]\').length === '.$n;
    cmWaitUntil($page, $count(12));
    $page->assertSeeIn('[data-test="directory-topics"]', 'Magazine and news')->click('[data-test="directory-more"]');
    cmWaitUntil($page, $count(24));
    $page->click('[data-test="directory-topics"] button:has-text("Blog")');
    cmWaitUntil($page, $count(12));
    $page->click('[data-test="directory-more"]');
    cmWaitUntil($page, $count(15));
    $page->assertMissing('[data-test="directory-more"]');
    cmNoAccessibilityIssues($page, 3);
});

it('offers a file and GitHub alone once the site switches the directory off', function (): void {
    app()->instance(Elevation::class, new OperatorElevation);
    app(UpdateSettings::class)->execute(new UpdateSettingsInput('directory', ['enabled' => false], [], [], 0, (string) $this->admin->id));
    app()->forgetInstance(Elevation::class);

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins/add');
    $page->assertSee('Add a plugin from a file or from GitHub.')
        ->assertMissing('[data-test="directory-search"]')
        ->assertPresent('[data-test="add-choose-zip"]')
        ->assertMissing('[data-test="add-browse"]');
});

it('links to a plugin’s page for its pictures, and draws none in its panel (issue 1898)', function (int $width): void {
    $keys = dirKeys();
    config(['teme.directory.public_keys' => [$keys['public']]]);
    dirServe(dirFiles($keys['secret'], [dirPackage('acme/pictures', listing: ['label' => 'Pictures'], detail: [
        'screenshots' => array_map(fn (int $n): array => ['url' => "https://temecms.github.io/directory/assets/acme/pictures/1.2.0/{$n}.png", 'caption' => "Screen {$n}"], range(1, 3)),
        'changelog' => "## 1.2.0\n\n".implode("\n", array_map(fn (int $n): string => "- Change {$n}, told in a line that takes some room.", range(1, 30))),
    ])]));
    Cache::flush();

    $page = cmSignIn($this->admin)->resize($width, 480)->navigate('/admin/plugins/add');
    cmWaitUntil($page, 'document.querySelectorAll(\'[data-test="directory-result"]\').length === 1');
    $page->click('[data-test="directory-result"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="package-permissions"]\') !== null');
    shellSettled($page, '[data-test="package-sheet"]');

    // The panel is longer than the window, and nothing in it lies over what follows.
    $page->assertAttribute('[data-test="package-page"]', 'href', 'https://temecms.com/plugins/pictures/')
        ->assertAttribute('[data-test="package-page"]', 'target', '_blank')
        ->assertScript(<<<'JS'
        (() => {
            const body = document.querySelector('[data-test="package-sheet"] [data-slot="sheet-body"]');
            const parts = [...document.querySelector('[data-test="package-page"]').closest('p').parentElement.children].map((part) => part.getBoundingClientRect());
            return body.scrollHeight > body.clientHeight && body.querySelectorAll('img:not([src$="/icon.png"])').length === 0 && parts.every((part, index) => index === 0 || part.top >= parts[index - 1].bottom);
        })()
        JS, true)
        ->screenshot(false, "add-plugin-pictures-{$width}");
})->with([1280, 390]);
