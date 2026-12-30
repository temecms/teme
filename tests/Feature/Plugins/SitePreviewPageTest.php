<?php

/**
 * Tests the page the kit's SitePreview frames (issue 1908): who may ask for it, the theme's
 * look and the plugin's sheets on it, and that it runs no script and only the admin frames it.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $contributes = PluginFixtures::manifest('placard')['contributes'];
    $contributes['styles'] = [['output' => 'insertion:top', 'file' => 'dist/top.css'], ['output' => 'insertion:foot', 'file' => 'dist/foot.css']];
    PluginFixtures::use(PluginFixtures::copy('placard', ['contributes' => $contributes], files: ['dist/top.css' => '.top{color:red}', 'dist/foot.css' => '.foot{color:red}']));
    $manifest = app(PluginRegistry::class)->find('tests/placard')->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app(PluginLoader::class)->load();
    $this->page = fn (string $role, array $query = []) => $this->actingAs(User::factory()->create()->assignRole($role))->get(route('plugins.area.site', ['code' => 'placard', ...$query]));
});

afterEach(fn () => PluginFixtures::forget());

it('is for whoever may open the plugin', function (): void {
    ($this->page)('author')->assertForbidden();
    ($this->page)('editor')->assertOk();
});

it('has the active theme’s look and every sheet the plugin declares, or the one asked for', function (): void {
    ($this->page)('editor')->assertOk()
        ->assertSee(':root{--teme-base:', false)
        ->assertSee('data-scheme="auto"', false)
        ->assertSee('id="teme-preview-slot"', false)
        ->assertSee('placard:insertion:top', false)
        ->assertSee('placard:insertion:foot', false);

    ($this->page)('editor', ['output' => 'insertion:foot'])
        ->assertDontSee('placard:insertion:top', false)
        ->assertSee('placard:insertion:foot', false);
});

it('runs no script, is stored nowhere, and only the admin frames it', function (): void {
    $answer = ($this->page)('editor')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
    $policies = $answer->headers->all('content-security-policy');

    expect($policies)->toHaveCount(2)
        ->and($policies[0])->toContain("frame-ancestors 'self'")->not->toContain('report-uri')
        ->and($policies[1])->toBe("script-src 'none'; frame-src 'none'; form-action 'none'")
        ->and($answer->headers->get('Cache-Control'))->toContain('no-store')
        ->and($answer->getContent())->not->toContain('<script');

    // Every other page of the admin still refuses a frame.
    $this->get('/admin')->assertHeader('X-Frame-Options', 'DENY');
});
