<?php

/**
 * An action a row runs for one of several things, and the cells for a moment
 * and for code, in a table of a plugin's area (issue 1788).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\Queries\PluginAreaScreen;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Teme\Contracts\Admin\Row;
use Tests\Fixtures\Plugins\Mapper\MapperArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/mapper/src/*.php') ?: [] as $file) {
    require_once $file;
}

beforeEach(function (): void {
    $this->freezeSecond();
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    MapperArea::reset();
    Queue::fake();
    $this->editor = User::factory()->create()->assignRole('editor');
    PluginFixtures::use('mapper');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/mapper', '1.0.0', ['jobs'], [], [], null));
    app(PluginLoader::class)->load();

    $this->row = fn (): array => app(PluginAreaScreen::class)->data(app(PluginAreas::class)->find('mapper'), 'map', 'broken', (string) $this->editor->id)['rows'][0];
    $this->run = fn (array $sent) => $this->actingAs($this->editor)->from(route('plugins.area.show', ['mapper', 'map']))
        ->post(route('plugins.area.action', ['code' => 'mapper', 'action' => 'translate']), ['record' => '1', 'kind' => 'link', ...$sent]);
});

afterEach(function (): void {
    MapperArea::reset();
    PluginFixtures::forget();
});

it('gives the page a moment in seconds, code as it is, and each action’s choices', function (): void {
    expect(($this->row)())->toMatchArray([
        'cells' => [
            'from' => ['kind' => 'text', 'value' => 'A week in Enugu'],
            'seen' => ['kind' => 'time', 'value' => now()->subHours(3)->getTimestamp()],
            'to' => ['kind' => 'code', 'value' => '/old-market/'],
        ],
        'choices' => ['translate' => [['value' => 'yo', 'label' => 'Yoruba'], ['value' => 'ha', 'label' => 'Hausa']]],
    ]);
});

it('tells the job what was chosen, and runs the action for two choices at once', function (): void {
    ($this->run)(['choice' => 'yo'])->assertInertiaFlash('toast.type', 'success');
    ($this->run)(['choice' => 'ha'])->assertInertiaFlash('toast.type', 'success');
    ($this->run)(['choice' => 'yo']);

    expect(TrackedJob::query()->orderBy('created_at')->orderBy('id')->pluck('payload')->all())->toEqualCanonicalizing([
        ['action' => 'translate', 'record' => '1', 'choice' => 'yo'],
        ['action' => 'translate', 'record' => '1', 'choice' => 'ha'],
    ])->and(($this->row)()['queued'])->toBe(['translate']);
});

it('refuses a choice the row doesn’t give now, and none where it gives some, queuing nothing', function (array $sent, array $choices): void {
    MapperArea::$choices = $choices;

    ($this->run)($sent)->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'That action isn’t available for this row.']);

    expect(TrackedJob::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'one it never gave' => [['choice' => 'fr'], ['translate' => ['yo' => 'Yoruba']]],
    'none' => [[], ['translate' => ['yo' => 'Yoruba']]],
    'nothing left to choose' => [['choice' => 'yo'], ['translate' => []]],
    'an action without choices' => [['choice' => 'yo'], []],
]);

it('runs an action the row gives no choices as it always did', function (): void {
    MapperArea::$choices = [];

    ($this->run)([])->assertInertiaFlash('toast.type', 'success');

    expect(TrackedJob::query()->sole()->payload)->toBe(['action' => 'translate', 'record' => '1']);
});

it('refuses more than ten choices of one action', function (): void {
    expect(fn () => new Row('1', [], [], ['translate' => array_combine(range(1, 11), array_map(strval(...), range(1, 11)))]))->toThrow(InvalidArgumentException::class);
});
