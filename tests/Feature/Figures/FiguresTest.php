<?php

declare(strict_types=1);

use App\Domain\Cache\PageKey;
use App\Domain\Figures\Beacon\Beacon;
use App\Domain\Figures\Beacon\VisitorCode;
use App\Domain\Figures\FiguresSource;
use App\Domain\Figures\ListSorts;
use App\Domain\Figures\Operations\ClearFigures;
use App\Domain\Figures\Operations\Input\ClearFiguresInput;
use App\Domain\Figures\Operations\Input\PruneFiguresInput;
use App\Domain\Figures\Operations\Input\SyncFiguresInput;
use App\Domain\Figures\Operations\PruneFigures;
use App\Domain\Figures\Operations\SyncFigures;
use App\Domain\Figures\Queries\FiguresItems;
use App\Domain\Figures\Queries\FiguresReport;
use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Doors\PluginFiguresCache;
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
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
    $this->author = User::factory()->create()->assignRole('author');
    Figurer::reset();
});

/**
 * Enables the figurer fixture as the operator and chooses it for the figures slot.
 */
function figurerChosen(): void
{
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);

    PluginFixtures::use('figurer');
    $manifest = app(PluginRegistry::class)->find('tests/figurer')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/figurer', '1.0.0', $manifest?->capabilities() ?? [], [], [], null));
    app(PluginLoader::class)->load();
    app(ChooseSlotProvider::class)->execute(new ChooseSlotProviderInput(PluginSlots::FIGURES, 'tests/figurer', null));
    app()->forgetInstance(Elevation::class);
}

/**
 * A provider answer: the site's days, and each item's by the ID it was asked about.
 *
 * @param  array<string, int>  $site  views by day
 * @param  array<string, array<string, int>>  $items  views by day, by item ID
 */
function figuresAnswering(array $site, array $items = [], FiguresFreshness $freshness = FiguresFreshness::Minutes): void
{
    Figurer::$answer = function (FiguresQuery $query) use ($site, $items, $freshness): FiguresAnswer {
        if ($query->items === []) {
            return new FiguresAnswer([], new ItemFigures(array_sum($site), 40, $site, array_map(fn (int $views): int => intdiv($views, 2), $site)), now()->toIso8601String(), $freshness);
        }

        $answered = [];

        foreach ($query->items as $asked) {
            if (isset($items[$asked->item->id])) {
                $answered[$asked->item->id] = new ItemFigures(array_sum($items[$asked->item->id]), null, $items[$asked->item->id]);
            }
        }

        return new FiguresAnswer($answered, null, now()->toIso8601String(), $freshness);
    };
}

function figuresToday(int $back = 0): string
{
    return now(app(SettingsReader::class)->string('general', 'timezone'))->startOfDay()->subDays($back)->toDateString();
}

function figuresSync(?string $actor = null): mixed
{
    app()->instance(Elevation::class, new OperatorElevation);

    return app(SyncFigures::class)->execute(new SyncFiguresInput($actor));
}

it('has no source until one is chosen, and shows not collecting', function (): void {
    expect(app(FiguresSource::class)->collecting())->toBeFalse()
        ->and(app(FiguresReport::class)->over(7)['state'])->toBe('off')
        ->and(app(FiguresReport::class)->lineFor('x'))->toBeNull()
        ->and(figuresSync())->toBeNull()
        ->and(DB::table('item_figures')->count())->toBe(0);
});

it('keeps the provider’s answer in the cache, backfilling 30 days the first time', function (): void {
    $post = cmItem($this->author, 'Heron count');
    figurerChosen();
    figuresAnswering([figuresToday() => 30, figuresToday(1) => 20], [$post->id => [figuresToday() => 5, figuresToday(2) => 7]]);

    $result = figuresSync();

    expect($result['failed'])->toBeFalse()
        ->and(Figurer::$asked[0]->from)->toBe(figuresToday(29))
        ->and(Figurer::$asked[0]->to)->toBe(figuresToday())
        ->and(Figurer::$asked[0]->daily)->toBeTrue()
        ->and(Figurer::$asked[0]->items)->toBe([])
        ->and(DB::table('item_figures')->whereNull('item_id')->count())->toBe(2)
        ->and((int) DB::table('item_figures')->where('item_id', $post->id)->sum('views'))->toBe(12);

    // Then only the last two days.
    Figurer::$asked = [];
    figuresSync();

    expect(Figurer::$asked[0]->from)->toBe(figuresToday(1));
});

