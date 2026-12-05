<?php

declare(strict_types=1);

use App\Domain\Addresses\PathProjection;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Seo\SocketTooSlow;
use App\Domain\RobotsTxt\RobotsTxt;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Sitemaps\Sitemaps;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Sitemaps\SitemapChoice;
use Teme\Contracts\Sitemaps\SitemapPart;
use Teme\Contracts\Sitemaps\SitemapParts;
use Tests\Fixtures\Plugins\Mapmaker\Mapmaker;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Seokit\Seokit;

require_once dirname(__DIR__).'/Plugins/Seo/Seokit.php';
require_once dirname(__DIR__, 2).'/Fixtures/plugins/mapmaker/src/Mapmaker.php';

uses(RefreshDatabase::class);

/**
 * Enables Mapmaker, agreeing to what it asks, and loads every enabled
 * plugin again.
 */
function mapmakerEnabled(): void
{
    app()->instance(Elevation::class, new OperatorElevation);
    $manifest = app(PluginRegistry::class)->find('tests/mapmaker')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/mapmaker', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], [], [], null));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();
    app()->forgetInstance(Elevation::class);
    smChoicesForget();
}

/**
 * Forgets the choices asked in this request, as a new request would.
 */
function smChoicesForget(): void
{
    app()->forgetScopedInstances();
}

/**
 * The children the index lists, by name.
 *
 * @return list<string>
 */
function smChildren(): array
{
    smChoicesForget();

    return array_values(array_map(
        fn (string $address): string => (string) preg_replace('~^http://localhost/sitemap-(.+)\.xml$~', '$1', $address),
        app(Sitemaps::class)->index(),
    ));
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->author = User::factory()->create(['name' => 'Jane Doe'])->assignRole('author');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->admin = User::factory()->create()->assignRole('administrator');
    app(PathProjection::class)->syncUser($this->author);
    $this->news = typesTerm($this->editor, 'category', 'News');
    $this->harbour = typesTerm($this->editor, 'tag', 'Harbour');
    pageArticle($this->author, 'Harbour news', categories: [$this->news], tags: [$this->harbour]);
    Mapmaker::reset();
    PluginFixtures::use('seokit', 'mapmaker');
});

afterEach(function (): void {
    Mapmaker::reset();
    Seokit::reset();
    PluginFixtures::forget();
});

it('offers what core lists now, labelled, and leaves out a part a plugin leaves out, whose address then answers 404', function (): void {
    expect(smChildren())->toContain('terms-tag');

    mapmakerEnabled();
    Mapmaker::$choice = fn (SitemapParts $offered): SitemapChoice => SitemapChoice::leaveOut('terms-tag');

    expect(smChildren())->not->toContain('terms-tag')
        ->and(smChildren())->toContain('items-post', 'terms-category')
        ->and(array_map(fn (SitemapPart $part): array => [$part->kind, $part->key, $part->name(), $part->label], Mapmaker::$offered[0]->parts))
        ->toContain([SitemapPart::ITEMS, 'post', 'items-post', 'Posts'], [SitemapPart::TERMS, 'tag', 'terms-tag', 'Tags']);

    smChoicesForget();
    $this->get('/sitemap-terms-tag.xml')->assertNotFound();
    smChoicesForget();
    $this->get('/sitemap-terms-category.xml')->assertOk();
});

it('answers 404 for the sitemap and every part, and drops robots.txt’s Sitemap line, while a plugin says off', function (): void {
    expect(RobotsTxt::text())->toContain('Sitemap: http://localhost/sitemap.xml');

    mapmakerEnabled();
    Mapmaker::$choice = fn (): SitemapChoice => SitemapChoice::off();

    smChoicesForget();
    $this->get('/sitemap.xml')->assertNotFound();
    smChoicesForget();
    $this->get('/sitemap-items-post.xml')->assertNotFound();
    smChoicesForget();
    expect(RobotsTxt::text())->not->toContain('Sitemap:');
});

it('never brings back a part core hides from search, and never offers it', function (): void {
    cmSettings(['hide_type_post' => true], SearchAndSocial::KEY);
    mapmakerEnabled();
    Mapmaker::$choice = fn (): SitemapChoice => new SitemapChoice(false, []);

    expect(smChildren())->not->toContain('items-post')
        ->and(Mapmaker::$offered[0]->names())->not->toContain('items-post');
});

