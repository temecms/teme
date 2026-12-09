<?php

/**
 * Tests a plugin's own pages in the admin (issue 821): the adminApi check at
 * enable, the files Teme serves to an administrator and no one else, the
 * page's own route, and the kit's shared modules the import map names.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Pages\AdminKit;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    app()->instance(Elevation::class, new OperatorElevation);

    $this->restart = function (): void {
        app()->instance(LoadedPlugins::class, new LoadedPlugins);
        app(PluginLoader::class)->load();
    };
    $this->enable = function (string $copy): void {
        PluginFixtures::use($copy);
        $manifest = app(PluginRegistry::class)->all()['tests/adminpage']->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/adminpage', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), [], null));
        ($this->restart)();
    };
});

afterEach(fn () => PluginFixtures::forget());

it('refuses to enable a plugin with pages whose adminApi is not 1, saying why', function (): void {
    $copy = PluginFixtures::copy('adminpage', ['adminApi' => 2]);
    PluginFixtures::use($copy);
    $found = app(PluginRegistry::class)->all()['tests/adminpage'];

    expect(collect($found->problems)->contains(fn (string $problem): bool => str_contains($problem, 'adminApi": 1')))->toBeTrue();

    $manifest = $found->manifest;
    expect(fn () => app(EnablePlugin::class)->execute(new EnablePluginInput('tests/adminpage', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), [], null)))
        ->toThrow(ValidationException::class);
});

it('serves a declared page script to a signed-in administrator, as JavaScript that is not sniffed', function (): void {
    ($this->enable)(PluginFixtures::copy('adminpage'));

    $response = $this->actingAs($this->admin)
        ->get('/admin/_plugins/adminpage/dist/page.js')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/javascript; charset=UTF-8')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertSee('export default function JobsPage', false);

    expect($response->headers->get('Cache-Control'))->toContain('immutable', 'max-age=31536000');
});

it('serves a declared page stylesheet wrapped in the admin layer, below core’s', function (): void {
    ($this->enable)(PluginFixtures::copy('adminpage'));

    $this->actingAs($this->admin)
        ->get('/admin/_plugins/adminpage/dist/page.css')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/css; charset=UTF-8')
        ->assertSee('@layer teme.plugins-admin {', false);
});

it('answers 404 for a file the manifest does not declare', function (): void {
    ($this->enable)(PluginFixtures::copy('adminpage', [], [], ['dist/secret.js' => 'export default 1;']));

    $this->actingAs($this->admin)->get('/admin/_plugins/adminpage/dist/secret.js')->assertNotFound();
});

it('asks a guest to sign in before it serves a page file', function (): void {
    ($this->enable)(PluginFixtures::copy('adminpage'));

    $this->get('/admin/_plugins/adminpage/dist/page.js')->assertRedirect();
    $this->get('/admin/_kit/react.js')->assertRedirect();
});

it('draws a declared page inside the admin, naming its script and stylesheet', function (): void {
    ($this->enable)(PluginFixtures::copy('adminpage'));

    $this->actingAs($this->admin)
        ->get('/admin/plugin/adminpage/page/jobs')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('plugins/own-page')
            ->where('plugin.code', 'adminpage')
            ->where('ownPage.id', 'jobs')
            ->where('ownPage.label', 'Jobs')
            ->where('ownPage.script', '/admin/_plugins/adminpage/dist/page.js?v='.substr(hash('sha256', (string) file_get_contents(PluginFixtures::path('adminpage').'/dist/page.js')), 0, 12))
            ->where('ownPage.style', fn (?string $style): bool => str_starts_with((string) $style, '/admin/_plugins/adminpage/dist/page.css?v=')));
});

it('answers 404 for a page the plugin does not declare', function (): void {
    ($this->enable)(PluginFixtures::copy('adminpage'));

    $this->actingAs($this->admin)->get('/admin/plugin/adminpage/page/missing')->assertNotFound();
});

it('names the kit’s shared modules in an import map, and serves each one', function (): void {
    $map = json_decode(AdminKit::importMapJson(), true, 512, JSON_THROW_ON_ERROR);

    expect(array_keys($map['imports']))->toContain('react', 'react-dom', 'react/jsx-runtime', '@inertiajs/react', '@teme/kit')
        ->and($map['imports']['react'])->toStartWith('/admin/_kit/react.js?v=');

    $this->actingAs($this->admin)
        ->get('/admin/_kit/react.js')
        ->assertOk()
        ->assertSee('__TEME_KIT__', false);

    $this->actingAs($this->admin)->get('/admin/_kit/nothing-here.js')->assertNotFound();
});
