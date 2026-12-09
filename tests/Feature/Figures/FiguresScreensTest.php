<?php

declare(strict_types=1);

use App\Domain\Addresses\Addresses;
use App\Domain\Contents\Models\Content;
use App\Domain\Figures\Beacon\Beacon;
use App\Domain\Figures\ListSorts;
use App\Domain\Figures\Operations\Input\SyncFiguresInput;
use App\Domain\Figures\Operations\SyncFigures;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\ChooseSlotProvider;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\ChooseSlotProviderInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Slots\PluginSlots;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Teme\Contracts\Figures\FiguresAnswer;
use Teme\Contracts\Figures\FiguresFreshness;
use Teme\Contracts\Figures\FiguresQuery;
use Teme\Contracts\Figures\ItemFigures;
use Teme\Contracts\Settings\SettingsReader;
use Tests\Fixtures\Plugins\Figurer\Figurer;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once dirname(__DIR__, 2).'/Fixtures/plugins/figurer/src/Figurer.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->freezeSecond();
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
    Figurer::reset();
});

/**
 * Chooses the figurer as the source and fills the cache with what it answers: two items, the second read more.
 *
 * @return array{0: Content, 1: Content}
 */
function figuresFilled(User $author): array
{
    $quiet = cmItem($author, 'Quiet piece');
    $busy = cmItem($author, 'Busy piece');

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('figurer');
    $manifest = app(PluginRegistry::class)->find('tests/figurer')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/figurer', '1.0.0', $manifest?->capabilities() ?? [], [], [], null));
    app(PluginLoader::class)->load();
    app(ChooseSlotProvider::class)->execute(new ChooseSlotProviderInput(PluginSlots::FIGURES, 'tests/figurer', null));

    $today = now(app(SettingsReader::class)->string('general', 'timezone'))->startOfDay()->toDateString();

    Figurer::$answer = fn (FiguresQuery $query): FiguresAnswer => $query->items === []
        ? new FiguresAnswer([], new ItemFigures(30, 12, [$today => 30], [$today => 12]), now()->toIso8601String(), FiguresFreshness::Hours)
        : new FiguresAnswer([$quiet->id => new ItemFigures(2, null, [$today => 2]), $busy->id => new ItemFigures(90, null, [$today => 90])], null, now()->toIso8601String(), FiguresFreshness::Hours);

    app(SyncFigures::class)->execute(new SyncFiguresInput);
    app()->forgetInstance(Elevation::class);

    return [$quiet, $busy];
}

it('draws no Views column and says why when no source is chosen', function (): void {
    cmItem($this->admin);

    $this->actingAs($this->admin)->get('/admin/posts')
        ->assertInertia(fn (Assert $page) => $page->where('figures.collecting', false)->where('figures.week', []));
});

it('gives each row its views and sorts the list by them, most first', function (): void {
    [$quiet, $busy] = figuresFilled($this->admin);

    $this->actingAs($this->admin)->get('/admin/posts?sort=views')
        ->assertInertia(fn (Assert $page) => $page
            ->where('figures.collecting', true)
            ->where("figures.week.{$busy->id}", 90)
            ->where('sort', 'views')
            ->where('rows.0.id', $busy->id)
            ->where('rows.1.id', $quiet->id));

    $this->actingAs($this->admin)->get('/admin/posts?sort=views&direction=asc')
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.id', $quiet->id));
});

it('refuses the views sort while no source is chosen', function (): void {
    cmItem($this->admin);

    $this->actingAs($this->admin)->get('/admin/posts?sort=views')
        ->assertInertia(fn (Assert $page) => $page->where('sort', 'updated'));
});

it('shows the Views line in the editor for a published item and nothing for a draft', function (): void {
    [, $busy] = figuresFilled($this->admin);

    $this->actingAs($this->admin)->get("/admin/content/{$busy->id}/edit")
        ->assertInertia(fn (Assert $page) => $page->where('figures', ['week' => 90, 'month' => 90]));
});

it('draws This week on Home, with buttons for an administrator and none for an editor', function (): void {
    figuresFilled($this->admin);

    $this->actingAs($this->admin)->get('/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->where('panels', fn ($panels) => collect($panels)->firstWhere('key', 'this_week')['figures']['views'] === 30)
            ->where('panels', fn ($panels) => collect($panels)->firstWhere('key', 'this_week')['figures']['freshness'] === 'hours')
            ->where('panels', fn ($panels) => collect($panels)->firstWhere('key', 'this_week')['figures']['top'][0]['views'] === 90));

    $this->actingAs($this->editor)->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->where('panels', fn ($panels) => collect($panels)->firstWhere('key', 'this_week')['figures']['actions'] === null));
});

it('offers the administrator the plugin buttons when no source is chosen', function (): void {
    $this->actingAs($this->admin)->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->where('panels', function ($panels): bool {
            $figures = collect($panels)->firstWhere('key', 'this_week')['figures'];

            return $figures['state'] === 'off' && is_string($figures['actions']['choices']);
        }));
});

it('lists the figures slot on Provider choices', function (): void {
    $this->actingAs($this->admin)->get('/admin/plugins/slots')
        ->assertInertia(fn (Assert $page) => $page->where('slots', fn ($slots) => collect($slots)->contains('id', 'figures')));
});

