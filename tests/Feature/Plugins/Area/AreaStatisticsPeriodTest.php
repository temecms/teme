<?php

/**
 * The statistics period select and the dates handed to the plugin.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Area\AreaContexts;
use App\Domain\Plugins\Area\AreaPeriods;
use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\AreaReads;
use App\Domain\Plugins\Area\DeclaredArea;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginAreaScreen;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\AreaPeriod;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\Figure;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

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

    DB::table('placard_ads')->insert([
        'name' => 'Summer sale',
        'status' => 'active',
        'impressions' => 10,
        'data' => json_encode(['location' => 'between_items']),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('defaults the overview to the last 30 days and lists the periods in order', function (): void {
    $this->actingAs($this->editor)
        ->get(route('plugins.area.show', ['code' => 'placard']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.id', AreaPeriod::LAST_30_DAYS)
            ->where('period.options.0.label', 'Today')
            ->where('period.options.1.label', 'Yesterday')
            ->where('period.options.3.label', 'Last 30 days')
            ->where('period.options.5.label', 'Last 12 months')
            ->where('period.options.8.label', 'This year')
            ->has('period.range')
            ->has('period.compare'));
});

it('hands the chosen period’s dates to figures and charts', function (): void {
    PlacardArea::$on['figures'] = function (string $page, string $block, AreaContext $context): array {
        expect($context->period)->not->toBeNull()
            ->and($context->period?->id)->toBe(AreaPeriod::LAST_7_DAYS);

        return ['impressions' => Figure::number(12, 0.25)];
    };

    PlacardArea::$on['chart'] = function (string $page, string $block, AreaContext $context): Chart {
        expect($context->period?->id)->toBe(AreaPeriod::LAST_7_DAYS);

        return new Chart(
            ['2026-11-22', '2026-11-23'],
            ['impressions' => [1, 2]],
            ['impressions' => [0, 1]],
        );
    };

    $this->actingAs($this->editor)
        ->get(route('plugins.area.show', ['code' => 'placard', 'period' => AreaPeriod::LAST_7_DAYS]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('period.id', AreaPeriod::LAST_7_DAYS));

    // Deferred block props load through a partial reload in the browser; call data through the screen for the period.
    $plugin = app(PluginAreas::class)->find('placard');
    $screen = app(PluginAreaScreen::class);
    $figures = $screen->data($plugin, 'overview', 'totals', (string) $this->editor->id, [], AreaPeriod::LAST_7_DAYS);
    $chart = $screen->data($plugin, 'overview', 'daily', (string) $this->editor->id, [], AreaPeriod::LAST_7_DAYS);

    expect($figures['items'][0]['label'] ?? null)->toBe('Impressions')
        ->and($figures['items'][0]['change'] ?? null)->toBe(0.25)
        ->and($chart['series'][0]['dashed'] ?? false)->toBeFalse()
        ->and(collect($chart['series'])->firstWhere('dashed', true)['label'] ?? null)->toBe('The 7 days before');
});

it('keeps the plugin’s figure label when the period changes', function (): void {
    $plugin = app(PluginAreas::class)->find('placard');
    $figures = app(PluginAreaScreen::class)
        ->data($plugin, 'overview', 'totals', (string) $this->editor->id, [], AreaPeriod::THIS_YEAR);

    expect($figures['items'][0]['label'] ?? null)->toBe('Impressions')
        ->and($figures['items'][0]['thing'] ?? null)->toBe('impressions');
});

it('writes period dates in the person’s language, in that language’s own order', function (): void {
    app()->setLocale('fr');

    $shown = AreaPeriods::shown('2026-10-18', 'UTC', 'fr');

    expect($shown)->toBe('18 oct. 2026')
        ->and(AreaPeriods::shown('2026-10-18', 'UTC', 'en'))->toBe('Oct 18, 2026')
        ->and(AreaPeriods::of(AreaPeriod::THIS_YEAR, 'UTC', new DateTimeImmutable('2026-06-30'))->unit)->toBe(AreaPeriod::UNIT_WEEK)
        ->and(AreaPeriods::of(AreaPeriod::LAST_90_DAYS, 'UTC')->unit)->toBe(AreaPeriod::UNIT_DAY)
        ->and(AreaPeriods::of(AreaPeriod::LAST_7_DAYS, 'UTC')->unit)->toBe(AreaPeriod::UNIT_DAY);
});

it('marks a figures block empty when the plugin returns no figures and declared empty words', function (): void {
    PlacardArea::$on['figures'] = fn (): array => [];

    $plugin = app(PluginAreas::class)->find('placard');
    $data = app(PluginAreaScreen::class)
        ->data($plugin, 'overview', 'totals', (string) $this->editor->id);

    expect($data['empty'] ?? false)->toBeTrue()
        ->and($data['failed'])->toBeNull();
});

it('marks a figures block empty when empty is true and figures() is empty', function (): void {
    $plugin = app(PluginAreas::class)->find('placard');
    $block = $plugin->area->page('overview')['blocks'][0];
    $block['empty'] = true;
    PlacardArea::$on['figures'] = fn (): array => [];

    $data = app(AreaReads::class)->figures(
        $plugin,
        'overview',
        $block,
        AreaContexts::for('placard', (string) $this->editor->id),
    );

    expect($data['empty'] ?? false)->toBeTrue()
        ->and($data['items'])->toBe([]);
});

it('shows dashes for an empty figures() answer when the block declared no empty', function (): void {
    $plugin = app(PluginAreas::class)->find('placard');
    $block = $plugin->area->page('overview')['blocks'][0];
    unset($block['empty']);
    PlacardArea::$on['figures'] = fn (): array => [];

    $data = app(AreaReads::class)->figures(
        $plugin,
        'overview',
        $block,
        AreaContexts::for('placard', (string) $this->editor->id),
    );

    expect($data['empty'] ?? false)->toBeFalse()
        ->and($data['items'][0]['value'])->toBeNull()
        ->and($data['items'])->not->toBeEmpty();
});

it('hands the 90 days before as the comparison label', function (): void {
    PlacardArea::$on['chart'] = fn (): Chart => new Chart(
        ['2026-09-01', '2026-09-08'],
        ['impressions' => [1, 2]],
        ['impressions' => [0, 1]],
    );

    $plugin = app(PluginAreas::class)->find('placard');
    $chart = app(PluginAreaScreen::class)
        ->data($plugin, 'overview', 'daily', (string) $this->editor->id, [], AreaPeriod::LAST_90_DAYS);

    expect(collect($chart['series'])->firstWhere('dashed', true)['label'] ?? null)->toBe('The 90 days before');
});

it('accepts empty true on a figures block and refuses a bad empty', function (): void {
    $area = PluginFixtures::manifest('placard')['contributes']['area'];
    $area['pages'][0]['blocks'][0]['empty'] = true;

    expect(app(ContributionsValidator::class)->errors(
        [...PluginFixtures::manifest('placard')['contributes'], 'area' => $area],
        '1.0.0',
        ['jobs'],
    ))->toBe([]);

    $area['pages'][0]['blocks'][0]['empty'] = false;

    expect(app(ContributionsValidator::class)->errors(
        [...PluginFixtures::manifest('placard')['contributes'], 'area' => $area],
        '1.0.0',
        ['jobs'],
    ))->toContain('A figures block’s empty must be true, or text of 1 to 200 characters.');
});

it('compares the last 7 and the last 90 days with the same number of days just before them', function (): void {
    $now = new DateTimeImmutable('2026-10-18 15:00', new DateTimeZone('UTC'));
    $week = AreaPeriods::of(AreaPeriod::LAST_7_DAYS, 'UTC', $now);
    $quarter = AreaPeriods::of(AreaPeriod::LAST_90_DAYS, 'UTC', $now);

    expect([$week->start, $week->end, $week->compareStart, $week->compareEnd])->toBe(['2026-10-12', '2026-10-18', '2026-10-05', '2026-10-11'])
        ->and([$quarter->start, $quarter->end, $quarter->compareStart, $quarter->compareEnd])->toBe(['2026-07-21', '2026-10-18', '2026-04-22', '2026-07-20']);
});

it('gives a table beside figures the chosen period, in the query and the context', function (): void {
    $area = PluginFixtures::manifest('placard')['contributes']['area'];
    $figures = $area['pages'][0]['blocks'][0];
    $table = $area['pages'][1]['blocks'][0];
    $area['pages'][] = ['id' => 'mixed', 'label' => 'Mixed', 'blocks' => [$figures, $table]];
    $plugin = new AreaPlugin('tests/placard', 'placard', 'Placard', DeclaredArea::from($area), new PlacardArea);

    app(PluginAreaScreen::class)->data($plugin, 'mixed', 'ads', (string) $this->editor->id, [], AreaPeriod::LAST_7_DAYS);

    $rows = collect(PlacardArea::$calls)->firstWhere(0, 'rows');

    expect($rows[1][1]->period?->id)->toBe(AreaPeriod::LAST_7_DAYS)
        ->and($rows[1][2]->period?->id)->toBe(AreaPeriod::LAST_7_DAYS);
});

it('gives figures of now no period, no change and no period menu, unless something else on the page follows one (issue 1156)', function (): void {
    $area = PluginFixtures::manifest('placard')['contributes']['area'];
    $figures = [...$area['pages'][0]['blocks'][0], 'period' => false];
    $chart = $area['pages'][0]['blocks'][1];
    $area['pages'][] = ['id' => 'now', 'label' => 'Now', 'blocks' => [$figures]];
    $area['pages'][] = ['id' => 'both', 'label' => 'Both', 'blocks' => [$figures, $chart]];
    $plugin = new AreaPlugin('tests/placard', 'placard', 'Placard', DeclaredArea::from($area), new PlacardArea);
    $screen = app(PluginAreaScreen::class);
    $person = (string) $this->editor->id;
    $periods = [];
    PlacardArea::$on['figures'] = function (string $page, string $block, AreaContext $context) use (&$periods): array {
        $periods[] = $context->period;

        return ['impressions' => Figure::number(12, 0.25)];
    };

    $data = $screen->data($plugin, 'now', $figures['id'], $person, [], AreaPeriod::LAST_7_DAYS);
    $screen->data($plugin, 'both', $figures['id'], $person, [], AreaPeriod::LAST_7_DAYS);

    expect($periods)->toBe([null, null])
        ->and($data['items'][0]['value'])->toBe(12)
        ->and($data['items'][0]['change'])->toBeNull()
        ->and($screen->period($plugin, 'now', $person))->toBeNull()
        ->and($screen->period($plugin, 'both', $person))->not->toBeNull();
});

it('accepts a figures block’s period as true or false, and nothing else', function (mixed $period, array $errors): void {
    $contributes = PluginFixtures::manifest('placard')['contributes'];
    $contributes['area']['pages'][0]['blocks'][0]['period'] = $period;

    expect(app(ContributionsValidator::class)->errors($contributes, '1.0.0', ['jobs']))->toBe($errors);
})->with([
    [false, []],
    [true, []],
    ['none', ['A figures block’s period must be true or false.']],
]);