it('asks 30 days for an item never asked about, and from the last day held after an outage', function (): void {
    $old = cmItem($this->author, 'Heron count');
    figurerChosen();
    figuresAnswering([]);
    figuresSync();
    $from = fn (string $id): ?string => collect(Figurer::$asked)->first(fn (FiguresQuery $query): bool => collect($query->items)->contains(fn ($item): bool => $item->item->id === $id))?->from;

    $new = cmItem($this->author, 'Ferry fares');
    Figurer::$asked = [];
    figuresSync();

    expect($from($new->id))->toBe(figuresToday(29))->and($from($old->id))->toBe(figuresToday(1));

    // Ten days without an answer: the site and its items are asked from the day it stopped, which wasn't over.
    $this->travel(10)->days();
    Figurer::$asked = [];
    figuresSync();

    expect(Figurer::$asked[0]->items)->toBe([])
        ->and(Figurer::$asked[0]->from)->toBe(figuresToday(10))
        ->and($from($old->id))->toBe(figuresToday(10));
});

it('asks next about the items it asked about longest ago, though the provider had nothing to say of some', function (): void {
    $silent = cmItem($this->author, 'Heron count');
    figurerChosen();
    figuresAnswering([]);
    figuresSync();
    $this->travel(1)->minutes();
    $new = cmItem($this->author, 'Ferry fares');

    $order = fn (): array => array_map(fn (array $one): string => $one['item']->item->id, app(FiguresItems::class)->forSync('tests/figurer'));

    expect(DB::table('figures_asked')->where('item_id', $silent->id)->count())->toBe(1)
        ->and(DB::table('contents')->leftJoin('figures_asked', 'item_id', '=', 'id')->orderByRaw('asked_at asc nulls first')->value('id'))->toBe($new->id)
        ->and($order())->toContain($silent->id, $new->id);
});

it('gives the provider each item’s current and older paths', function (): void {
    $post = cmItem($this->author, 'Heron count');
    figurerChosen();
    figuresAnswering([]);

    figuresSync();

    $asked = collect(Figurer::$asked[1]->items)->first(fn ($item) => $item->item->id === $post->id);

    expect($asked->paths)->not->toBe([])
        ->and($asked->paths[0])->toStartWith('/');
});

it('reads the views for the lists, the editor line and Home from the cache only', function (): void {
    $post = cmItem($this->author, 'Heron count');
    figurerChosen();
    figuresAnswering([figuresToday() => 30, figuresToday(1) => 20], [$post->id => [figuresToday() => 5, figuresToday(10) => 7]]);
    figuresSync();
    Figurer::$asked = [];

    $report = app(FiguresReport::class);

    expect($report->viewsFor([$post->id], 7))->toBe([$post->id => 5])
        ->and($report->viewsFor([$post->id], 30))->toBe([$post->id => 12])
        ->and($report->lineFor($post->id))->toBe(['week' => 5, 'month' => 12])
        ->and($report->over(7)['views'])->toBe(50)
        ->and($report->over(7)['visitors'])->toBe(25)
        ->and($report->over(7)['top'][0]['id'])->toBe($post->id)
        ->and($report->over(7)['state'])->toBe('ok')
        ->and(Figurer::$asked)->toBe([]);
});