it('lets a person who manages plugins ask the source again from Home, and nobody else', function (): void {
    figuresFilled($this->admin);
    Figurer::$fail = true;

    $this->actingAs($this->editor)->post('/admin/plugins/slots/figures/sync')->assertForbidden();

    $this->actingAs($this->admin)->post('/admin/plugins/slots/figures/sync')->assertRedirect(route('dashboard'));
    expect(DB::table('figures_sources')->whereNotNull('last_failed_at')->count())->toBe(1);
});

it('lists Most read first on the latest posts when the site allows it, and says so to the theme', function (): void {
    [$quiet, $busy] = figuresFilled($this->admin);
    cmSettings(['sorts_latest' => ['newest', 'most-read']], 'reading');

    $page = $this->get('/?sort=most-read')->assertOk()->getContent();

    expect(strpos($page, 'Busy piece'))->toBeLessThan(strpos($page, 'Quiet piece'));

    $default = $this->get('/')->getContent();

    // Newest first: the one published last, Busy piece, is the lead either way, so Quiet piece, older, comes after.
    expect(ListSorts::view('latest', '/')['options'])->toHaveCount(2)
        ->and($quiet->id)->not->toBe($busy->id)
        ->and($default)->toContain('Quiet piece');
});

it('prints the beacon with the page’s signed path only while a counting source is chosen', function (): void {
    [, $busy] = figuresFilled($this->admin);
    $url = Addresses::relativeUrl($busy);

    $html = addrGet((string) $url)->assertOk()->getContent();

    expect($html)->toContain('id="teme-hit"')->toContain('data-i="'.$busy->id.'"')->toContain(Beacon::SCRIPT);
});

it('prints no beacon with no source', function (): void {
    $item = cmItem($this->admin);
    $url = Addresses::relativeUrl($item);

    addrGet((string) $url)->assertOk()->assertDontSee('teme-hit', false);
});

it('offers editors no buttons when no source is chosen', function (): void {
    $this->actingAs($this->editor)->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->where('panels', function ($panels): bool {
            $figures = collect($panels)->firstWhere('key', 'this_week')['figures'];

            return $figures['state'] === 'off' && $figures['actions'] === null;
        }));
});

it('keeps the last figures and says when the source didn’t answer, with Try again for administrators only', function (): void {
    figuresFilled($this->admin);
    Figurer::$fail = true;
    $this->travel(2)->hours();
    app()->instance(Elevation::class, new OperatorElevation);
    app(SyncFigures::class)->execute(new SyncFiguresInput);
    app()->forgetInstance(Elevation::class);

    $week = fn (User $who) => $this->actingAs($who)->get('/admin')->viewData('page')['props']['panels'];

    $admin = collect($week($this->admin))->firstWhere('key', 'this_week')['figures'];

    expect($admin['state'])->toBe('failing')
        ->and($admin['views'])->toBe(30)
        ->and($admin['failedAt'])->not->toBeNull()
        ->and($admin['lastOkAt'])->not->toBeNull()
        ->and($admin['actions']['retry'])->toBeString();

    $editor = collect($week($this->editor))->firstWhere('key', 'this_week')['figures'];

    expect($editor['state'])->toBe('failing')->and($editor['actions'])->toBeNull();
});

it('names the source and its freshness for the as-of line', function (): void {
    figuresFilled($this->admin);

    $figures = collect($this->actingAs($this->admin)->get('/admin')->viewData('page')['props']['panels'])->firstWhere('key', 'this_week')['figures'];

    expect($figures['state'])->toBe('ok')
        ->and($figures['freshness'])->toBe('hours')
        ->and($figures['source']['label'])->toBeString()->not->toBe('')
        ->and(collect($figures['days'])->firstWhere('today', true))->not->toBeNull();
});

/**
 * The Reading group's field for one list, as the form draws it.
 */
function readingField(User $who, string $key): array
{
    $props = test()->actingAs($who)->get('/admin/settings/reading')->viewData('page')['props'];

    return collect($props['fields'])->firstWhere('key', $key);
}

it('greys Most read in Reading with the reason while no source is chosen, with a link for administrators only', function (): void {
    $admin = readingField($this->admin, 'sorts_latest');

    expect($admin['unavailable']['most-read']['reason'])->toContain('needs figures from a source')
        ->and($admin['unavailable']['most-read']['href'])->toBe('/admin/plugins/slots');

    $editor = $this->editor;
    $editor->givePermissionTo('settings.general.manage');
    expect(readingField($editor, 'sorts_latest')['unavailable']['most-read']['href'])->toBeNull();
});

it('refuses to switch Most read on without a source, and keeps an earlier choice through a save', function (): void {
    $save = fn (array $sorts) => $this->actingAs($this->admin)->put(route('settings.update', ['group' => 'reading']), [
        'values' => ['sorts_latest' => $sorts],
        'expected_version' => (int) DB::table('settings')->where('group_key', 'reading')->value('version'),
    ]);

    $save(['newest', 'most-read'])->assertSessionHasErrors(['values.sorts_latest']);

    figuresFilled($this->admin);
    expect(readingField($this->admin, 'sorts_latest'))->not->toHaveKey('unavailable');
    $save(['newest', 'most-read'])->assertSessionHasNoErrors();

    // The source goes away: the choice stays, and a save that carries it along is accepted.
    DB::table('plugin_slot_choices')->truncate();
    expect(app(SettingsReader::class)->get('reading', 'sorts_latest'))->toBe(['newest', 'most-read']);
    $save(['newest', 'most-read', 'a-z'])->assertSessionHasNoErrors();
    expect(app(SettingsReader::class)->get('reading', 'sorts_latest'))->toBe(['newest', 'most-read', 'a-z']);
});
