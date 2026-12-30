<?php

/**
 * Tests that every plugin has one page, reached from Plugins (issue 1758): what it opens is
 * a tab there, for whoever may open it, and nothing of it is in the menu, Tools or Settings.
 *
 * @package Teme
 * @since   4.0.0
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Navigation\Queries\AdminNavigation;
use App\Domain\Navigation\SettingsHub;
use App\Domain\Navigation\ToolsHub;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Pages\PluginHomes;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Preferences\Queries\PreferencesFor;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $this->admin = User::factory()->create()->assignRole('administrator');
    // May open Placard's area, and manages no plugin.
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->author = User::factory()->create()->assignRole('author');

    // A copy of Placard with a name and code of its own and no table, its contributions changed by $change.
    $this->placard = function (string $letter, ?Closure $change = null): string {
        $contributes = PluginFixtures::manifest('placard')['contributes'];
        $folder = PluginFixtures::copy('placard', [
            'name' => "tests/placard-{$letter}",
            'code' => "placard{$letter}",
            'label' => 'Placard '.strtoupper($letter),
            'owns' => ['tables' => []],
            'contributes' => $change === null ? $contributes : $change($contributes),
        ], ['name' => "tests/placard-{$letter}"]);
        (new Filesystem)->deleteDirectory($folder.'/database');

        return $folder;
    };

    $this->enable = function (string ...$folders): void {
        PluginFixtures::use(...$folders);

        foreach (app(PluginRegistry::class)->all() as $name => $found) {
            $manifest = $found->manifest;
            app(EnablePlugin::class)->execute(new EnablePluginInput($name, $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
        }

        app(PluginLoader::class)->load();
    };

    $this->entry = fn (User $person, string $key): ?array => collect(app(AdminNavigation::class)->forUser($person->id))->firstWhere('key', $key);
    $this->tabs = fn (string $code, User $person): ?array => ($home = app(PluginHomes::class)->find($code, $person)) === null ? null : array_column($home['tabs'], 'label');
});

afterEach(function (): void {
    PluginFixtures::forget();
});

it('puts nothing of a plugin in the menu, Tools or Settings, wherever its manifest asks to be', function (): void {
    $in = fn (string $menu): Closure => function (array $contributes) use ($menu): array {
        $contributes['area']['menu'] = $menu;

        return $contributes;
    };
    ($this->enable)(($this->placard)('b', $in('content')), ($this->placard)('a', $in('site')), ($this->placard)('c', $in('tools')), PluginFixtures::copy('adminpage'));

    $menu = app(AdminNavigation::class)->forUser($this->admin->id);
    $ofPlugins = fn (array $entries): array => array_values(array_filter(array_column($entries, 'key'), fn (string $key): bool => str_starts_with($key, 'plugin')));

    expect($ofPlugins($menu))->toBe(['plugins'])
        ->and($ofPlugins(app(ToolsHub::class)->pagesFor($this->admin)))->toBe([])
        ->and($ofPlugins(app(SettingsHub::class)->pagesFor($this->admin)))->toBe([])
        ->and($ofPlugins(app(SettingsHub::class)->cardsFor($this->admin)))->toBe([])
        ->and(array_values(array_filter(app(AdminNavigation::class)->allKeys(), fn (string $key): bool => str_starts_with($key, 'plugin'))))->toBe(['plugins'])
        // Each is under Plugins instead, by name.
        ->and(array_column(($this->entry)($this->admin, 'plugins')['screens'], 'href', 'key'))->toBe([
            'plugin.adminpage' => '/admin/plugin/adminpage',
            'plugin.placarda' => '/admin/plugin/placarda',
            'plugin.placardb' => '/admin/plugin/placardb',
            'plugin.placardc' => '/admin/plugin/placardc',
        ]);

    $this->actingAs($this->admin)->get('/admin/tools')->assertInertia(fn (Assert $page) => $page
        ->where('settingsNav', fn ($pages): bool => ! collect($pages)->contains(fn (array $one): bool => str_starts_with($one['key'], 'plugin.'))));
});

it('gives the menu a plugin\'s own picture, and leaves its icon to stand when it ships none (issue 1193)', function (): void {
    $pictured = ($this->placard)('a');
    $manifest = json_decode((string) file_get_contents($pictured.'/teme-plugin.json'), true, flags: JSON_THROW_ON_ERROR);
    (new Filesystem)->ensureDirectoryExists($pictured.'/art');
    file_put_contents($pictured.'/art/icon.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    file_put_contents($pictured.'/teme-plugin.json', json_encode([...$manifest, 'icon' => 'art/icon.png'], JSON_THROW_ON_ERROR));
    ($this->enable)($pictured, ($this->placard)('b'));

    // An editor, who manages no plugin, gets it too.
    $screens = collect(($this->entry)($this->editor, 'plugins')['screens'])->keyBy('key');

    expect($screens['plugin.placarda']['picture'])->toStartWith(route('plugins.area.icon', 'placarda'))
        ->and($screens['plugin.placardb'])->not->toHaveKey('picture')
        ->and($screens['plugin.placardb']['icon'])->toBeString()->not->toBe('');
    $this->actingAs($this->editor)->get($screens['plugin.placarda']['picture'])->assertOk()->assertHeader('Content-Type', 'image/png');
});

it('gathers an area\'s pages, the plugin\'s own pages, its shortcuts and its settings as tabs, in that order', function (): void {
    ($this->enable)(($this->placard)('a', function (array $contributes): array {
        $contributes['admin'] = [
            ['surface' => 'tools', 'id' => 'site', 'label' => 'Open the ad network', 'description' => 'Where the ads come from.', 'icon' => 'external-link', 'to' => 'https://ads.example/'],
            ['surface' => 'tools', 'id' => 'configure', 'label' => 'Placard settings', 'to' => 'settings'],
        ];

        return $contributes;
    }));

    $area = array_column(PluginFixtures::manifest('placard')['contributes']['area']['pages'], 'label');

    expect(($this->tabs)('placarda', $this->admin))->toBe([...$area, 'Shortcuts', 'Settings'])
        // An editor may open the area, and neither manage plugins nor see settings.
        ->and(($this->tabs)('placarda', $this->editor))->toBe($area)
        ->and(($this->tabs)('placarda', $this->author))->toBeNull()
        // The palette offers each tab and shortcut.
        ->and(array_column(($this->entry)($this->admin, 'plugins')['screens'][0]['tabs'], 'label'))->toBe([...$area, 'Shortcuts', 'Settings', 'Open the ad network']);

    $this->actingAs($this->admin)->get('/admin/plugin/placarda/_shortcuts')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('plugins/shortcuts')
        ->where('current.label', 'Shortcuts')
        // The link that only opens its settings is the Settings tab.
        ->where('shortcuts', [[
            'key' => 'plugin.placarda.site',
            'label' => 'Open the ad network',
            'description' => 'Where the ads come from.',
            'icon' => 'external-link',
            'href' => 'https://ads.example/',
            'external' => true,
        ]]));
    $this->actingAs($this->editor)->get('/admin/plugin/placarda/_shortcuts')->assertNotFound();
});

it('opens a plugin with settings alone on its settings, from its one address', function (): void {
    ($this->enable)(($this->placard)('a', function (array $contributes): array {
        unset($contributes['area'], $contributes['homePanels']);

        return $contributes;
    }));

    $this->actingAs($this->admin)->get('/admin/plugin/placarda')->assertRedirect('/admin/plugin/placarda/settings');
    $this->actingAs($this->admin)->get('/admin/settings/plugin.placarda')->assertRedirect('/admin/plugin/placarda/settings');
    $this->actingAs($this->admin)->get('/admin/plugin/placarda/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('plugins/settings')
        ->where('plugin.name', 'Placard A')
        ->where('tabs', [['id' => 'settings', 'label' => 'Settings', 'group' => null, 'current' => true, 'href' => '/admin/plugin/placarda/settings']]));

    $this->actingAs($this->editor)->get('/admin/plugin/placarda')->assertNotFound();
    $this->actingAs($this->editor)->get('/admin/plugin/placarda/settings')->assertForbidden();
});

it('opens a plugin that draws its own pages on the first of them, each in the plugin\'s frame', function (): void {
    ($this->enable)(PluginFixtures::copy('adminpage'));

    expect(($this->tabs)('adminpage', $this->admin))->toContain('Jobs', 'Reports')
        ->and(($this->tabs)('adminpage', $this->author))->toBeNull();

    $this->actingAs($this->admin)->get('/admin/plugin/adminpage')->assertRedirect('/admin/plugin/adminpage/page/jobs');
    $this->actingAs($this->admin)->get('/admin/plugin/adminpage/page/reports')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('plugins/own-page')
        ->where('frame.tabs', fn ($tabs): bool => collect($tabs)->firstWhere('current', true)['label'] === 'Reports'));
});

it('lists the plugins a person may open, with nothing to change, to someone who manages none', function (): void {
    ($this->enable)(($this->placard)('a'), PluginFixtures::copy('adminpage'));

    expect(($this->entry)($this->editor, 'plugins'))->toMatchArray(['href' => '/admin/plugins', 'section' => 'manage'])
        ->and(($this->entry)($this->author, 'plugins'))->toBeNull();

    $this->actingAs($this->editor)->get('/admin/plugins')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('plugins/open')
        ->has('plugins', 1)
        ->where('plugins.0.label', 'Placard A')
        ->where('plugins.0.href', '/admin/plugin/placarda'));
    $this->actingAs($this->author)->get('/admin/plugins')->assertForbidden();
    // Everything that changes a plugin still asks for the right to manage them.
    $this->actingAs($this->editor)->post('/admin/plugins/placarda/disable')->assertForbidden();

    $this->actingAs($this->admin)->get('/admin/plugins')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('plugins/index')
        ->where('homes', ['adminpage' => '/admin/plugin/adminpage', 'placarda' => '/admin/plugin/placarda']));
});

it('knows each plugin\'s page on a screen that starts no plugin, as Plugins itself', function (): void {
    ($this->enable)(($this->placard)('a'), PluginFixtures::copy('adminpage'));
    $running = app(PluginHomes::class)->forUser($this->admin);

    $resting = new LoadedPlugins;
    $resting->rest();
    app()->instance(LoadedPlugins::class, $resting);

    expect($running)->toHaveCount(2)
        ->and(app(PluginHomes::class)->forUser($this->admin))->toBe($running);
});

it('opens nothing of a plugin that did not start, but its area, which says so itself', function (): void {
    ($this->enable)(($this->placard)('a'), PluginFixtures::copy('adminpage'));

    $stopped = new LoadedPlugins;
    $stopped->failed('tests/adminpage', 'It broke.');
    app()->instance(LoadedPlugins::class, $stopped);

    expect(app(PluginHomes::class)->find('adminpage', $this->admin))->toBeNull()
        ->and(($this->tabs)('placarda', $this->editor))->not->toBeNull();
});

it('keeps a person\'s pins of plugins in two places, and passes over one that is gone', function (): void {
    ($this->enable)(($this->placard)('a'), ($this->placard)('b'));

    lscrPrefer($this->admin, ['nav.pinned' => ['plugin.placarda'], 'nav.pinned_under' => ['plugin.placardb']]);
    $other = User::factory()->create()->assignRole('administrator');

    expect(PreferencesFor::user($this->admin->refresh()))->toMatchArray(['nav.pinned' => ['plugin.placarda'], 'nav.pinned_under' => ['plugin.placardb']])
        ->and(PreferencesFor::user($other)['nav.pinned'])->toBe([])
        // Only a plugin is pinned.
        ->and(fn () => lscrPrefer($this->admin, ['nav.pinned' => ['media']]))->toThrow(ValidationException::class);

    DB::table('users')->where('id', $this->admin->id)->update(['preferences' => json_encode(['nav.pinned' => ['plugin.gone', 'media', 'plugin.placarda']])]);

    expect(PreferencesFor::user($this->admin->refresh())['nav.pinned'])->toBe(['plugin.placarda']);
});