it('adds 28 days up by the week, with those of the 28 before, and what was read most in them (issue 1900)', function (): void {
    $old = cmItem($this->author, 'Heron count');
    $new = cmItem($this->author, 'Ferry fares');
    figurerChosen();
    DB::table('figures_sources')->updateOrInsert(['plugin' => 'tests/figurer'], ['last_ok_at' => now()]);
    $row = fn (?string $item, int $back, int $views) => DB::table('item_figures')->insert(['item_id' => $item, 'day' => figuresToday($back), 'views' => $views, 'visitors' => $item === null ? $views - 1 : null, 'fetched_at' => now()]);

    foreach ([0 => 10, 6 => 20, 7 => 40, 27 => 80, 28 => 5, 55 => 6] as $back => $views) {
        $row(null, $back, $views);
    }
    $row($new->id, 1, 3);
    $row($old->id, 20, 9);
    $row($old->id, 30, 100);

    $month = app(FiguresReport::class)->over(28);

    expect(array_column($month['days'], 'views'))->toBe([80, 0, 40, 30])
        ->and([$month['days'][0]['day'], $month['days'][0]['until']])->toBe([figuresToday(27), figuresToday(21)])
        ->and(array_column($month['days'], 'today'))->toBe([false, false, false, true])
        ->and([$month['views'], $month['previousViews'], $month['visitors'], $month['previousVisitors']])->toBe([150, 11, 146, 9])
        ->and(array_column($month['top'], 'views', 'id'))->toBe([$old->id => 9, $new->id => 3]);
});

it('compares with the days before only when they were all counted', function (): void {
    figurerChosen();

    foreach ([0, 20, 30] as $back) {
        DB::table('item_figures')->insert(['item_id' => null, 'day' => figuresToday($back), 'views' => 10, 'visitors' => 4, 'fetched_at' => now()]);
    }

    // Counting began 30 days ago, so the 28 days before these weren't counted in full.
    expect(app(FiguresReport::class)->over(28))->toMatchArray(['views' => 20, 'previousViews' => 0, 'previousVisitors' => null]);
});

it('keeps the last figures and says when the provider didn’t answer', function (): void {
    $post = cmItem($this->author, 'Heron count');
    figurerChosen();
    figuresAnswering([figuresToday() => 30]);
    figuresSync();

    Figurer::$fail = true;
    $result = figuresSync();
    $week = app(FiguresReport::class)->over(7);

    expect($result['failed'])->toBeTrue()
        ->and($week['state'])->toBe('failing')
        ->and($week['views'])->toBe(30)
        ->and($week['failedAt'])->not->toBeNull()
        ->and($week['lastOkAt'])->not->toBeNull()
        ->and($post->id)->not->toBe('');
});

it('is just installed until a first answer arrives', function (): void {
    figurerChosen();

    expect(app(FiguresReport::class)->over(7)['state'])->toBe('new');
});

it('refuses a sync by someone who may not manage plugins, and writes nothing', function (): void {
    figurerChosen();
    figuresAnswering([figuresToday() => 30]);

    expect(fn () => app(SyncFigures::class)->execute(new SyncFiguresInput((string) $this->author->id)))->toThrow(AuthorizationException::class);
    expect(DB::table('item_figures')->count())->toBe(0)
        ->and(DB::table('figures_sources')->count())->toBe(0);
});

it('prunes only days older than 400, as the operator alone, and writes nothing otherwise', function (): void {
    $post = cmItem($this->author, 'Heron count');
    DB::table('item_figures')->insert([
        ['item_id' => $post->id, 'day' => now()->subDays(401)->toDateString(), 'views' => 1, 'visitors' => null, 'fetched_at' => now()],
        ['item_id' => $post->id, 'day' => now()->subDays(10)->toDateString(), 'views' => 1, 'visitors' => null, 'fetched_at' => now()],
    ]);

    expect(fn () => app(PruneFigures::class)->execute(new PruneFiguresInput(now()->subDays(400), actorId: (string) $this->author->id)))->toThrow(AuthorizationException::class);
    expect(DB::table('item_figures')->count())->toBe(2);

    app()->instance(Elevation::class, new OperatorElevation);
    app(PruneFigures::class)->execute(new PruneFiguresInput(now()->subDays(400)));

    expect(DB::table('item_figures')->count())->toBe(1);
});

