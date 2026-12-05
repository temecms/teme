<?php

/**
 * Tests that a plugin whose insertions write `<script src>` straight into a page, without declaring
 * the script, is recorded as a fault once for its version, and that the Plugins screen warns on its
 * row while the plugin stays enabled.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Scripts\UndeclaredScripts;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Insertions\PageInsertion;
use Teme\Contracts\Insertions\PagePosition;
use Tests\Fixtures\Plugins\Billboard\Billboard;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use(PluginFixtures::copy('billboard'));
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    app()->instance(Elevation::class, new OperatorElevation);

    $manifest = app(PluginRegistry::class)->all()['tests/billboard']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/billboard', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app(PluginLoader::class)->load();
    Billboard::reset();
    hkRecordFaults();

    $this->admin = User::factory()->create()->assignRole('administrator');
    pageArticle($this->admin, 'Harbour story');

    $this->undeclared = fn (): array => array_values(array_filter(hkFaults(), fn (array $fault): bool => $fault['id'] === 'scripts#undeclared'));
    $this->row = fn (): array => collect($this->actingAs($this->admin)->get('/admin/plugins')->assertOk()->viewData('page')['props']['plugins'])->keyBy('name')->all()['tests/billboard'];
});

afterEach(function (): void {
    Billboard::reset();
    PluginFixtures::forget();
});

it('records an insertion’s undeclared script as the plugin’s fault once for its version, however many pages draw it', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), '<div data-test="widget">Widget</div><script src="https://widgets.example/w.js"></script>')];

    addrGet('/harbour-story/')->assertOk()->assertSee('https://widgets.example/w.js', false);
    addrGet('/harbour-story/')->assertOk();

    expect(($this->undeclared)())->toHaveCount(1)
        ->and(($this->undeclared)()[0]['owner'])->toBe('tests/billboard')
        ->and(UndeclaredScripts::seen('tests/billboard', '1.0.0'))->toBeTrue()
        ->and(UndeclaredScripts::seen('tests/billboard', '1.0.1'))->toBeFalse();
});

it('records one in the head as well', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.head', PagePosition::head(), '<script async src="https://widgets.example/tag.js"></script>')];

    addrGet('/harbour-story/')->assertOk();

    expect(($this->undeclared)())->toHaveCount(1);
});

it('records nothing for insertions without a script address', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), '<div data-test="widget">Widget</div>')];

    addrGet('/harbour-story/')->assertOk();

    expect(($this->undeclared)())->toBe([])
        ->and(($this->row)()['undeclaredScripts'])->toBeFalse();
});

it('carries the warning on the plugin’s row in the Plugins screen, which stays enabled', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), '<script src="https://widgets.example/w.js"></script>')];

    addrGet('/harbour-story/')->assertOk();
    $row = ($this->row)();

    expect($row['undeclaredScripts'])->toBeTrue()
        ->and($row['enabled'])->toBeTrue()
        ->and($row['state'])->toBe('enabled');
});
