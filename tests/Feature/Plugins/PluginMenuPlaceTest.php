<?php

declare(strict_types=1);

use App\Domain\Navigation\Queries\AdminNavigation;
use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Pages\MenuPlace;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * Where a plugin stands in the menu (issue 1794): the part it fits, as its
 * developer says, and for everyone only when somebody who manages plugins
 * agrees.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->author = User::factory()->create()->assignRole('author');

    $this->use = function (array $more = []): void {
        PluginFixtures::use(PluginFixtures::copy('placard', ['contributes' => [...PluginFixtures::manifest('placard')['contributes'], ...$more]]));
    };
    $this->enable = function (?bool $inMenu = null): void {
        $manifest = app(PluginRegistry::class)->find('tests/placard')?->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), (string) $this->admin->id, inMenu: $inMenu));
        app(PluginLoader::class)->load();
    };
    $this->disable = fn () => app(DisablePlugin::class)->execute(new DisablePluginInput('tests/placard', (string) $this->admin->id));
    $this->inMenu = fn (): bool => PluginRecord::query()->where('name', 'tests/placard')->sole()->in_menu;
    $this->screen = fn (User $person): ?array => collect(app(AdminNavigation::class)->forUser($person->id))->firstWhere('key', 'plugins')['screens'][0] ?? null;
});

afterEach(function (): void {
    PluginFixtures::forget();
});

it('puts a plugin in nobody’s menu that doesn’t ask, and says which part it fits', function (): void {
    ($this->use)();
    ($this->enable)();

    expect(($this->screen)($this->editor))->toMatchArray(['fits' => 'structure', 'everyone' => false])
        ->and(array_column(($this->screen)($this->editor)['listed'], 'label'))->toBe(['Overview', 'Ads'])
        // Who may not use the plugin has nothing of it.
        ->and(($this->screen)($this->author))->toBeNull();
});

it('puts one that asks in everyone’s menu when it is turned on, unless the person says no', function (): void {
    ($this->use)(['menuForEveryone' => true]);

    ($this->enable)();
    expect(($this->inMenu)())->toBeTrue()
        ->and(($this->screen)($this->editor)['everyone'])->toBeTrue();

    // Said no once, it stays out when it is turned on again.
    ($this->disable)();
    ($this->enable)(false);
    ($this->disable)();
    ($this->enable)();
    expect(($this->inMenu)())->toBeFalse();
});

it('shows the question in the turn-on dialog only for a plugin that asks', function (): void {
    ($this->use)(['menuForEveryone' => true]);
    $this->actingAs($this->admin)->get('/admin/plugins')->assertInertia(fn (Assert $page) => $page->where('plugins.0.menu', ['fits' => 'structure', 'ticked' => true]));

    ($this->use)();
    $this->get('/admin/plugins')->assertInertia(fn (Assert $page) => $page->where('plugins.0.menu', null));
});

it('has the question answered as it was the last time', function (): void {
    ($this->use)(['menuForEveryone' => true]);
    ($this->enable)(false);

    $this->actingAs($this->admin)->get('/admin/plugins')->assertInertia(fn (Assert $page) => $page->where('plugins.0.menu.ticked', false));
});

it('lets only whoever manages plugins change it for everyone, and only while the plugin is on', function (): void {
    ($this->use)();
    ($this->enable)();
    $address = route('plugins.menu', ['code' => 'placard']);

    $this->actingAs($this->editor)->post($address, ['everyone' => true])->assertForbidden();
    expect(($this->inMenu)())->toBeFalse();

    $this->actingAs($this->admin)->post($address, ['everyone' => true])->assertRedirect();
    expect(($this->inMenu)())->toBeTrue()
        ->and(($this->screen)($this->editor)['everyone'])->toBeTrue();

    $this->post($address, ['everyone' => false])->assertRedirect();
    expect(($this->inMenu)())->toBeFalse();

    ($this->disable)();
    $this->post($address, ['everyone' => true])->assertRedirect();
    expect(($this->inMenu)())->toBeFalse();
});

it('reads the part from the area, else from the plugin’s first page, else it is Manage', function (array $contributes, string $part): void {
    expect(MenuPlace::of($contributes)->value)->toBe($part);
})->with([
    'content' => [['area' => ['menu' => 'content']], 'content'],
    'site' => [['area' => ['menu' => 'site']], 'structure'],
    'tools' => [['area' => ['menu' => 'tools']], 'manage'],
    'an area that doesn’t say' => [['area' => []], 'manage'],
    'its own page' => [['pages' => [['id' => 'board', 'label' => 'Board', 'place' => 'content', 'entry' => 'a.js']]], 'content'],
    'a part of a screen is no page' => [['pages' => [['id' => 'board', 'label' => 'Board', 'place' => 'home', 'entry' => 'a.js']]], 'manage'],
    'nothing' => [[], 'manage'],
]);

it('takes an area that leaves its menu out, and refuses to ask with nothing but settings', function (): void {
    $contributes = PluginFixtures::manifest('placard')['contributes'];
    unset($contributes['area']['menu']);
    $errors = fn (array $contributes): string => implode(' ', app(ContributionsValidator::class)->errors($contributes, '1.0.0'));

    expect($errors($contributes))->toBe('')
        ->and($errors(['menuForEveryone' => true]))->toContain('only a plugin with an area or a page of its own')
        ->and($errors([...$contributes, 'menuForEveryone' => 'yes']))->toContain('must be true or false')
        ->and($errors([...$contributes, 'menuForEveryone' => true]))->toBe('');
});