it('allows Most read only while a source is chosen, and only what the site ticked', function (): void {
    cmSettings(['sorts_latest' => ['most-read', 'newest']], 'reading');

    expect(ListSorts::allowed('latest'))->toBe(['newest']);

    figurerChosen();

    expect(ListSorts::allowed('latest'))->toBe(['newest', 'most-read'])
        ->and(ListSorts::allowed('archives'))->toBe(['newest'])
        ->and(ListSorts::chosen('latest', 'a-z'))->toBe('newest')
        ->and(ListSorts::chosen('latest', 'most-read'))->toBe('most-read');
});

it('keeps one value of the sort in the page cache key and drops any other', function (): void {
    $key = fn (string $query): string => (string) PageKey::of(Request::create('/'.$query))?->url;

    expect($key('?sort=most-read&utm=1'))->toContain('sort=most-read')->not->toContain('utm')
        ->and($key('?sort=bogus'))->not->toContain('sort');
});

it('refuses an unsigned path at the beacon and counts nothing', function (): void {
    $post = cmItem($this->author, 'Heron count');
    figurerChosen();

    $this->post('/_teme/hit', ['p' => '/heron-count/', 's' => 'forged'])->assertNoContent();
    $this->post('/_teme/hit', ['p' => '/heron-count/', 's' => Beacon::sign('/other/', null)])->assertNoContent();

    expect(Figurer::$hits)->toBe([]);

    $path = '/heron-count/';
    $this->post('/_teme/hit', ['p' => $path, 's' => Beacon::sign($path, $post->id), 'i' => $post->id])->assertNoContent();

    expect(Figurer::$hits)->toHaveCount(1)
        ->and(Figurer::$hits[0]->path)->toBe($path)
        ->and(Figurer::$hits[0]->itemId)->toBe($post->id);
});

it('counts nothing for a signed-in browser, Do Not Track, Global Privacy Control or a prefetch', function (string $how): void {
    figurerChosen();
    $path = '/heron-count/';
    $signed = ['p' => $path, 's' => Beacon::sign($path, null)];

    match ($how) {
        'signed-in' => $this->withUnencryptedCookie('teme_auth', 'x'),
        'dnt' => $this->withHeaders(['DNT' => '1']),
        'gpc' => $this->withHeaders(['Sec-GPC' => '1']),
        'prefetch' => $this->withHeaders(['Sec-Purpose' => 'prefetch']),
    };

    $this->post('/_teme/hit', $signed)->assertNoContent();

    expect(Figurer::$hits)->toBe([]);
})->with(['signed-in', 'dnt', 'gpc', 'prefetch']);

it('counts a signed view from an ordinary browser', function (): void {
    figurerChosen();
    $path = '/heron-count/';

    $this->post('/_teme/hit', ['p' => $path, 's' => Beacon::sign($path, null)])->assertNoContent();

    expect(Figurer::$hits)->toHaveCount(1);
});

it('gives a counted view a code that is one reader’s for one day, and says nothing of who they are (issue 1056)', function (): void {
    figurerChosen();
    $code = function (string $ip, string $browser = 'Firefox', string $path = '/heron-count/'): ?string {
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(['User-Agent' => $browser])
            ->post('/_teme/hit', ['p' => $path, 's' => Beacon::sign($path, null)])->assertNoContent();

        return end(Figurer::$hits)->visitor;
    };

    $first = $code('203.0.113.7');

    expect($first)->toMatch('/^[0-9a-f]{32}$/')
        ->and($code('203.0.113.7', path: '/about/'))->toBe($first)
        ->and($code('203.0.113.8'))->not->toBe($first)
        ->and($code('203.0.113.7', 'Safari'))->not->toBe($first)
        // An IPv6 reader's device changes its address within its /64.
        ->and($code('2001:db8:1:2:aaaa::1'))->toBe($code('2001:db8:1:2:bbbb::9'))
        ->and($code('2001:db8:1:3::1'))->not->toBe($code('2001:db8:1:2::1'))
        ->and(json_encode(Figurer::$hits))->not->toContain('203.0.113')->not->toContain('Firefox');

    // The next day on the site's clock, not on UTC's.
    $zone = app(SettingsReader::class)->string('general', 'timezone');
    $this->travelTo(now($zone)->endOfDay()->subMinute());
    $late = $code('203.0.113.7');
    $this->travelTo(now($zone)->addMinutes(2));

    expect($code('203.0.113.7'))->not->toBe($late);
});

