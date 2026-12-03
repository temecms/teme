<?php

declare(strict_types=1);

use App\Domain\Deployment\ReleaseRebuilds;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\SavePluginRecordInput;
use App\Domain\Plugins\Operations\SavePluginRecord;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Site\Insertions\InsertionCleaner;
use App\Domain\Site\Insertions\Operations\AllowPluginWebsite;
use App\Domain\Site\Insertions\Operations\Input\AllowPluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\Input\KeepPluginWebsitesInput;
use App\Domain\Site\Insertions\Operations\KeepPluginWebsites;
use App\Domain\Site\Insertions\Websites\MarkupWebsites;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Site\Insertions\Websites\PluginWebsites;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * The update's one snapshot (issue 872): the ad code already saved in each
 * plugin's code fields, read once as the release's rebuild, has exactly its
 * websites kept as allowed. Nothing saved or drawn afterwards is.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PlacardArea::reset();
    $this->editor = User::factory()->create()->assignRole('editor');

    PluginFixtures::use('placard');
    $manifest = app(PluginRegistry::class)->find('tests/placard')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    app(PluginLoader::class)->load();

    // Saved before the update: an ad's code, in a repeater's item, and the fallback setting's.
    DB::table('placard_ads')->insert([
        'name' => 'Summer sale',
        'status' => 'active',
        'impressions' => 0,
        'data' => json_encode(['location' => 'between_items', 'versions' => [['label' => 'Wide', 'code' => '<script src="https://tag.adnet.example/t.js"></script><iframe src="https://show.adnet.example/f"></iframe><script src="https://cdn.jsdelivr.net/npm/x.js"></script>', 'weight' => 1]]]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('settings')->updateOrInsert(['group_key' => 'plugin.placard'], ['overrides' => json_encode(['fallback' => '<img src="https://pix.adnet.example/p.gif" alt="">']), 'version' => 1, 'updated_at' => now()]);

    // As the update's migration leaves every plugin that inserts markup.
    DB::table('plugins')->where('code', 'placard')->update(['websites_snapshot_pending' => true]);

    $this->snapshot = function (): void {
        app()->instance(Elevation::class, new OperatorElevation);
        dispatch_sync(app(ReleaseRebuilds::class)->job('plugin-websites', JobActor::operator()));
        app()->forgetInstance(Elevation::class);
    };
    $this->kept = fn (): array => PluginWebsite::query()->where('plugin_code', 'placard')->orderBy('kind')->orderBy('host')->get(['kind', 'host', 'state', 'source', 'place'])->toArray();
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('keeps exactly the websites in the ad code saved before the update, shown as kept where it was saved', function (): void {
    ($this->snapshot)();

    expect(($this->kept)())->toBe([
        ['kind' => 'frame', 'host' => 'show.adnet.example', 'state' => 'allowed', 'source' => 'kept', 'place' => 'Ad: Ad code'],
        ['kind' => 'img', 'host' => 'pix.adnet.example', 'state' => 'allowed', 'source' => 'kept', 'place' => 'Settings: Fallback code'],
        ['kind' => 'script', 'host' => 'tag.adnet.example', 'state' => 'allowed', 'source' => 'kept', 'place' => 'Ad: Ad code'],
    ])->and(DB::table('plugins')->where('code', 'placard')->value('websites_snapshot_pending'))->toBeFalse()
        ->and(PluginWebsites::allows('placard', 'script', 'tag.adnet.example'))->toBeTrue();
});

it('keeps the websites pages recorded as waiting before the snapshot ran, and lets them into the page\'s policy', function (): void {
    // Between the migration and the job, a page draws the saved ad and records its websites as waiting.
    $ad = '<script src="https://tag.adnet.example/t.js"></script><iframe src="https://show.adnet.example/f"></iframe>';
    $drawn = app(MarkupWebsites::class)->for('placard', InsertionCleaner::clean($ad)['origins']);
    app(MarkupWebsites::class)->record();

    expect($drawn['script-src'] ?? [])->not->toContain('https://tag.adnet.example')
        ->and(PluginWebsite::query()->where('host', 'tag.adnet.example')->value('state'))->toBe(PluginWebsite::WAITING);

    ($this->snapshot)();
    app()->forgetScopedInstances();
    $policy = app(MarkupWebsites::class)->for('placard', InsertionCleaner::clean($ad)['origins']);

    expect(($this->kept)())->toBe([
        ['kind' => 'frame', 'host' => 'show.adnet.example', 'state' => 'allowed', 'source' => 'kept', 'place' => 'Ad: Ad code'],
        ['kind' => 'img', 'host' => 'pix.adnet.example', 'state' => 'allowed', 'source' => 'kept', 'place' => 'Settings: Fallback code'],
        ['kind' => 'script', 'host' => 'tag.adnet.example', 'state' => 'allowed', 'source' => 'kept', 'place' => 'Ad: Ad code'],
    ])->and($policy['script-src'])->toContain('https://tag.adnet.example')
        ->and($policy['frame-src'])->toContain('https://show.adnet.example');
});

it('leaves a website a person refused refused', function (): void {
    PluginWebsite::query()->create(['plugin_code' => 'placard', 'kind' => 'script', 'host' => 'tag.adnet.example', 'state' => PluginWebsite::REFUSED, 'source' => PluginWebsite::FROM_PAGE, 'requested_at' => now(), 'decided_at' => now()]);

    ($this->snapshot)();

    expect(PluginWebsite::query()->where('host', 'tag.adnet.example')->first(['state', 'source'])?->toArray())->toBe(['state' => 'refused', 'source' => 'page']);
});

it('keeps the saved ad code of a plugin that is disabled at the update', function (): void {
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/placard', null));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);

    ($this->snapshot)();

    expect(array_column(($this->kept)(), 'host'))->toBe(['show.adnet.example', 'pix.adnet.example', 'tag.adnet.example']);
});

it('takes the snapshot once: code saved after the update waits, and doesn\'t join the policy', function (): void {
    ($this->snapshot)();

    app()->forgetInstance(Elevation::class);
    app(SavePluginRecord::class)->execute(new SavePluginRecordInput('placard', 'ad', null, ['name' => 'Winter sale', 'location' => 'between_items', 'versions' => [['label' => 'Wide', 'code' => '<script src="https://new.adnet.example/n.js"></script>', 'weight' => '1']], 'types' => [], 'terms' => []], (string) $this->editor->id));

    expect(PluginWebsite::query()->where('host', 'new.adnet.example')->first(['state', 'source'])?->toArray())->toBe(['state' => 'waiting', 'source' => 'page'])
        ->and(PluginWebsites::allows('placard', 'script', 'new.adnet.example'))->toBeFalse()
        ->and(PluginWebsites::allowed('placard')['script-src'] ?? [])->not->toContain('https://new.adnet.example')
        ->and(fn () => app(KeepPluginWebsites::class)->execute(new KeepPluginWebsitesInput('placard')))->toThrow(AuthorizationException::class);
});

it('lets no one but the operator take the snapshot, and writes nothing when refused', function (): void {
    app()->forgetInstance(Elevation::class);

    expect(fn () => app(KeepPluginWebsites::class)->execute(new KeepPluginWebsitesInput('placard')))->toThrow(AuthorizationException::class)
        ->and(PluginWebsite::query()->count())->toBe(0)
        ->and(DB::table('plugins')->where('code', 'placard')->value('websites_snapshot_pending'))->toBeTrue();
});

it('lets a person with only the plugin\'s rights allow nothing, by saving or by asking', function (): void {
    app()->forgetInstance(Elevation::class);
    app(SavePluginRecord::class)->execute(new SavePluginRecordInput('placard', 'ad', null, ['name' => 'Winter sale', 'location' => 'between_items', 'versions' => [['label' => 'Wide', 'code' => '<iframe src="https://show.adnet.example/f"></iframe>', 'weight' => '1']], 'types' => [], 'terms' => []], (string) $this->editor->id));

    expect(fn () => scElevated(fn (): array => app(AllowPluginWebsite::class)->execute(new AllowPluginWebsiteInput('placard', 'frame', 'show.adnet.example', (string) $this->editor->id))))->toThrow(AuthorizationException::class)
        ->and(PluginWebsite::query()->where('state', PluginWebsite::ALLOWED)->count())->toBe(0)
        ->and(PluginWebsite::query()->sole()->state)->toBe(PluginWebsite::WAITING);
});
