<?php

/**
 * Tests that a limit with numbers counts by itself (issue 2120): looking
 * through the plugin directory never uses up the installs a minute allows,
 * the limit itself still holds, and no route shares its count with another.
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

it('gives every limit with numbers a name no other has, which Laravel then counts by', function (): void {
    $names = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && preg_match('/^throttle:\d+(?:,\d+)?(?:,(.*))?$/', $middleware, $found) === 1) {
                $names[$route->methods()[0].' '.$route->uri()] = $found[1] ?? '';
            }
        }
    }

    expect(count($names))->toBeGreaterThan(30)
        ->and(array_keys($names, '', true))->toBe([])
        // Fortify gives the two routes of one email check the same one.
        ->and(array_keys(array_filter(array_count_values($names), fn (int $uses): bool => $uses > 1)))->toBe(['verify-email:']);
});
