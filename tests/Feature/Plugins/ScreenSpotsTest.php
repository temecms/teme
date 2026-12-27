<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Pages\PluginPageEntries;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once dirname(__DIR__, 2).'/Fixtures/plugins/decorator/src/Decorator.php';

uses(RefreshDatabase::class);

/*
 * The spots of Teme's screens a plugin's page may fill (issue 1362, step 2):
 * Home, above a list, a file's details, and under a Settings page.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('decorator');
    $manifest = app(PluginRegistry::class)->find('tests/decorator')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/decorator', $manifest?->version() ?? '', $manifest?->capabilities() ?? [], [], [], null));
    app(PluginLoader::class)->load();

    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
});

afterEach(fn () => PluginFixtures::forget());

it('sends each screen the parts drawn there, and only those', function (): void {
    $labels = fn (string $address, User $person): array => array_map(
        fn (array $parts): array => array_column($parts, 'label'),
        $this->actingAs($person)->get($address)->assertOk()->viewData('page')['props']['pluginSpots'],
    );

    expect($labels('/admin/posts', $this->editor))->toBe(['list' => ['Posts nothing links to', 'On every list']])
        ->and($labels('/admin/pages', $this->editor))->toBe(['list' => ['On every list', 'Broken strip']])
        ->and($labels('/admin/media', $this->editor))->toBe(['list' => ['On every list', 'Below media'], 'media' => ['Pictures like this']])
        ->and($labels('/admin/settings/media', $this->admin))->toBe(['settings-page' => ['How photos look']])
        ->and($labels('/admin/settings/general', $this->admin))->toBe([])
        ->and($labels('/admin', $this->editor))->toBe([])
        ->and($labels('/admin/comments', $this->editor))->toBe(['any-screen' => ['Beside comments']])
        ->and($labels('/admin/tools/redirects', $this->editor))->toBe(['any-screen' => ['Under redirects']]);
});

it('puts the part on Home among the person’s panels, with its width and its plugin', function (): void {
    $this->actingAs($this->editor)->get('/admin')->assertInertia(function (Assert $page): void {
        $props = $page->toArray()['props'];
        $entry = collect($props['catalogue'])->firstWhere('key', 'plugin-page.decorator.ideas');
        $panel = collect($props['panels'])->firstWhere('key', 'plugin-page.decorator.ideas');

        expect($entry)->toMatchArray(['label' => 'Ideas for today', 'size' => 'medium', 'kind' => 'part', 'ownerName' => 'Decorator'])
            ->and($panel['part'])->toMatchArray(['code' => 'decorator', 'id' => 'ideas']);
    });
});

it('tells the plugin which file is open, and refuses one that isn’t in the library', function (): void {
    $data = route('plugins.page.data', ['decorator', 'similar']);
    $act = route('plugins.page.act', ['decorator', 'similar', 'press']);
    Storage::fake('media');
    Storage::fake('media-originals');
    $file = mediaUpload($this->editor, mediaJpeg(900, 600), 'ferry.jpg')->id;

    $this->actingAs($this->editor)->getJson("{$data}?media={$file}")->assertOk()->assertJsonPath('data.media', $file);
    $this->postJson("{$act}?media={$file}")->assertOk()->assertJsonPath('data.about', "similar.press {$file}");

    $missing = (string) Str::ulid();
    $this->getJson("{$data}?media={$missing}")->assertNotFound();
    $this->postJson("{$act}?media={$missing}")->assertForbidden();
});

it('keeps a part under Settings for whoever manages plugins, unless it names a permission', function (): void {
    $this->actingAs($this->editor)->getJson(route('plugins.page.data', ['decorator', 'quality']))->assertForbidden();
    $this->actingAs($this->admin)->getJson(route('plugins.page.data', ['decorator', 'quality']))->assertOk();
});

it('says what is wrong with where a part shows', function (): void {
    $manifest = PluginFixtures::manifest('decorator');
    $manifest['contributes']['pages'][0]['size'] = 'huge';
    $manifest['contributes']['pages'][1]['on'] = [];
    $manifest['contributes']['pages'][4]['on'] = ['media'];
    unset($manifest['contributes']['pages'][5]['on']);
    PluginFixtures::use(PluginFixtures::copy('decorator', $manifest));

    expect(app(PluginRegistry::class)->find('tests/decorator')?->problems)
        ->toContain('The page ideas’s size must be small, medium, large or full, and only a part on Home has one.')
        ->toContain('The page orphans’s on must be a list of names, such as "post" or "media".')
        ->toContain('The page similar names where it shows with on, which only a list, a settings-page, a screen or an any-screen may.')
        ->toContain('The page quality must name the Settings pages it shows on, such as "on": ["media"].');
});

it('shows a part on every screen when it says so, and never on Plugins, where one is turned off, or in the editor', function (): void {
    $manifest = PluginFixtures::manifest('decorator');
    $manifest['contributes']['pages'] = [['id' => 'help', 'label' => 'Help', 'icon' => 'plug', 'place' => 'any-screen', 'on' => ['*'], 'entry' => 'dist/part.js']];
    PluginFixtures::use(PluginFixtures::copy('decorator', $manifest));
    $parts = fn (string $address): array => $this->actingAs($this->admin)->get($address)->assertOk()->viewData('page')['props']['pluginSpots'];

    foreach (['/admin' => 'home', '/admin/users' => 'users', '/admin/settings/general' => 'settings/general', '/admin/tools' => 'tools'] as $address => $screen) {
        expect($parts($address)['any-screen'][0])->toMatchArray(['id' => 'help', 'screen' => $screen, 'at' => 'top']);
    }

    expect($parts('/admin/plugins'))->toBe([])->and($parts('/admin/plugins/slots'))->toBe([]);

    $draft = lifecycleDraft($this->admin, 'Harbour news');
    expect($parts("/admin/content/{$draft->id}/edit"))->toBe([]);
});

it('shows a part on any one item’s page when its address says so with a star, and not on the list or on New', function (): void {
    $manifest = PluginFixtures::manifest('decorator');
    $manifest['contributes']['pages'] = [
        ['id' => 'file', 'label' => 'About this file', 'icon' => 'plug', 'place' => 'any-screen', 'on' => ['media/*'], 'entry' => 'dist/part.js'],
        ['id' => 'ad', 'label' => 'About this ad', 'icon' => 'plug', 'place' => 'any-screen', 'on' => ['plugin/placard/records/ad/*'], 'entry' => 'dist/part.js'],
    ];
    PluginFixtures::use(PluginFixtures::copy('decorator', $manifest));
    $named = fn (string $screen): array => array_column(app(PluginPageEntries::class)->spots('any-screen', $this->admin, $screen), 'id');

    expect(app(PluginRegistry::class)->find('tests/decorator')?->problems)->toBe([])
        ->and($named('media/01J8'))->toBe(['file'])
        ->and($named('media'))->toBe([])
        ->and($named('media/01J8/edit'))->toBe([])
        ->and($named('plugin/placard/records/ad/12'))->toBe(['ad'])
        ->and($named('plugin/placard/records/ad/new'))->toBe([])
        ->and($named('plugin/placard/records/slot/12'))->toBe([]);
});

it('refuses a position its place doesn’t have, and a page that names no screen', function (): void {
    $manifest = PluginFixtures::manifest('decorator');
    $manifest['contributes']['pages'] = [
        ['id' => 'aside', 'label' => 'Aside', 'icon' => 'plug', 'place' => 'list', 'at' => 'side', 'entry' => 'dist/part.js'],
        ['id' => 'lost', 'label' => 'Lost', 'icon' => 'plug', 'place' => 'any-screen', 'entry' => 'dist/part.js'],
    ];
    PluginFixtures::use(PluginFixtures::copy('decorator', $manifest));

    expect(app(PluginRegistry::class)->find('tests/decorator')?->problems)
        ->toContain('The page aside’s at must be top or bottom, or side for any-screen, and only a list, media, a settings-page or any-screen has one.')
        ->toContain('The page lost must name the screens it shows on by their address, such as "on": ["comments"], or "*" for every one.');
});
