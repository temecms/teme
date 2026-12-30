<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;

// The fixture's own classes first: loaded from the copy made below, a later file in the same worker couldn't load them.
foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/workbench/src/*.php') ?: [] as $file) {
    require_once $file;
}

uses(RefreshDatabase::class);

/*
 * A plugin's shortcuts on its own page, and a person's pins of plugins in
 * their menu (issue 1758). The fixture is Workbench, which has settings,
 * given one link to another site.
 */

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

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $contributes = PluginFixtures::manifest('workbench')['contributes'];
    $contributes['admin'] = [['surface' => 'tools', 'id' => 'service', 'label' => 'Service status', 'description' => 'Whether the service runs.', 'icon' => 'external-link', 'to' => 'https://status.example/']];
    PluginFixtures::use(PluginFixtures::copy('workbench', ['contributes' => $contributes]));
    $manifest = app(PluginRegistry::class)->find('tests/workbench')->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/workbench', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app(PluginLoader::class)->load();
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    // Opens a menu once the last one has closed and let go of the page: a press before that is lost.
    $this->open = function (mixed $page, string $button): mixed {
        $selector = '[data-test="'.$button.'"]';
        cmWaitUntil($page, 'document.querySelector(\'[role="menu"]\') === null && document.body.style.pointerEvents !== "none" && document.querySelector('.json_encode($selector, JSON_THROW_ON_ERROR).')?.disabled === false');
        $page->click($selector);

        return shellSettled($page, '[role="menu"]');
    };

    // Warm the screens before the browser's first visit (I-638, B-356).
    $this->actingAs($this->admin)->get(route('plugins.area.settings', ['code' => 'workbench']))->assertOk();
    $this->actingAs($this->admin)->get(route('plugins.area.shortcuts', ['code' => 'workbench']))->assertOk();
});

afterEach(function (): void {
    PluginFixtures::forget();
});

it('opens a shortcut to another site in a new tab and tells screen readers so', function (): void {
    $page = cmNavigate(cmSignIn($this->admin), '/admin/plugin/workbench/_shortcuts');
    cmWaitUntil($page, "document.querySelector('[data-test=\"shortcut-plugin.workbench.service\"] a') !== null");

    $link = $page->script(<<<'JS'
        () => {
            const link = document.querySelector('[data-test="shortcut-plugin.workbench.service"] a');

            return {
                secure: link.getAttribute('href').startsWith('https://'),
                target: link.getAttribute('target'),
                rel: link.getAttribute('rel'),
                hidden: Array.from(link.querySelectorAll('.sr-only')).map((span) => span.textContent),
            };
        }
        JS);

    expect($link)->toBe(['secure' => true, 'target' => '_blank', 'rel' => 'noopener noreferrer', 'hidden' => ['(opens in a new tab)']])
        ->and(cmAxeViolations($page))->toBe([]);
});

it('adds a plugin to the menu where it fits, with its pages there and no longer as tabs', function (): void {
    $line = '[data-test="nav-plugin.workbench"]';
    $page = cmNavigate(cmSignIn($this->admin)->resize(1440, 900), '/admin/plugin/workbench/settings');
    shellSettled($page, '[data-test="add-to-menu"]');

    // Not in the menu: its pages are tabs, and the page is Plugins'.
    $page->assertNotPresent($line)
        ->assertPresent('[data-slot="in-page-nav"]')
        ->assertAttribute('[data-test="nav-plugins"]', 'aria-current', 'page');

    $page->click('[data-test="add-to-menu"]');
    cmWaitUntil($page, "document.querySelector('{$line}') !== null");
    // Listed under it, the open one marked; the tabs are gone, and the button is now In your menu.
    $page->assertAttribute('[data-test="nav-plugin.workbench.settings"]', 'aria-current', 'page')
        ->assertNotPresent('[data-slot="in-page-nav"]')
        ->assertNotPresent('[data-test="add-to-menu"]')
        ->assertNotPresent('[data-test="nav-plugins"][aria-current]')
        ->assertNotPresent('[data-test="nav-pages-plugin.workbench"]');
    expect($this->admin->refresh()->preferences['nav.fitted'] ?? null)->toBe(['plugin.workbench'])
        // In Manage, before Tools.
        ->and($page->script("() => !!(document.querySelector('{$line}').compareDocumentPosition(document.querySelector('[data-test=\"nav-tools\"]')) & Node.DOCUMENT_POSITION_FOLLOWING)"))->toBeTrue();
    cmNoAccessibilityIssues($page, 3);

    // From elsewhere, behind an arrow.
    $page = cmNavigate($page, '/admin/tools');
    cmWaitUntil($page, "document.querySelector('[data-test=\"nav-pages-plugin.workbench\"]') !== null");
    $page->assertNotPresent('[data-test="nav-plugin.workbench.settings"]')
        ->click('[data-test="nav-pages-plugin.workbench"]')
        ->assertPresent('[data-test="nav-plugin.workbench.settings"]');

    // A folded part lists nothing, so the page has its tabs.
    $page = cmNavigate($page, '/admin/plugin/workbench/settings');
    cmWaitUntil($page, "document.querySelector('{$line}') !== null");
    $page->click('button[aria-label="Show or hide Manage"]')
        ->assertPresent('[data-slot="in-page-nav"]')
        ->click('button[aria-label="Show or hide Manage"]')
        ->assertNotPresent('[data-slot="in-page-nav"]');
});

