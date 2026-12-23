<?php

declare(strict_types=1);

use App\Domain\Notices\NoticeMail;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\SettingHosts;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * A host named in a plugin's record (issue 469): the save goes ahead, the
 * plugin can't reach the host until someone who manages plugins agrees, and
 * reaches it until someone removes it.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PlacardArea::reset();
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->admin = User::factory()->create(['name' => 'Ada'])->assignRole('administrator');

    $manifest = PluginFixtures::reportingPlacard();
    PluginFixtures::use(PluginFixtures::copy('placard', $manifest));
    $found = app(PluginRegistry::class)->find('tests/placard');
    expect($found?->problems)->toBe([]);
    $this->enable = function (): void {
        app()->instance(Elevation::class, new OperatorElevation);
        auth()->forgetGuards();
        $manifest = app(PluginRegistry::class)->find('tests/placard')?->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest?->version() ?? '', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    };
    ($this->enable)();
    app(PluginLoader::class)->load();

    $this->ad = fn (string $address, string $where = 'between_items'): array => [
        'name' => 'Sponsor banner',
        'location' => $where,
        'versions' => [['label' => 'Wide', 'code' => '<b>Ad</b>', 'weight' => '1']],
        'types' => [],
        'terms' => [],
        'report_url' => $address,
    ];
    $this->save = fn (array $values, ?string $id = null) => $this->actingAs($this->editor)
        ->post(route('plugins.area.save', ['code' => 'placard', 'record' => 'ad', 'id' => $id]), ['values' => $values])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->kept = fn (): array => PluginRecord::query()->where('name', 'tests/placard')->sole()->consent['recordHosts'] ?? [];
    // The outbound door asks this at each call (HostsFromSettingsTest).
    $this->reachable = fn (): array => app(SettingHosts::class)->reachable('tests/placard');
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('keeps the record, holds back its host, and tells the people who manage plugins once', function (): void {
    Notification::fake();
    ($this->save)(($this->ad)('https://reports.example.org/weekly'));

    expect(($this->kept)())->toBe(['reports.example.org' => ['title' => 'Sponsor banner']])
        ->and(session('inertia.flash_data.toast.message'))->toBe('Saved. Placard can’t reach reports.example.org yet: it waits for someone who manages plugins to agree.');
    expect(($this->reachable)())->toBe([]);
    Notification::assertSentTo($this->admin, NoticeMail::class, fn (NoticeMail $mail): bool => $mail->kind === 'plugins.host_waiting');

    ($this->save)(($this->ad)('https://reports.example.org/monthly'), '1');
    Notification::assertSentToTimes($this->admin, NoticeMail::class, 1);
});

it('lets the plugin reach the host once someone who manages plugins agrees, until they remove it', function (): void {
    ($this->save)(($this->ad)('https://reports.example.org/weekly'));

    // Whoever may only manage ads agrees to nothing.
    $this->actingAs($this->editor)->post(route('plugins.hosts.agree', 'placard'), ['host' => 'reports.example.org'])->assertForbidden();
    $this->actingAs($this->editor)->get(route('plugins.area.edit', ['code' => 'placard', 'record' => 'ad', 'id' => '1']))
        ->assertInertia(fn (Assert $page) => $page->where('hosts.waiting.report_url', 'reports.example.org')->where('hosts.manager', false));

    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->post(route('plugins.hosts.agree', 'placard'), ['host' => 'reports.example.org'])->assertRedirect();
    expect(($this->reachable)())->toBe(['reports.example.org']);
    $this->get(route('plugins.area.edit', ['code' => 'placard', 'record' => 'ad', 'id' => '1']))
        ->assertInertia(fn (Assert $page) => $page->where('hosts.waiting', [])->where('hosts.manager', true));
    $this->get(route('plugins.index'))->assertInertia(fn (Assert $page) => $page
        ->where('plugins.0.hosts.0.host', 'reports.example.org')
        ->where('plugins.0.hosts.0.waiting', false)
        ->where('plugins.0.hosts.0.by', 'Ada')
        ->where('plugins.0.hosts.0.title', 'Sponsor banner'));

    // Enabling it again keeps the yes.
    ($this->enable)();
    expect(($this->reachable)())->toBe(['reports.example.org']);

    $this->actingAs($this->admin)->post(route('plugins.hosts.remove', 'placard'), ['host' => 'reports.example.org'])->assertRedirect();
    expect(($this->reachable)())->toBe([]);
    $this->get(route('plugins.index'))->assertInertia(fn (Assert $page) => $page->where('plugins.0.hosts.0.waiting', true));
});

it('asks for the password to agree, and for none to remove', function (): void {
    ($this->save)(($this->ad)('https://reports.example.org/weekly'));
    app()->forgetInstance(Elevation::class);

    $this->actingAs($this->admin)->post(route('plugins.hosts.agree', 'placard'), ['host' => 'reports.example.org'], ['X-Teme-Ask-In-Place' => '1'])->assertStatus(423);
    expect(($this->kept)()['reports.example.org'])->not->toHaveKey('at');

    $this->withSession(['auth.password_confirmed_at' => time()])->post(route('plugins.hosts.agree', 'placard'), ['host' => 'reports.example.org'])->assertRedirect();
    expect(($this->kept)()['reports.example.org'])->toHaveKey('at');

    $this->withSession(['auth.password_confirmed_at' => 0])->post(route('plugins.hosts.remove', 'placard'), ['host' => 'reports.example.org'])->assertRedirect();
    expect(($this->kept)()['reports.example.org'])->not->toHaveKey('at');
});

it('holds nothing back for a host its manifest names, or for a field its form hides', function (): void {
    ($this->save)(($this->ad)('https://api.example.com/weekly'));
    ($this->save)(($this->ad)('https://reports.example.org/weekly', 'region'));

    expect(($this->kept)())->toBe([]);
});

it('refuses hostsFrom that names a record field which is not an address', function (): void {
    PluginFixtures::use(PluginFixtures::copy('placard', [...PluginFixtures::reportingPlacard(), 'hostsFrom' => ['ad.name']]));

    expect(app(PluginRegistry::class)->find('tests/placard')?->problems)
        ->toContain('hostsFrom names ad.name, which is not one of its url or urls settings, or of its records’ url fields.');
});
