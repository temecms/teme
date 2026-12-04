<?php

declare(strict_types=1);

use App\Console\Commands\RunUpdater;
use App\Domain\Deployment\Health\Heartbeats;
use App\Domain\Settings\SecretStore;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Updates\Updater\UpdaterPlatforms;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingType;
use Tests\Fixtures\Updates\FakeUpdaterPlatform;

/*
 * Settings › Updates shows what the chosen driver declares, the connection check runs for whichever driver is
 * chosen, and a name no installed driver has is said plainly.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->notice = fn (): ?string => $this->actingAs($this->admin)->get('/admin/settings/updates')->assertOk()->inertiaProps('notice');
    // The page learns which driver the updater runs, as a request for Settings › Updates does.
    $this->keys = function (): array {
        $this->actingAs($this->admin)->get('/admin/settings/updates')->assertOk();

        return array_map(fn (Setting $setting): string => $setting->key, app(SettingsRegistry::class)->find('updates')->settings);
    };
});

it('declares every installed driver’s settings on a container that chooses nothing, until an updater has reported', function (): void {
    // A Compose site's web container: no TEME_UPDATER_PLATFORM, and not the role that runs everything.
    config(['teme.updater.platform' => null, 'teme.role' => 'web']);

    expect(($this->keys)())->toBe(['dokploy_api_key', 'stackstead_token']);
});

it('declares only the driver the updater reported, to a container that chooses nothing', function (): void {
    config(['teme.updater.platform' => null, 'teme.role' => 'web']);
    $fake = new FakeUpdaterPlatform;
    $fake->declared = [Setting::url('address', 'Address', 'Where the host answers.', 'next')];
    app(UpdaterPlatforms::class)->register('elsewhere', fn () => $fake);

    // The updater service has the name, and says so each pass.
    config(['teme.updater.platform' => 'dokploy']);
    app(UpdaterPlatforms::class)->report();
    config(['teme.updater.platform' => null]);

    expect(($this->keys)())->toBe(['dokploy_api_key']);

    config(['teme.updater.platform' => 'elsewhere']);
    app(UpdaterPlatforms::class)->report();
    config(['teme.updater.platform' => null]);

    expect(($this->keys)())->toBe(['address']);
});

it('says the reported name has no installed driver, to a container that chooses nothing', function (): void {
    config(['teme.updater.platform' => 'elsewhere', 'teme.role' => 'web']);
    app(UpdaterPlatforms::class)->report();
    config(['teme.updater.platform' => null]);

    expect(($this->keys)())->toBe([])
        ->and(($this->notice)())->toBe('TEME_UPDATER_PLATFORM names “elsewhere”, but no installed driver has that name. The installed drivers are dokploy, dokploy-application, stackstead.');
});

it('forgets a name the updater no longer has', function (): void {
    config(['teme.updater.platform' => 'dokploy', 'teme.role' => 'web']);
    app(UpdaterPlatforms::class)->report();
    config(['teme.updater.platform' => null]);
    app(UpdaterPlatforms::class)->learn();

    expect(app(UpdaterPlatforms::class)->shown())->toBe('dokploy');

    app(UpdaterPlatforms::class)->report();
    app(UpdaterPlatforms::class)->learn();

    expect(app(UpdaterPlatforms::class)->shown())->toBeNull();
});

it('declares the settings of the driver that is chosen, and of no other', function (): void {
    config(['teme.updater.platform' => 'dokploy']);

    expect(($this->keys)())->toBe(['dokploy_api_key']);

    $fake = new FakeUpdaterPlatform;
    $fake->declared = [Setting::url('address', 'Address', 'Where the host answers.', 'next'), Setting::secret('token', 'Token', 'Lets Teme update on the host.', 'next')->env('FAKE_HOST_TOKEN')];
    app(UpdaterPlatforms::class)->register('elsewhere', fn () => $fake);
    config(['teme.updater.platform' => 'elsewhere']);

    $group = app(SettingsRegistry::class)->find('updates');

    expect(($this->keys)())->toBe(['address', 'token'])
        ->and($group->setting('token')->type)->toBe(SettingType::Secret)
        ->and($group->ability)->toBe('updates.manage');
});

it('finds the token a site pasted before the drivers moved out of core, under the same group and key', function (): void {
    config(['teme.updater.platform' => 'dokploy']);
    dpKey('dkp_pasted_earlier');

    expect(app(SecretStore::class)->secret('updates', 'dokploy_api_key'))->toBe('dkp_pasted_earlier');

    $this->actingAs($this->admin)->get('/admin/settings/updates')->assertOk()
        ->assertInertia(fn ($page) => $page->where('secrets.dokploy_api_key.isSet', true));
});

it('says plainly that no installed driver has the name, and names the ones that are', function (): void {
    config(['teme.updater.platform' => 'elsewhere']);

    expect(($this->notice)())->toBe('TEME_UPDATER_PLATFORM names “elsewhere”, but no installed driver has that name. The installed drivers are dokploy, dokploy-application, stackstead.');
});

it('runs the driver’s own connection check, whichever driver is chosen, and shows its sentence', function (): void {
    $fake = new FakeUpdaterPlatform;
    $fake->checkSentence = 'The host wants a new token. Paste one below.';
    app(UpdaterPlatforms::class)->register('elsewhere', fn () => $fake);
    config(['teme.updater.platform' => 'elsewhere']);
    Cache::flush();

    app(RunUpdater::class)->pass();

    expect(($this->notice)())->toBe('The host wants a new token. Paste one below.');

    $fake->checkSentence = null;
    $this->travel(3)->minutes();
    app(RunUpdater::class)->pass();

    expect(($this->notice)())->toBeNull();
});

it('writes the driver name the updater reports only when it changes, or once ten seconds have passed', function (): void {
    $beaten = fn (): ?string => DB::table('heartbeats')->where('name', Heartbeats::UPDATER_PLATFORM_PREFIX.'dokploy')->value('beaten_at');
    config(['teme.updater.platform' => 'dokploy']);
    app(UpdaterPlatforms::class)->report();
    $first = $beaten();

    $this->travel(5)->seconds();
    app(UpdaterPlatforms::class)->report();

    expect($beaten())->toBe($first);

    $this->travel(6)->seconds();
    app(UpdaterPlatforms::class)->report();

    expect($beaten())->not->toBe($first);

    // A new name is written at once, and the old one goes.
    config(['teme.updater.platform' => 'elsewhere']);
    app(UpdaterPlatforms::class)->report();

    expect(DB::table('heartbeats')->where('name', 'like', Heartbeats::UPDATER_PLATFORM_PREFIX.'%')->pluck('name')->all())->toBe([Heartbeats::UPDATER_PLATFORM_PREFIX.'elsewhere']);
});
