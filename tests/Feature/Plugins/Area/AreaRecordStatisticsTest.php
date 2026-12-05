<?php

/**
 * A record's own statistics on its Statistics tab (issue 892): the socket,
 * the declaration, and the reads under the area's guard and budgets.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\AreaValidator;
use App\Domain\Plugins\Area\DeclaredArea;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Doors\PluginRedirects;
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
use Teme\Contracts\Admin\AreaPeriod;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Content\WriteRefused;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Tally\TallyArea;

uses(RefreshDatabase::class);

foreach ([...glob(dirname(__DIR__, 3).'/Fixtures/plugins/placard/src/*.php') ?: [], ...glob(dirname(__DIR__, 3).'/Fixtures/plugins/tally/src/*.php') ?: []] as $file) {
    require_once $file;
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    TallyArea::reset();
    PlacardArea::reset();
    $this->editor = User::factory()->create()->assignRole('editor');

    $this->faults = new class implements ListenerFaults
    {
        /** @var list<Throwable> */
        public array $seen = [];

        public function record(string $owner, string $id, string $hook, Throwable $failure): void
        {
            $this->seen[] = $failure;
        }
    };
    app()->instance(ListenerFaults::class, $this->faults);

    $this->clock = new class implements ColumnClock
    {
        public int $now = 0;

        /** @var list<int> */
        public array $steps = [];

        public function nanoseconds(): int
        {
            if ($this->steps !== []) {
                $this->now += array_shift($this->steps);
            }

            return $this->now;
        }
    };
    app()->instance(ColumnClock::class, $this->clock);

    PluginFixtures::use('tally', 'placard');

    foreach (['tests/tally', 'tests/placard'] as $name) {
        $manifest = app(PluginRegistry::class)->find($name)?->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput($name, $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    }

    app(PluginLoader::class)->load();

    $this->link = fn (User $person, string $id, array $query = []) => $this->actingAs($person)
        ->get(route('plugins.area.edit', ['code' => 'tally', 'record' => 'link', 'id' => $id, ...$query]));
});

afterEach(function (): void {
    TallyArea::reset();
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('draws a record’s own figures and chart, for that record and never another', function (): void {
    ($this->link)($this->editor, '2', ['period' => AreaPeriod::LAST_7_DAYS, 'tab' => 'statistics'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('plugins/record')
            ->where('tab', 'statistics')
            ->where('statistics.0.type', 'figures')
            ->where('statistics.0.items.0.label', 'Visits')
            ->where('statistics.1.type', 'chart')
            ->where('period.id', AreaPeriod::LAST_7_DAYS)
            ->missing('block_link-totals')
            ->loadDeferredProps('block_link-totals', fn (Assert $reload) => $reload
                ->where('block_link-totals.items.0.value', 7)
                ->where('block_link-totals.items.0.change', 0.5))
            ->loadDeferredProps('block_link-daily', fn (Assert $reload) => $reload
                ->where('block_link-daily.series.0.values', [7, 8])
                ->where('block_link-daily.series.1.dashed', true)));

    $asked = collect(TallyArea::$calls)->filter(fn (array $call): bool => in_array($call[0], ['recordFigures', 'recordChart'], true));

    expect($asked)->toHaveCount(2)
        ->and($asked->every(fn (array $call): bool => $call[1][0] === 'link' && $call[1][1] === '2'))->toBeTrue()
        ->and($asked->first()[1][3]->period?->id)->toBe(AreaPeriod::LAST_7_DAYS);
});

it('asks the plugin for nothing while the record opens on Details, and for its figures once Statistics opens', function (): void {
    $details = ($this->link)($this->editor, '1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'details')
            ->where('statistics.0.type', 'figures')
            ->missing('block_link-totals')
            ->missing('block_link-daily'));

    expect(collect(TallyArea::$calls)->pluck(0)->intersect(['recordFigures', 'recordChart'])->all())->toBe([]);

    // The tab asks for the blocks with a partial reload on the same address.
    $this->actingAs($this->editor)
        ->get(route('plugins.area.edit', ['code' => 'tally', 'record' => 'link', 'id' => '1']), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $details->viewData('page')['version'],
            'X-Inertia-Partial-Component' => 'plugins/record',
            'X-Inertia-Partial-Data' => 'block_link-totals,block_link-daily',
        ])
        ->assertOk()
        ->assertJsonPath('props.block_link-totals.items.0.label', 'Visits');

    expect(collect(TallyArea::$calls)->pluck(0)->intersect(['recordFigures', 'recordChart'])->values()->all())->toBe(['recordFigures', 'recordChart']);
});

it('opens the Statistics tab from the address', function (): void {
    ($this->link)($this->editor, '1', ['tab' => 'statistics'])
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'statistics'));
});