it('forgets the secret behind the codes once the day is over, and makes none without an address (issue 1056)', function (): void {
    $codes = app(VisitorCode::class);
    $day = CarbonImmutable::now();

    expect($codes->for(null, 'Firefox', $day))->toBeNull()
        ->and($codes->for('not an address', 'Firefox', $day))->toBeNull();

    $code = $codes->for('203.0.113.7', 'Firefox', $day);
    expect($codes->for('::ffff:203.0.113.7', 'Firefox', $day))->toBe($code);

    $this->travel(2)->days();

    // Asked again about that day, it can't make the same code: nobody can.
    expect($codes->for('203.0.113.7', 'Firefox', $day))->not->toBe($code);
});

it('clears what it keeps when the plugin that supplies it says so, and asks for 30 days again (issue 1902)', function (): void {
    $post = cmItem($this->author, 'Heron count');
    figurerChosen();
    figuresAnswering([figuresToday() => 30], [$post->id => [figuresToday() => 9]]);
    figuresSync();
    expect(DB::table('item_figures')->count())->toBe(2);

    // Another plugin's door does nothing.
    expect(new PluginFiguresCache('other')->clear())->toBeFalse()
        ->and(DB::table('item_figures')->count())->toBe(2)
        ->and(fn () => app(ClearFigures::class)->execute(new ClearFiguresInput('other')))->toThrow(AuthorizationException::class);

    expect(new PluginFiguresCache('figurer')->clear())->toBeTrue()
        ->and(DB::table('item_figures')->count())->toBe(0)
        ->and(DB::table('figures_asked')->count())->toBe(0)
        ->and(app(FiguresReport::class)->lineFor($post->id))->toBe(['week' => 0, 'month' => 0]);

    figuresAnswering([figuresToday() => 1]);
    Figurer::$asked = [];
    figuresSync();

    expect(Figurer::$asked[0]->from)->toBe(figuresToday(29))
        ->and(DB::table('item_figures')->pluck('views')->all())->toBe([1]);
});

it('throws away an answer from before the clearing (issue 1902)', function (bool $syncedBefore): void {
    figurerChosen();

    if ($syncedBefore) {
        figuresAnswering([figuresToday() => 30]);
        figuresSync();
    }

    // The plugin deletes its counts while Teme is still asking it.
    Figurer::$answer = function (): FiguresAnswer {
        new PluginFiguresCache('figurer')->clear();

        return new FiguresAnswer([], new ItemFigures(30, null, [figuresToday() => 30]), now()->toIso8601String());
    };

    expect(figuresSync()['rows'])->toBe(0)
        ->and(DB::table('item_figures')->count())->toBe(0);
})->with(['after an earlier sync' => [true], 'on the first' => [false]]);

it('refuses a plugin that declares figures without the capability or the slot', function (): void {
    $errors = fn (array $contributes, array $capabilities) => app(ContributionsValidator::class)->errors($contributes, '1.0.0', $capabilities);

    expect($errors(['provides' => ['figures'], 'figures' => ['beacon' => true]], ['figures.provide']))->toBe([])
        ->and($errors(['provides' => ['figures']], []))->not->toBe([])
        ->and($errors(['figures' => ['beacon' => true]], ['figures.provide']))->not->toBe([])
        ->and($errors(['provides' => ['figures'], 'figures' => ['beacon' => 'yes']], ['figures.provide']))->not->toBe([])
        ->and($errors(['provides' => ['figures'], 'figures' => ['other' => 1]], ['figures.provide']))->not->toBe([]);
});
