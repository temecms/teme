<?php

declare(strict_types=1);

use App\Domain\Extensions\Directory\RefreshDirectory;
use App\Domain\Extensions\Installer\InstallerRunner;
use App\Domain\Extensions\Installer\UpdateCheck;
use App\Domain\Extensions\Operations\AgreeToExtensionRequest;
use App\Domain\Extensions\Operations\AskForUpdateCheck;
use App\Domain\Extensions\Operations\Input\AgreeToExtensionRequestInput;
use App\Domain\Extensions\Operations\Input\AskForUpdateCheckInput;
use App\Domain\Extensions\Operations\Input\KeepAgreedAccessInput;
use App\Domain\Extensions\Operations\KeepAgreedAccess;
use App\Domain\Extensions\Queries\DirectoryPackages;
use App\Domain\Extensions\Sources\DirectorySource;
use App\Domain\Extensions\Sources\ExtensionRequest;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginsScreen;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\Extensions\ExtensionsFolder;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/Sources/directory-support.php';

uses(RefreshDatabase::class);

/*
 * Newer versions (issue 1373): the installer finds them every hour, offers
 * only what fits, and asks before a version that wants more access runs.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.version' => '0.5.0', 'teme.extensions.packagist' => false]);
    $this->admin = User::factory()->create()->assignRole('administrator');
    app()->instance(Elevation::class, new OperatorElevation);
    $this->folder = ExtensionsFolder::make();
    config(['teme.extensions.path' => $this->folder->root]);
    app()->instance(InstallerRunner::class, $this->folder->runner());

    $this->once = fn () => $this->artisan('teme:installer', ['--once' => true])->assertExitCode(0);
    $this->update = function (string $package, string $version): string {
        $id = strtolower((string) Str::ulid());
        DB::table('extension_requests')->insert(['id' => $id, 'action' => 'update', 'kind' => 'plugin', 'package' => $package, 'constraint' => $version, 'source_kind' => ExtensionsFolder::SOURCE, 'status' => 'requested', 'requested_by' => $this->admin->id, 'requested_at' => now()]);

        return $id;
    };
    /** The plugin's row, as a fresh process that runs the current release sees it. */
    $this->row = function (string $package): array {
        PluginFixtures::forget();
        $path = $this->folder->store->path((string) $this->folder->store->current()).'/vendor/'.$package;
        $version = json_decode((string) file_get_contents($path.'/composer.json'), true)['version'];
        PluginFixtures::installed([$package => $path], [$package => ['version' => $version]]);
        app(PluginRegistry::class)->flush();

        return collect(app(PluginsScreen::class)->rows())->firstWhere('name', $package);
    };
});

afterEach(function (): void {
    PluginFixtures::forget();
    $this->folder->delete();
});

it('finds a newer version within the hour, or at once when asked (issue 1858)', function (): void {
    $this->travelTo(now()->startOfDay()->addHours(9));
    $this->folder->install('fixtures/hello-extension', '1.0.0');
    ($this->once)();

    $found = DB::table('extension_updates')->sole();
    expect($found)->toMatchObject(['package' => 'fixtures/hello-extension', 'kind' => 'plugin', 'installed' => '1.0.0', 'latest' => '1.1.0', 'blocked' => null]);

    // Not again within the hour, whatever changed.
    DB::table('extension_updates')->delete();
    $this->travel(50)->minutes();
    ($this->once)();
    expect(DB::table('extension_updates')->count())->toBe(0);

    app(AskForUpdateCheck::class)->execute(new AskForUpdateCheckInput((string) $this->admin->id));
    ($this->once)();
    expect(DB::table('extension_updates')->count())->toBe(1);

    DB::table('extension_updates')->delete();
    $this->travel(61)->minutes();
    ($this->once)();
    expect(DB::table('extension_updates')->count())->toBe(1);
})->group('composer');

it('looks with the directory’s newest list, not the one kept up to an hour ago (issue 1881)', function (): void {
    $keys = dirKeys();
    config(['teme.directory.public_keys' => [$keys['public']]]);
    $this->folder->install('fixtures/hello-extension', '1.0.0');
    $before = dirFiles($keys['secret'], [dirPackage('acme/links')]);
    dirServe($before);
    app(RefreshDirectory::class)->run();
    app(DirectorySource::class)->write($this->folder->root);

    $after = dirFiles($keys['secret'], [dirPackage('acme/links'), dirPackage('acme/new')], ['sequence' => 6]);
    dirServe($after);
    app(AskForUpdateCheck::class)->execute(new AskForUpdateCheckInput((string) $this->admin->id));
    ($this->once)();

    expect(file_get_contents($this->folder->root.'/directory/packages.json'))->toBe($after['composer/packages.json'])
        ->and(app(DirectoryPackages::class)->state()['sequence'])->toBe(6);
})->group('composer');