it('draws no tabs for a kind without statistics, and no Statistics tab on a record not yet saved', function (): void {
    TallyArea::$on['values'] = fn (): array => ['title' => 'A note'];

    $this->actingAs($this->editor)
        ->get(route('plugins.area.edit', ['code' => 'tally', 'record' => 'note', 'id' => '1']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('statistics', null)->where('period', null));

    $this->actingAs($this->editor)
        ->get(route('plugins.area.new', ['code' => 'tally', 'record' => 'link']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('statistics', null)->where('period', null));

    expect(collect(TallyArea::$calls)->pluck(0)->intersect(['recordFigures', 'recordChart', 'earliest'])->all())->toBe([]);
});

it('shows one line in place of a block whose read fails or runs slow, and the form still draws', function (): void {
    TallyArea::$on['recordFigures'] = fn (): array => throw new RuntimeException('The counts are locked.');
    TallyArea::$on['recordChart'] = function (): Chart {
        $this->clock->steps = [300_000_000];

        return new Chart(['2026-11-01'], ['visits' => [1]]);
    };

    ($this->link)($this->editor, '1', ['tab' => 'statistics'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('values.name', 'Spring launch')
            ->loadDeferredProps('block_link-totals', fn (Assert $reload) => $reload->where('block_link-totals.failed', 'This part of Tally couldn’t be shown this time.'))
            ->loadDeferredProps('block_link-daily', fn (Assert $reload) => $reload->where('block_link-daily.failed', 'This part of Tally couldn’t be shown this time.')));

    expect($this->faults->seen)->toHaveCount(2);
});

it('refuses a record statistics read that writes, and keeps nothing it wrote', function (): void {
    TallyArea::$on['recordFigures'] = function (): array {
        (new PluginRedirects('tally'))->add('/old', '/new');

        return [];
    };
    $before = DB::table('redirects')->count();
    $plugin = app(PluginAreas::class)->find('tally');

    $read = app(PluginAreaScreen::class)->recordData($plugin, 'link', '1', 'link-totals', (string) $this->editor->id);

    expect($read['failed'] ?? null)->toBe('This part of Tally couldn’t be shown this time.')
        ->and($this->faults->seen[0])->toBeInstanceOf(WriteRefused::class)
        ->and(DB::table('redirects')->count())->toBe($before);
});

it('reads nothing for a person without the area’s permission', function (): void {
    $author = User::factory()->create()->assignRole('author');

    ($this->link)($author, '1', ['tab' => 'statistics'])->assertForbidden();

    expect(TallyArea::$calls)->toBe([]);
});

it('shows the line when a plugin declares record statistics without the interface', function (): void {
    $plugin = app(PluginAreas::class)->find('placard');
    $area = PluginFixtures::manifest('placard')['contributes']['area'];
    $area['records'][0]['statistics'] = ['blocks' => [['type' => 'figures', 'id' => 'ad-totals', 'items' => [['id' => 'impressions', 'label' => 'Impressions', 'format' => 'number']]]]];
    $declared = new AreaPlugin('tests/placard', 'placard', 'Placard', DeclaredArea::from($area), $plugin?->data);

    $read = app(PluginAreaScreen::class)->recordData($declared, 'ad', '1', 'ad-totals', (string) $this->editor->id);

    expect($read['failed'] ?? null)->toBe('This part of Placard couldn’t be shown this time.');
});

it('checks a record’s statistics in plain sentences', function (mixed $statistics, string $sentence): void {
    expect(app(AreaValidator::class)->recordStatisticsErrors($statistics))->toContain($sentence);
})->with([
    'a figures block with no items' => [['blocks' => [['type' => 'figures', 'id' => 'totals', 'items' => []]]], 'A figures block holds 1 to 8 figures.'],
    'two blocks with one id' => [['blocks' => [
        ['type' => 'figures', 'id' => 'totals', 'items' => [['id' => 'visits', 'label' => 'Visits', 'format' => 'number']]],
        ['type' => 'chart', 'id' => 'totals', 'label' => 'Visits', 'kind' => 'line', 'series' => [['id' => 'visits', 'label' => 'Visits']]],
    ]], 'Two blocks of a record’s statistics can’t share the id totals.'],
    'two figures blocks' => [['blocks' => [
        ['type' => 'figures', 'id' => 'totals', 'items' => [['id' => 'visits', 'label' => 'Visits', 'format' => 'number']]],
        ['type' => 'figures', 'id' => 'more', 'items' => [['id' => 'visits', 'label' => 'Visits', 'format' => 'number']]],
    ]], 'A record’s statistics hold at most one figures block and one chart.'],
    'three blocks' => [['blocks' => [
        ['type' => 'figures', 'id' => 'totals', 'items' => [['id' => 'visits', 'label' => 'Visits', 'format' => 'number']]],
        ['type' => 'chart', 'id' => 'daily', 'label' => 'Visits', 'kind' => 'line', 'series' => [['id' => 'visits', 'label' => 'Visits']]],
        ['type' => 'chart', 'id' => 'weekly', 'label' => 'Visits', 'kind' => 'line', 'series' => [['id' => 'visits', 'label' => 'Visits']]],
    ]], 'A record’s statistics hold at most one figures block and one chart.'],
    'a table' => [['blocks' => [['type' => 'table', 'id' => 'rows']]], 'A block of a record’s statistics must be figures or a chart.'],
    'no blocks' => [['blocks' => []], 'A record’s statistics need one figures block, one chart, or one of each.'],
]);

it('accepts the record statistics Tally declares', function (): void {
    $contributes = PluginFixtures::manifest('tally')['contributes'];

    expect(app(ContributionsValidator::class)->errors($contributes, '1.0.0', []))->toBe([]);
});
