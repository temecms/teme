<?php

/**
 * Tests the Uninstall dialog's two routes: the preview it reads and the
 * uninstall it posts, behind plugins.manage and a fresh password.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\UninstallPluginInput;
use App\Domain\Plugins\Operations\UninstallPlugin;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    PluginFixtures::use('tables');

    // Enabled and disabled as the operator, who needs no password.
    app()->instance(Elevation::class, new OperatorElevation);
    $manifest = app(PluginRegistry::class)->find('tests/tables')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/tables', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app()->forgetInstance(Elevation::class);
});

afterEach(fn () => PluginFixtures::forget());

$disable = fn () => app(DisablePlugin::class)->execute(new DisablePluginInput('tests/tables', null));

it('previews what goes, in groups with counts, and what stays', function () use ($disable): void {
    app()->instance(Elevation::class, new OperatorElevation);
    $disable();
    app()->forgetInstance(Elevation::class);

    $preview = $this->actingAs($this->admin)->getJson('/admin/plugins/tables/uninstall-preview')->assertOk()->json();

    expect($preview['canUninstall'])->toBeTrue()
        ->and($preview['blockers'])->toBe([])
        ->and(array_column($preview['groups'], 'key'))->toBe(['data', 'added', 'derived'])
        ->and($preview['groups'][0]['lines'][0]['names'])->toEqualCanonicalizing(['tables_links', 'tables_clicks'])
        ->and($preview['stays'])->not->toBe([]);
});

it('says an enabled plugin can’t be uninstalled yet', function (): void {
    $this->actingAs($this->admin)->getJson('/admin/plugins/tables/uninstall-preview')
        ->assertOk()
        ->assertJsonPath('enabled', true)
        ->assertJsonPath('canUninstall', false);
});

it('previews nothing for a plugin with no record', function (): void {
    $this->actingAs($this->admin)->getJson('/admin/plugins/nothing/uninstall-preview')->assertNotFound();
});

it('uninstalls after the password, and removes it all', function () use ($disable): void {
    app()->instance(Elevation::class, new OperatorElevation);
    $disable();
    app()->forgetInstance(Elevation::class);

    $this->actingAs($this->admin)->withSession(scConfirmed())->postJson('/admin/plugins/tables/uninstall')
        ->assertOk()->assertJsonPath('uninstalled', true);

    expect(PluginRecord::query()->count())->toBe(0)
        ->and(Schema::hasTable('tables_links'))->toBeFalse();
});

it('answers 423 and removes nothing without a fresh password', function () use ($disable): void {
    app()->instance(Elevation::class, new OperatorElevation);
    $disable();
    app()->forgetInstance(Elevation::class);

    $this->actingAs($this->admin)->postJson('/admin/plugins/tables/uninstall')->assertStatus(423);

    expect(PluginRecord::query()->count())->toBe(1)
        ->and(Schema::hasTable('tables_links'))->toBeTrue();
});

it('refuses someone without plugins.manage and removes nothing', function () use ($disable): void {
    app()->instance(Elevation::class, new OperatorElevation);
    $disable();
    app()->forgetInstance(Elevation::class);
    $editor = User::factory()->create()->assignRole('editor');

    $this->actingAs($editor)->withSession(scConfirmed())->postJson('/admin/plugins/tables/uninstall')->assertForbidden();

    expect(PluginRecord::query()->count())->toBe(1)
        ->and(Schema::hasTable('tables_links'))->toBeTrue();
});

it('writes nothing when the operation is asked by an actor who may not', function () use ($disable): void {
    app()->instance(Elevation::class, new OperatorElevation);
    $disable();
    $editor = User::factory()->create()->assignRole('editor');

    expect(fn () => app(UninstallPlugin::class)->execute(new UninstallPluginInput('tests/tables', (string) $editor->id)))->toThrow(AuthorizationException::class);

    expect(PluginRecord::query()->count())->toBe(1);
});

it('refuses an enabled plugin over the web with the reason, and removes nothing', function (): void {
    $this->actingAs($this->admin)->withSession(scConfirmed())->postJson('/admin/plugins/tables/uninstall')
        ->assertStatus(422)->assertJsonPath('message', 'Turn it off before you uninstall it.');

    expect(PluginRecord::query()->count())->toBe(1);
});