it('says why a newer version doesn’t fit this Teme', function (): void {
    $pins = ExtensionsFolder::pinsWith(['fixtures/core-lib' => '1.2.0']);
    $this->folder->install('fixtures/grows', '1.0.0', pins: $pins);
    app()->instance(InstallerRunner::class, $this->folder->runner($pins));
    ($this->once)();

    expect(DB::table('extension_updates')->sole())->latest->toBe('1.1.0')->blocked->toContain('fixtures/core-lib');
})->group('composer');

it('asks for the new access while the old version runs, then keeps the yes with the plugin', function (): void {
    $this->folder->install('fixtures/asks-more', '1.0.0');
    ($this->row)('fixtures/asks-more');
    app(EnablePlugin::class)->execute(new EnablePluginInput('fixtures/asks-more', '1.0.0', ['content.read'], [], [], (string) $this->admin->id));
    $before = $this->folder->store->current();

    $id = ($this->update)('fixtures/asks-more', '1.1.0');
    ($this->once)();
    $request = DB::table('extension_requests')->where('id', $id)->first();
    $needs = json_decode((string) $request->needs, true);

    expect($request->status)->toBe('waiting', (string) $request->error)
        ->and($needs['access'])->toMatchArray(['version' => '1.1.0', 'capabilities' => ['content.read', 'media.read']])
        ->and($needs['access']['words'])->toHaveCount(1)
        ->and($this->folder->store->current())->toBe($before)
        ->and(($this->row)('fixtures/asks-more'))->toMatchArray(['version' => '1.0.0', 'state' => 'enabled']);

    app(AgreeToExtensionRequest::class)->execute(new AgreeToExtensionRequestInput($id, $needs, (string) $this->admin->id));
    ($this->once)();
    expect(DB::table('extension_requests')->where('id', $id)->first())->status->toBe('done')
        ->and(json_decode((string) DB::table('extension_requests')->where('id', $id)->value('report'), true)['before'])->toBe('1.0.0');

    // From the new version's first moment, before the settle: it runs, and nobody is asked again (issue 2040).
    expect(($this->row)('fixtures/asks-more'))->toMatchArray(['version' => '1.1.0', 'state' => 'enabled', 'asksMore' => false]);
    $record = PluginRecord::query()->where('name', 'fixtures/asks-more')->sole();
    expect(app(PluginLoader::class)->skipReason($record, app(PluginRegistry::class)->find('fixtures/asks-more')))->toBeNull()
        ->and($record->consent['before']['capabilities'])->toBe(['content.read']);

    $this->artisan('teme:plugins:settle')->assertExitCode(0);

    expect(($this->row)('fixtures/asks-more'))->toMatchArray(['version' => '1.1.0', 'state' => 'enabled', 'agreedVersion' => '1.1.0'])
        ->and(DB::table('plugins')->value('consented_by'))->toBe($this->admin->id)
        ->and($record->refresh()->consent)->not->toHaveKey('before');
})->group('composer');

it('takes the yes back when the new version isn’t put in use, or can’t be turned on, and then says why (issue 2040)', function (): void {
    $this->folder->install('fixtures/asks-more', '1.0.0');
    ($this->row)('fixtures/asks-more');
    app(EnablePlugin::class)->execute(new EnablePluginInput('fixtures/asks-more', '1.0.0', ['content.read'], [], [], (string) $this->admin->id));
    $agreed = PluginRecord::query()->value('consent');
    $access = ['package' => 'fixtures/asks-more', 'version' => '1.1.0', 'capabilities' => ['content.read', 'media.read'], 'hosts' => [], 'hooks' => []];
    $id = ($this->update)('fixtures/asks-more', '1.1.0');
    DB::table('extension_requests')->where('id', $id)->update(['status' => 'running', 'agreed' => json_encode(['access' => $access]), 'agreed_by' => $this->admin->id]);
    $request = fn (): ExtensionRequest => ExtensionRequest::fromRow(DB::table('extension_requests')->where('id', $id)->first());
    $manifest = fn (array $over = []): Manifest => new Manifest([...json_decode((string) file_get_contents(ExtensionsFolder::PACKAGES.'/asks-more-1.1.0/teme-plugin.json'), true), ...$over]);
    $keep = fn (?Manifest $asks): bool => app(KeepAgreedAccess::class)->execute(new KeepAgreedAccessInput($request(), $asks));
    $consent = fn (): array => PluginRecord::query()->sole()->consent;

    // Only what was read: a version that asks for something else still waits.
    expect($keep($manifest(['capabilities' => ['content.read', 'media.read', 'content.write']])))->toBeFalse()
        ->and($keep($manifest(['version' => '1.2.0'])))->toBeFalse()
        ->and($consent())->toBe($agreed)
        ->and($keep($manifest()))->toBeTrue()
        ->and($consent()['capabilities'])->toBe(['content.read', 'media.read'])
        ->and($keep(null))->toBeTrue()
        ->and($consent())->toEqual($agreed);

    // Kept, in use, then refused as it is turned on.
    $keep($manifest());
    $this->folder->install('fixtures/asks-more', '1.1.0');
    ($this->row)('fixtures/asks-more');
    DB::table('extension_requests')->where('id', $id)->update(['status' => 'done', 'finished_at' => now(), 'agreed_by' => User::factory()->create()->assignRole('author')->id]);
    $this->artisan('teme:plugins:settle')->assertExitCode(0);

    $row = ($this->row)('fixtures/asks-more');
    expect($consent())->toEqual($agreed)
        ->and($row)->toMatchArray(['state' => 'waiting', 'asksMore' => true])
        ->and($row['reason'])->toStartWith('You agreed to version 1.1.0, but Teme couldn’t turn it on: ');
})->group('composer');