it('leaves out what any plugin leaves out', function (): void {
    seokitEnabled();
    PluginFixtures::use('seokit', 'mapmaker');
    mapmakerEnabled();
    Seokit::$sitemapChoice = fn (): SitemapChoice => SitemapChoice::leaveOut('terms-tag');
    Mapmaker::$choice = fn (): SitemapChoice => SitemapChoice::leaveOut('terms-category', 'not-a-part');

    expect(smChildren())->not->toContain('terms-tag', 'terms-category')
        ->and(smChildren())->toContain('items-post', 'plugin-seokit-news');
});

it('lists the sitemap as core does, and records the fault, when the plugin throws, answers wrongly or runs slow', function (): void {
    ['faults' => $faults, 'clock' => $clock] = seokitEnabled();
    Seokit::$sitemapChoice = fn (): SitemapChoice => throw new RuntimeException('Broken');

    expect(smChildren())->toContain('terms-tag')
        ->and(Sitemaps::on())->toBeTrue();

    Seokit::$sitemapChoice = fn (): string => 'off';

    expect(smChildren())->toContain('terms-tag');

    Seokit::$sitemapChoice = function () use ($clock): SitemapChoice {
        // Runs past the two-second budget on the clock core reads.
        $clock->now += 2_500_000_000;

        return SitemapChoice::off();
    };

    expect(smChildren())->toContain('terms-tag')
        ->and(array_map(fn (array $fault): string => $fault[1], $faults->seen))->toBe(['tests/seokit#sitemap-parts', 'tests/seokit#sitemap-parts', 'tests/seokit#sitemap-parts'])
        ->and($faults->seen[0][3])->toBeInstanceOf(RuntimeException::class)
        ->and($faults->seen[1][3])->toBeInstanceOf(TypeError::class)
        ->and($faults->seen[2][3])->toBeInstanceOf(SocketTooSlow::class);
});

it('never asks a plugin not granted sitemaps', function (): void {
    PluginFixtures::use('seokit', PluginFixtures::copy('mapmaker', ['capabilities' => []]));
    mapmakerEnabled();
    Mapmaker::$choice = fn (): SitemapChoice => SitemapChoice::off();

    expect(smChildren())->toContain('terms-tag')
        ->and(Sitemaps::on())->toBeTrue()
        ->and(Mapmaker::$offered)->toBe([]);
});

it('asks once a request', function (): void {
    mapmakerEnabled();
    Mapmaker::$choice = fn (): SitemapChoice => SitemapChoice::leaveOut('terms-tag');
    smChoicesForget();

    app(Sitemaps::class)->index();
    Sitemaps::on();

    expect(Mapmaker::$offered)->toHaveCount(1);
});

it('purges the stored index and robots.txt through the page cache when the plugin’s settings are saved, and brings every part back when it is disabled', function (): void {
    mapmakerEnabled();
    Mapmaker::$choice = fn (): SitemapChoice => SitemapChoice::leaveOut('terms-tag');
    $folder = cacheOn();

    try {
        smChoicesForget();
        addrGet('/sitemap.xml')->assertHeader('X-Teme-Cache', 'MISS');
        smChoicesForget();
        addrGet('/robots.txt')->assertHeader('X-Teme-Cache', 'MISS');

        expect(cacheEntry('/sitemap.xml')?->tags)->toContain('plugin:mapmaker')
            ->and(cacheEntry('/robots.txt')?->tags)->toContain('plugin:mapmaker', 'sitemap');

        app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.mapmaker', ['listed' => false], [], [], 0, (string) $this->admin->id));

        expect(cacheKept('/sitemap.xml', '/robots.txt'))->toBe([]);

        smChoicesForget();
        expect(smLocs((string) addrGet('/sitemap.xml')->getContent()))->not->toContain('http://localhost/sitemap-terms-tag.xml');

        app()->instance(Elevation::class, new OperatorElevation);
        app(DisablePlugin::class)->execute(new DisablePluginInput('tests/mapmaker', (string) $this->admin->id));
        app()->forgetInstance(Elevation::class);
        app()->instance(LoadedPlugins::class, new LoadedPlugins);
        app(PluginLoader::class)->load();

        expect(cacheKept('/sitemap.xml'))->toBe([]);

        expect(smChildren())->toContain('terms-tag');
    } finally {
        cacheOff($folder);
    }
});
