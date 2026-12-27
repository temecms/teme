<?php

/**
 * A plugin's own buttons on one record's page: the actions its kind names,
 * offered and checked as a table row's are.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Teme\Contracts\Admin\Row;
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
    PlacardArea::$rowsById = true;
    Queue::fake();
    $this->editor = User::factory()->create()->assignRole('editor');

    // The ad's page offers both actions, and no table row does.
    $manifest = PluginFixtures::manifest('placard');
    $manifest['contributes']['area']['records'][0]['actions'] = ['check-code', 'reset-stats'];
    $manifest['contributes']['area']['pages'][1]['blocks'][0]['rowActions'] = ['edit', 'delete'];
    PluginFixtures::use(PluginFixtures::copy('placard', $manifest));
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', '1.0.0', $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();

    DB::table('placard_ads')->insert(['name' => 'Summer sale', 'status' => 'active', 'impressions' => 40, 'data' => '{"location":"between_items"}', 'created_at' => now(), 'updated_at' => now()]);
    $this->id = (string) DB::table('placard_ads')->value('id');
    $this->page = fn () => $this->actingAs($this->editor)->get(route('plugins.area.edit', ['placard', 'ad', $this->id]));
    $this->run = fn (string $action, array $sent = []) => $this->actingAs($this->editor)->from(route('plugins.area.edit', ['placard', 'ad', $this->id]))
        ->post(route('plugins.area.action', ['placard', $action]), ['record' => $this->id, 'kind' => 'ad', ...$sent]);
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('gives the record’s page the buttons its kind names, with their dialogs', function (): void {
    ($this->page)()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('actions', 2)
        ->where('actions.0.id', 'check-code')
        ->where('actions.0.confirm', null)
        ->where('actions.0.choices', null)
        ->where('actions.1.confirm.button', 'Reset statistics'));
});

it('gives none for a record not yet saved', function (): void {
    $this->actingAs($this->editor)->get(route('plugins.area.new', ['placard', 'ad']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('actions', []));
});

it('leaves out what the record can’t do now, and refuses it when it is sent anyway', function (): void {
    DB::table('placard_ads')->update(['status' => 'paused']);

    ($this->page)()->assertInertia(fn (Assert $page) => $page->has('actions', 1)->where('actions.0.id', 'reset-stats'));
    ($this->run)('check-code')->assertInertiaFlash('toast.type', 'error');

    expect(TrackedJob::query()->count())->toBe(0);
});

it('queues the job for this record as the person who pressed', function (): void {
    ($this->run)('check-code')
        ->assertRedirect(route('plugins.area.edit', ['placard', 'ad', $this->id]))
        ->assertInertiaFlash('toast.message', 'Check queued for “Summer sale”. Its status updates when Placard has finished.');

    expect(TrackedJob::query()->sole()->payload)->toBe(['action' => 'check-code', 'record' => $this->id]);
});

it('gives a button the choices the record gives it, and takes only those', function (): void {
    PlacardArea::$on['row'] = fn (string $record, string $id): Row => new Row($id, [], [], ['check-code' => ['yo' => 'Yoruba']]);

    ($this->page)()->assertInertia(fn (Assert $page) => $page->where('actions.0.choices', [['value' => 'yo', 'label' => 'Yoruba']]));
    ($this->run)('check-code', ['choice' => 'fr'])->assertInertiaFlash('toast.type', 'error');
    ($this->run)('check-code', ['choice' => 'yo'])->assertInertiaFlash('toast.type', 'success');

    expect(TrackedJob::query()->sole()->payload)->toEqual(['action' => 'check-code', 'record' => $this->id, 'choice' => 'yo']);
});

it('refuses a manifest whose record names what isn’t an action for rows', function (mixed $actions): void {
    $manifest = PluginFixtures::manifest('placard');
    $manifest['contributes']['area']['records'][0]['actions'] = $actions;
    PluginFixtures::use(PluginFixtures::copy('placard', $manifest));

    expect(app(PluginRegistry::class)->find('tests/placard')?->problems)
        ->toContain('A record’s actions must name 1 or 2 declared actions marked for rows.');
})->with([
    'not marked for rows' => [['prune-now']],
    'built in' => [['delete']],
    'none' => [[]],
    'not a list' => ['check-code'],
]);
