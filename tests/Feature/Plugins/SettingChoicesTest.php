<?php

declare(strict_types=1);

use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Seams\PluginServices;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Settings\Queries\SettingsForm;
use App\Domain\Sitemaps\Sitemaps;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Settings\SettingChoice;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Sitemaps\SitemapPart;
use Teme\Contracts\Sitemaps\SitemapPartsReader;
use Tests\Fixtures\Plugins\Mapmaker\Mapmaker;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once dirname(__DIR__).'/Plugins/Seo/Seokit.php';
require_once dirname(__DIR__, 2).'/Fixtures/plugins/mapmaker/src/Mapmaker.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    Mapmaker::reset();
    $this->faults = new SeoSocketFaults;
    $this->clock = new SeoSocketClock;
    app()->instance(ListenerFaults::class, $this->faults);
    app()->instance(ColumnClock::class, $this->clock);
    PluginFixtures::use('mapmaker');
    app()->instance(Elevation::class, new OperatorElevation);
    $manifest = app(PluginRegistry::class)->find('tests/mapmaker')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/mapmaker', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], [], [], null));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();
    app()->forgetInstance(Elevation::class);
    $this->field = fn (): array => collect(app(SettingsForm::class)->find('plugin.mapmaker')['fields'] ?? [])->firstWhere('key', 'parts');
});

afterEach(function (): void {
    Mapmaker::reset();
    PluginFixtures::forget();
});

it('draws a switches setting with the switches its plugin gives when the page opens, as plain text, each value once', function (): void {
    Mapmaker::$switches = fn (string $key): array => $key === 'parts' ? [
        new SettingChoice('items-post', '<b>Posts</b>', note: '12'),
        new SettingChoice('items-post', 'Posts again'),
        new SettingChoice('items-page', 'Pages', unavailable: 'Hidden from search in Settings › Search and social'),
        new SettingChoice('', 'Nothing'),
    ] : [];

    expect(($this->field)())->toMatchArray([
        'type' => 'switches',
        'enabledWhen' => ['listed' => true],
        'choices' => [
            ['value' => 'items-post', 'label' => 'Posts', 'note' => '12', 'unavailable' => null],
            ['value' => 'items-page', 'label' => 'Pages', 'note' => null, 'unavailable' => 'Hidden from search in Settings › Search and social'],
        ],
    ]);
});

it('draws no switches, and records the fault, when the plugin throws, answers wrongly or runs slow', function (): void {
    Mapmaker::$switches = fn (): array => throw new RuntimeException('Broken');

    expect(($this->field)()['choices'])->toBe([]);

    Mapmaker::$switches = fn (): array => ['items-post'];

    expect(($this->field)()['choices'])->toBe([]);

    Mapmaker::$switches = function (): array {
        $this->clock->now += 600_000_000;

        return [new SettingChoice('items-post', 'Posts')];
    };

    expect(($this->field)()['choices'])->toBe([])
        ->and(array_map(fn (array $fault): string => $fault[1], $this->faults->seen))->toBe(['tests/mapmaker#setting-choices', 'tests/mapmaker#setting-choices', 'tests/mapmaker#setting-choices']);
});

it('stores the values switched off, and keeps them when the form sends none', function (): void {
    $save = fn (array $values) => app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.mapmaker', $values, [], [], app(SettingsForm::class)->find('plugin.mapmaker')['version'], (string) $this->admin->id));

    expect(app(SettingsReader::class)->stringList('plugin.mapmaker', 'parts'))->toBe([]);

    $save(['parts' => ['', 'terms-tag', 'authors', 'terms-tag']]);

    expect(app(SettingsReader::class)->stringList('plugin.mapmaker', 'parts'))->toBe(['terms-tag', 'authors']);

    // Greyed by its enabledWhen, the form sends nothing for it.
    $save(['listed' => false]);

    expect(app(SettingsReader::class)->stringList('plugin.mapmaker', 'parts'))->toBe(['terms-tag', 'authors']);
});

it('writes nothing when someone who may not manage plugins saves a switches setting', function (): void {
    $editor = User::factory()->create()->assignRole('editor');

    expect(fn () => app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.mapmaker', ['parts' => ['authors']], [], [], 0, (string) $editor->id)))
        ->toThrow(AuthorizationException::class)
        ->and(app(SettingsReader::class)->stringList('plugin.mapmaker', 'parts'))->toBe([]);
});

it('refuses an enabledWhen that names a setting declared after it', function (): void {
    $manifest = PluginFixtures::manifest('mapmaker');
    $manifest['contributes']['settings'] = array_reverse($manifest['contributes']['settings']);
    $errors = app(ContributionsValidator::class)->errors($manifest['contributes'], '1.0.0', $manifest['capabilities']);

    expect($errors)->toContain('The setting “parts” has an enabledWhen that must map settings declared before it to a value, or a list of values.');
});

it('offers a plugin granted sitemaps the sitemap’s parts, those listed and those hidden from search', function (): void {
    cmSettings(['hide_type_page' => true], SearchAndSocial::KEY);

    $granted = app(PluginServices::class)->for('tests/mapmaker', 'mapmaker', ['sitemaps'], []);
    $refused = app(PluginServices::class)->for('tests/mapmaker', 'mapmaker', [], []);
    $hidden = $granted[SitemapPartsReader::class]->hidden();

    expect($refused)->not->toHaveKey(SitemapPartsReader::class)
        ->and(array_map(fn (SitemapPart $part): array => [$part->name(), $part->label], $hidden->parts))->toContain(['items-page', 'Pages'])
        ->and($granted[SitemapPartsReader::class]->listed()->names())->not->toContain('items-page');
});

it('reads what is hidden from search from the sitemap’s own providers, each kind its part', function (): void {
    expect(app(Sitemaps::class)->hiddenFromSearch()->names())->toBe([]);

    cmSettings(['hide_type_page' => true, 'hide_taxonomy_tag' => true, 'hide_author' => true], SearchAndSocial::KEY);

    $hidden = app(Sitemaps::class)->hiddenFromSearch()->names();

    expect($hidden)->toContain('items-page', 'terms-tag', 'authors')
        ->and($hidden)->not->toContain('items-post', 'terms-category')
        ->and(app(PluginServices::class)->for('tests/mapmaker', 'mapmaker', ['sitemaps'], [])[SitemapPartsReader::class]->hidden()->names())->toBe($hidden);
});
