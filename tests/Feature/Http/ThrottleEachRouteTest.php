<?php

/**
 * Tests that a limit with numbers counts each route by itself (issue 2120):
 * looking through the plugin directory never uses up the installs a minute
 * allows, the limit itself still holds, and two people count apart.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Support\Security\Elevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.extensions.path' => null, 'teme.extensions.packagist' => true]);
    app()->forgetInstance(Elevation::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->install = fn (string $package) => $this->actingAs($this->admin)->withSession(scConfirmed())->from('/admin/plugins')
        ->post('/admin/extensions/requests', ['action' => 'install', 'kind' => 'plugin', 'package' => $package]);
});

it('installs a plugin after any amount of looking through the directory', function (): void {
    Http::fake();

    for ($look = 0; $look < 20; $look++) {
        $this->actingAs($this->admin)->getJson('/admin/extensions/directory?kind=plugin&q=')->assertOk();
    }

    ($this->install)('acme/hello')->assertRedirect('/admin/plugins')->assertInertiaFlash('toast.type', 'success');
});

it('still refuses a seventh install in a minute, and lets it through in the next', function (): void {
    for ($ask = 0; $ask < 6; $ask++) {
        ($this->install)('acme/hello')->assertRedirect('/admin/plugins');
    }

    ($this->install)('acme/hello')->assertTooManyRequests();
    $this->travel(61)->seconds();
    ($this->install)('acme/hello')->assertRedirect('/admin/plugins');
});

it('counts two people, and two routes without a name, apart', function (): void {
    Route::get('/_limit/a', fn (): string => 'a')->middleware(['web', 'throttle:2,1']);
    Route::get('/_limit/b', fn (): string => 'b')->middleware(['web', 'throttle:2,1']);

    $this->actingAs($this->admin)->get('/_limit/a')->assertOk();
    $this->get('/_limit/a')->assertOk();
    $this->get('/_limit/a')->assertTooManyRequests();
    $this->get('/_limit/b')->assertOk();
    $this->actingAs(User::factory()->create())->get('/_limit/a')->assertOk();
});
