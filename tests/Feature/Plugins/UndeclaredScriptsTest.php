<?php

/**
 * Tests that a script a plugin's insertions write straight into a page, without declaring it, is taken
 * out unless its website was allowed or the plugin is written for kit 1, and is kept as a fault on its row once for its version, after the page is sent, and that the
 * Plugins screen warns on its row while the plugin stays enabled, a cleared cache or not.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\RecordUndeclaredScriptsInput;
use App\Domain\Plugins\Operations\RecordUndeclaredScripts;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Scripts\UndeclaredScripts;
use App\Domain\Site\Insertions\Operations\AllowPluginWebsite;
use App\Domain\Site\Insertions\Operations\Input\AllowPluginWebsiteInput;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Teme\Contracts\Insertions\Insertion;
use Teme\Contracts\Insertions\PageInsertion;
use Teme\Contracts\Insertions\PagePosition;
use Teme\Contracts\Insertions\Position;
use Tests\Fixtures\Plugins\Billboard\Billboard;
use Tests\Fixtures\Plugins\Inserts\Inserts;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use(PluginFixtures::copy('billboard'));
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    app()->instance(Elevation::class, new OperatorElevation);

    $manifest = app(PluginRegistry::class)->all()['tests/billboard']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/billboard', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app(PluginLoader::class)->load();
    Billboard::reset();
    hkRecordFaults();

    $this->admin = User::factory()->create()->assignRole('administrator');
    pageArticle($this->admin, 'Harbour story');

    $this->undeclared = fn (): array => array_values(array_filter(hkFaults(), fn (array $fault): bool => $fault['id'] === 'scripts#undeclared'));
    // A page view as the server makes it: drawn, sent, and then the work kept for after the answer.
    $this->view = function (): void {
        addrGet('/harbour-story/')->assertOk();
        app()->terminate();
    };
    $this->kept = fn (): array => PluginRecord::query()->where('name', 'tests/billboard')->firstOrFail()->faults;
    $this->row = fn (): array => collect($this->actingAs($this->admin)->get('/admin/plugins')->assertOk()->viewData('page')['props']['plugins'])->keyBy('name')->all()['tests/billboard'];
});

afterEach(function (): void {
    Billboard::reset();

    // Only the test that loads the plugin has its class.
    if (class_exists(Inserts::class, false)) {
        Inserts::$gives = null;
    }

    PluginFixtures::forget();
});

it('keeps an insertion’s undeclared script on the plugin’s row once for its version, however many pages draw it', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), '<div data-test="widget">Widget</div><script src="/billboard/w.js"></script>')];

    // The page draws the plugin's markup without the script (issue 820).
    addrGet('/harbour-story/')->assertOk()->assertSee('<div data-test="widget">Widget</div>', false)->assertDontSee('/billboard/w.js', false);
    app()->terminate();
    ($this->view)();
    ($this->view)();

    expect(($this->undeclared)())->toHaveCount(1)
        ->and(($this->undeclared)()[0]['owner'])->toBe('tests/billboard')
        ->and(($this->kept)()['scripts#undeclared'])->toMatchArray(['version' => '1.0.0', 'count' => 1]);
});

it('keeps the script of a plugin written for kit 1 in the page, and still warns (issue 820)', function (): void {
    PluginFixtures::forget();
    PluginFixtures::use(PluginFixtures::copy('billboard', ['requires' => ['teme' => '^1.30']]));
    app(PluginLoader::class)->load();
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), '<script src="/billboard/w.js"></script>')];

    addrGet('/harbour-story/')->assertOk()->assertSee('/billboard/w.js', false);
    app()->terminate();

    expect(($this->undeclared)())->toHaveCount(1);
});

it('keeps an ad’s script from a website a person allowed, with no warning, and takes out one beside it (issue 820)', function (): void {
    app(AllowPluginWebsite::class)->execute(new AllowPluginWebsiteInput('billboard', 'script', 'ads.example', (string) $this->admin->id));
    $ad = '<ins data-test="ad"></ins><script async src="https://ads.example/tag.js"></script>';
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), $ad)];

    ($this->view)();
    addrGet('/harbour-story/')->assertSee('https://ads.example/tag.js', false);

    expect(($this->undeclared)())->toBe([]);

    // One from a website nobody has allowed yet waits for a yes, and is no fault of the plugin's.
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), $ad.'<script src="https://ads.example.evil/x.js"></script>')];

    addrGet('/harbour-story/')->assertSee('https://ads.example/tag.js', false)->assertDontSee('ads.example.evil/x.js', false);
    app()->terminate();

    expect(($this->undeclared)())->toBe([]);

    // One from the site's own address that isn't a declared script.
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), $ad.'<script src="/billboard/track.js" defer></script>')];

    addrGet('/harbour-story/')->assertSee('https://ads.example/tag.js', false)->assertDontSee('/billboard/track.js', false);
    app()->terminate();

    expect(($this->undeclared)())->toHaveCount(1);
});

it('takes one out of an article’s own insertions as well, until its website is allowed (issue 820)', function (): void {
    PluginFixtures::forget();
    PluginFixtures::use(PluginFixtures::copy('inserts', ['requires' => ['teme' => '^2.0']]));
    $manifest = app(PluginRegistry::class)->all()['tests/inserts']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/inserts', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app(PluginLoader::class)->load();
    Inserts::$gives = [new Insertion('inserts.end', Position::afterContent(), '<ins data-test="ad"></ins><script src="/inserts/track.js"></script><script src="https://ads.example/tag.js"></script>')];

    addrGet('/harbour-story/')->assertOk()->assertSee('data-test="ad"', false)->assertDontSee('/inserts/track.js', false)->assertDontSee('ads.example/tag.js', false);
    app()->terminate();

    expect(array_column(($this->undeclared)(), 'owner'))->toBe(['tests/inserts']);

    app(AllowPluginWebsite::class)->execute(new AllowPluginWebsiteInput('inserts', 'script', 'ads.example', (string) $this->admin->id));

    addrGet('/harbour-story/')->assertOk()->assertSee('https://ads.example/tag.js', false)->assertDontSee('/inserts/track.js', false);
});

it('writes nothing while the page is drawn, only after it is sent', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), '<script src="/billboard/w.js"></script>')];

    addrGet('/harbour-story/')->assertOk();

    expect(($this->kept)())->toBe([]);

    app()->terminate();

    expect(($this->kept)())->toHaveKey('scripts#undeclared');
});

it('notes nothing on a later page once the finding is kept, so page views don’t write', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), '<script src="/billboard/w.js"></script>')];
    ($this->view)();

    addrGet('/harbour-story/')->assertOk();

    expect(app(UndeclaredScripts::class)->foundNow('tests/billboard', '1.0.0'))->toBeFalse();
});

it('keeps the warning on the row after the cache is cleared', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), '<script src="/billboard/w.js"></script>')];
    ($this->view)();

    Cache::flush();

    expect(($this->row)()['undeclaredScripts'])->toBeTrue();
});

it('writes nothing when no page found the script', function (): void {
    expect(fn () => app(RecordUndeclaredScripts::class)->execute(new RecordUndeclaredScriptsInput('tests/billboard', '1.0.0')))
        ->toThrow(AuthorizationException::class)
        ->and(($this->kept)())->toBe([]);
});

it('keeps one out of the head as well, until its website is allowed', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.head', PagePosition::head(), '<script async src="https://widgets.example/tag.js"></script>')];

    addrGet('/harbour-story/')->assertOk()->assertDontSee('widgets.example/tag.js', false);
    app(AllowPluginWebsite::class)->execute(new AllowPluginWebsiteInput('billboard', 'script', 'widgets.example', (string) $this->admin->id));
    addrGet('/harbour-story/')->assertOk()->assertSee('https://widgets.example/tag.js', false);
    app()->terminate();

    expect(($this->undeclared)())->toBe([]);
});

it('records nothing for insertions without a script address', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), '<div data-test="widget">Widget</div>')];

    ($this->view)();

    expect(($this->undeclared)())->toBe([])
        ->and(($this->row)()['undeclaredScripts'])->toBeFalse();
});

it('carries the warning on the plugin’s row in the Plugins screen, which stays enabled', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.top', PagePosition::bodyStart(), '<script src="/billboard/w.js"></script>')];

    ($this->view)();
    $row = ($this->row)();

    expect($row['undeclaredScripts'])->toBeTrue()
        ->and($row['enabled'])->toBeTrue()
        ->and($row['state'])->toBe('enabled');
});