it('updates several one after another, says so on the screen, and can go back', function (): void {
    $this->folder->install('fixtures/hello-extension', '1.0.0');
    $this->folder->install('fixtures/asks-more', '1.0.0');
    ($this->once)();
    $screen = fn (): array => $this->actingAs($this->admin)->get(route('plugins.index'))->assertOk()->viewData('page')['props']['extensions'];

    expect(array_keys($screen()['updates']))->toEqualCanonicalizing(['fixtures/hello-extension', 'fixtures/asks-more'])
        ->and($screen()['updates']['fixtures/hello-extension'])->toMatchArray(['latest' => '1.1.0', 'blocked' => null]);

    // As the installer recorded them, so an update keeps coming from where the plugin came from.
    $source = strtolower((string) Str::ulid());
    DB::table('extension_sources')->insert(['id' => $source, 'kind' => ExtensionsFolder::SOURCE, 'label' => 'Fixtures', 'url' => 'https://example.com/fixtures', 'created_at' => now(), 'updated_at' => now()]);
    foreach (['fixtures/hello-extension', 'fixtures/asks-more'] as $package) {
        DB::table('extension_requests')->insert(['id' => strtolower((string) Str::ulid()), 'action' => 'install', 'kind' => 'plugin', 'package' => $package, 'constraint' => '1.0.0', 'source_kind' => ExtensionsFolder::SOURCE, 'source_id' => $source, 'status' => 'done', 'requested_at' => now(), 'finished_at' => now(), 'settled_at' => now()]);
    }

    $this->withSession(['auth.password_confirmed_at' => time()])->actingAs($this->admin)->from('/admin/plugins')
        ->post(route('plugins.update'), ['versions' => ['fixtures/hello-extension' => '^1.1.0', 'fixtures/asks-more' => '^1.1.0']])->assertRedirect('/admin/plugins');

    expect(array_column($screen()['active'], 'status'))->toEqualCanonicalizing(['requested', 'queued']);

    app()->instance(Elevation::class, new OperatorElevation);
    ($this->once)();

    $after = $screen();
    expect($after['active'])->toBe([])->and($after['updates'])->toBe([])
        ->and($after['earlier']['fixtures/hello-extension'])->toMatchArray(['version' => '1.0.0', 'to' => '1.1.0'])
        ->and(DB::table('extension_requests')->where('action', 'update')->pluck('requested_by')->unique()->all())->toBe([$this->admin->id]);
})->group('composer');

it('reads what changed from a changelog, for that version only', function (): void {
    $changelog = "# Changelog\n\n## [1.3.0] - 2026-12-01\n\n- Picks stories by what they say\n\n### Fixed\n\n- A slow page\n\n## 1.2.1\n\n- Older";

    expect(UpdateCheck::section($changelog, 'v1.3.0'))->toBe("- Picks stories by what they say\n\n### Fixed\n\n- A slow page")
        ->and(UpdateCheck::section($changelog, '1.2.1'))->toBe('- Older')
        ->and(UpdateCheck::section($changelog, '1.3'))->toBeNull()
        ->and(UpdateCheck::section('', '1.3.0'))->toBeNull();
});

it('looks and updates only for someone who may install', function (): void {
    $editor = User::factory()->create()->assignRole('editor');

    $this->actingAs($editor)->post(route('plugins.check'))->assertForbidden();
    $this->actingAs($editor)->post(route('plugins.update'), ['versions' => ['a/b' => '1.0.0']])->assertForbidden();
});

it('tries a refused version again the next day, or when asked, not every hour (issues 1487, 1858)', function (string $when): void {
    $this->travelTo(now()->startOfDay()->addHours(9));
    $this->folder->install('fixtures/hello-extension', '1.0.0');
    ($this->once)();
    DB::table('extension_updates')->update(['blocked' => 'The network was down.']);

    $this->travel(61)->minutes();
    ($this->once)();
    expect(DB::table('extension_updates')->sole()->blocked)->toBe('The network was down.');

    if ($when === 'asked') {
        $this->travel(1)->minutes();
        app(AskForUpdateCheck::class)->execute(new AskForUpdateCheckInput((string) $this->admin->id));
    } else {
        $this->travel(1)->days();
    }

    ($this->once)();
    expect(DB::table('extension_updates')->sole()->blocked)->toBeNull();
})->with(['asked', 'the next day'])->group('composer');