it('moves a plugin and takes it out from its own page, with Undo each time (issue 1934)', function (int $width, string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $held = fn (): array => array_filter(array_intersect_key($this->admin->refresh()->preferences, array_flip(['nav.pinned', 'nav.fitted', 'nav.pinned_under', 'nav.left_out'])));
    $undo = '[data-test="flash-toast"] >> text="Undo"';
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/plugin/workbench/settings');
    shellSettled($page, '[data-test="add-to-menu"]');

    // Added, and undone: as if it had never been put anywhere.
    $page->click('[data-test="add-to-menu"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="in-your-menu"]\') !== null && document.activeElement?.dataset.test === "in-your-menu"');
    $page->click($undo);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="add-to-menu"]\') !== null');
    expect($held())->toBe([]);

    $page->click('[data-test="add-to-menu"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="in-your-menu"]\') !== null');
    cmNoAccessibilityIssues($page, 3);
    ($this->open)($page, 'in-your-menu')
        ->assertAttribute('[data-test="place-fits"]', 'aria-checked', 'true')
        ->assertSee('Take it out of the menu')
        ->assertNotPresent('[data-test="place-everyone"]');
    $page->click('[data-test="place-top"]');
    cmWaitUntil($page, 'document.body.innerText.includes("is at the top of your menu.")');
    expect($held())->toBe(['nav.pinned' => ['plugin.workbench']]);

    // Taken out: the button is Add to menu again, with the focus on it.
    ($this->open)($page, 'in-your-menu')->click('[data-test="place-none"]');
    cmWaitUntil($page, 'document.body.innerText.includes("is out of your menu. Open it from Plugins.") && document.activeElement?.dataset.test === "add-to-menu"');
    expect($held())->toBe(['nav.left_out' => ['plugin.workbench']]);
    $page->script('[...document.querySelectorAll(\'[data-test="flash-toast"]\')].find((toast) => toast.textContent.includes("is out of your menu")).querySelector("button").click()');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="in-your-menu"]\') !== null');
    expect($held())->toBe(['nav.pinned' => ['plugin.workbench']]);
})->with([[1280, 'light'], [375, 'dark']]);

it('moves a plugin about the menu from its row in Plugins, one place at a time', function (): void {
    $line = '[data-test="nav-plugin.workbench"]';
    $groups = '() => [...document.querySelectorAll(\'nav[aria-label="Main"] [data-slot="sidebar-group-fold"] span\')].map((label) => label.textContent.trim())';
    $page = cmNavigate(cmSignIn($this->admin)->resize(1440, 900), '/admin/plugins');
    shellSettled($page, '[data-test="plugin-menu"]');

    ($this->open)($page, 'plugin-menu')->click('[data-test="place-top"]');
    cmWaitUntil($page, "document.querySelector('{$line}') !== null");
    expect($page->script($groups))->toBe(['Pinned', 'Content', 'Structure', 'Manage']);

    ($this->open)($page, 'plugin-menu')->click('[data-test="place-under"]');
    cmWaitUntil($page, "document.querySelector('[data-sidebar=\"menu-sub\"] {$line}') !== null");
    expect($page->script($groups))->toBe(['Content', 'Structure', 'Manage'])
        ->and($page->script("() => document.querySelectorAll('{$line}').length"))->toBe(1);

    ($this->open)($page, 'plugin-menu')->click('[data-test="place-none"]');
    cmWaitUntil($page, "document.querySelector('{$line}') === null");
    expect($this->admin->refresh()->preferences)->toMatchArray(['nav.pinned' => [], 'nav.fitted' => [], 'nav.pinned_under' => [], 'nav.left_out' => ['plugin.workbench']]);

    // For everyone: this person left it out, so their own menu stays as it is.
    ($this->open)($page, 'plugin-menu')->click('[data-test="place-everyone"]')
        ->assertSee('Everyone who may use')
        ->assertNotPresent($line);

    $other = User::factory()->create()->assignRole('administrator');
    $page = cmNavigate(cmSignIn($other)->resize(1440, 900), '/admin/tools');
    cmWaitUntil($page, "document.querySelector('{$line}') !== null");
});

it('lists a plugin’s pages in a phone’s menu, and has no tabs there either', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(390, 844), '/admin/plugin/workbench/settings');
    shellSettled($page, '[data-test="add-to-menu"]');
    $page->click('[data-test="add-to-menu"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-slot="in-page-nav"]\') === null');

    $page->click('button[aria-label="Open menu"]')
        ->assertPresent('[data-test="nav-plugin.workbench.settings"]');
    expect((int) $page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)'))->toBe(0);
});
