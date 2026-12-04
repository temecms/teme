<?php

/**
 * All time, a custom range and the Compare switch on a plugin's statistics
 * (issue 891), through the screen a person opens.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginAreaScreen;
use App\Domain\Preferences\Operations\Input\UpdatePreferencesInput;
use App\Domain\Preferences\Operations\UpdatePreferences;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\AreaPeriod;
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
    $this->other = User::factory()->create()->assignRole('editor');

    PluginFixtures::use('tally', 'placard');

    foreach (['tests/tally', 'tests/placard'] as $name) {
        $manifest = app(PluginRegistry::class)->find($name)?->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput($name, $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    }

    app(PluginLoader::class)->load();
    $this->tally = fn (): mixed => app(PluginAreas::class)->find('tally');
});

afterEach(function (): void {
    TallyArea::reset();
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('offers All time from the day the plugin’s data begins, never compared', function (): void {
    $this->actingAs($this->editor)
        ->get(route('plugins.area.show', ['code' => 'tally', 'period' => AreaPeriod::ALL_TIME]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.id', AreaPeriod::ALL_TIME)
            ->where('period.groups.2.options.0.id', AreaPeriod::ALL_TIME)
            ->where('period.groups.2.options.0.key', 'A')
            ->where('period.compare', null)
            ->where('period.unit', AreaPeriod::UNIT_MONTH)
            ->loadDeferredProps('block_totals', fn (Assert $reload) => $reload
                ->where('block_totals.items.0.value', 127)
                ->where('block_totals.items.0.change', null)));

    $context = collect(TallyArea::$calls)->firstWhere(0, 'figures')[1][2];

    expect($context)->toBeInstanceOf(AreaContext::class)
        ->and($context->period?->start)->toBe('2025-06-01')
        ->and($context->period?->compares)->toBeFalse();
});

it('offers no All time when the plugin says nothing of its first day', function (?string $earliest): void {
    TallyArea::$earliest = $earliest;

    $this->actingAs($this->editor)
        ->get(route('plugins.area.show', ['code' => 'tally', 'period' => AreaPeriod::ALL_TIME]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.id', AreaPeriod::LAST_30_DAYS)
            ->where('period.groups.2.options', [['id' => AreaPeriod::CUSTOM, 'label' => 'Custom range…', 'key' => 'R']]));
})->with([
    'null' => [null],
    'not a date' => ['last spring'],
]);

it('keeps a plugin built before these periods as it was: no All time, and its changes and dashed lines kept', function (): void {
    $this->actingAs($this->editor)
        ->get(route('plugins.area.show', ['code' => 'placard', 'period' => AreaPeriod::ALL_TIME]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.id', AreaPeriod::LAST_30_DAYS)
            ->where('period.compares', true)
            ->where('period.unit', AreaPeriod::UNIT_DAY)
            ->where('period.options.0.label', 'Today')
            ->where('period.groups.2.options.0.id', AreaPeriod::CUSTOM)
            ->has('period.compare')
            ->loadDeferredProps('block_totals', fn (Assert $reload) => $reload->where('block_totals.items.0.change', 0.12)));
});

it('draws a custom range and hands the plugin its dates and their unit', function (): void {
    $this->actingAs($this->editor)
        ->get(route('plugins.area.show', ['code' => 'tally', 'period' => AreaPeriod::CUSTOM, 'from' => '2026-01-01', 'to' => '2026-06-30']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.id', AreaPeriod::CUSTOM)
            ->where('period.label', 'Custom range')
            ->where('period.from', '2026-01-01')
            ->where('period.to', '2026-06-30')
            ->where('period.unit', AreaPeriod::UNIT_WEEK)
            ->loadDeferredProps('block_daily', fn (Assert $reload) => $reload->where('block_daily.series.1.dashed', true)));

    $context = collect(TallyArea::$calls)->firstWhere(0, 'chart')[1][2];

    expect([$context->period?->start, $context->period?->end, $context->period?->unit])->toBe(['2026-01-01', '2026-06-30', AreaPeriod::UNIT_WEEK]);
});

it('refuses a custom range over two years, or one that starts after it ends, and keeps the period the person had', function (array $range, string $sentence): void {
    $this->actingAs($this->editor)
        ->from(route('plugins.area.show', ['code' => 'tally', 'period' => AreaPeriod::LAST_7_DAYS]))
        ->get(route('plugins.area.show', ['code' => 'tally', 'period' => AreaPeriod::CUSTOM, ...$range]))
        ->assertRedirect(route('plugins.area.show', ['code' => 'tally', 'period' => AreaPeriod::LAST_7_DAYS]))
        ->assertSessionHasErrors(['period' => $sentence]);

    expect(TallyArea::$calls)->toBe([]);
})->with([
    'over two years' => [['from' => '2023-01-01', 'to' => '2025-06-30'], 'Choose a range of two years or less.'],
    'start after end' => [['from' => '2026-06-30', 'to' => '2026-01-01'], 'Choose a start date on or before the end date.'],
]);

it('sends a refused custom range opened with no referrer to the same page without the range, with the sentence', function (): void {
    $this->actingAs($this->editor)
        ->get(route('plugins.area.show', ['code' => 'tally', 'period' => AreaPeriod::CUSTOM, 'from' => '2026-06-30', 'to' => '2026-01-01']))
        ->assertRedirect(route('plugins.area.show', ['code' => 'tally']))
        ->assertSessionHasErrors(['period' => 'Choose a start date on or before the end date.']);

    expect(TallyArea::$calls)->toBe([]);
});

it('strips each change and the dashed series when the person compares nothing, whatever the plugin returns', function (): void {
    app(UpdatePreferences::class)->execute(new UpdatePreferencesInput([PluginAreaScreen::COMPARE => false], (string) $this->editor->id));

    $this->actingAs($this->editor)
        ->get(route('plugins.area.show', ['code' => 'tally', 'period' => AreaPeriod::LAST_7_DAYS]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.compares', false)
            ->where('period.compare', null)
            ->loadDeferredProps('block_totals', fn (Assert $reload) => $reload
                ->where('block_totals.items.0.change', null)
                ->where('block_totals.items.1.change', null)
                ->where('block_totals.items.0.before', null))
            ->loadDeferredProps('block_daily', fn (Assert $reload) => $reload
                ->has('block_daily.series', 1)
                ->where('block_daily.series.0.dashed', false)));

    $context = collect(TallyArea::$calls)->firstWhere(0, 'figures')[1][2];

    expect($context->period?->compares)->toBeFalse()
        ->and($context->period?->compareStart)->not->toBe('');
});

it('keeps the Compare switch per person, written by a background save, and keeps it across a reload', function (): void {
    $this->actingAs($this->editor)
        ->patchJson(route('preferences.update'), ['preferences' => [PluginAreaScreen::COMPARE => false]])
        ->assertNoContent();

    $this->actingAs($this->editor)
        ->get(route('plugins.area.show', ['code' => 'tally']))
        ->assertInertia(fn (Assert $page) => $page->where('period.compares', false));

    $this->actingAs($this->other)
        ->get(route('plugins.area.show', ['code' => 'tally']))
        ->assertInertia(fn (Assert $page) => $page->where('period.compares', true));

    expect($this->editor->refresh()->preferences)->toBe([PluginAreaScreen::COMPARE => false])
        ->and($this->other->refresh()->preferences ?? [])->toBe([]);
});

it('changes no one’s Compare switch when the person may not change preferences', function (): void {
    $this->editor->forceFill(['suspended_at' => now()])->save();

    expect(fn () => app(UpdatePreferences::class)->execute(new UpdatePreferencesInput([PluginAreaScreen::COMPARE => false], (string) $this->editor->id)))
        ->toThrow(AuthorizationException::class);

    expect($this->editor->refresh()->preferences ?? [])->toBe([]);
});
