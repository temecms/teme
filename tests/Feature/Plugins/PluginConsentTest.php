<?php

/**
 * Tests that core holds a plugin's marked scripts only while a consent provider is enabled, prints
 * them inert with the kind they wait for, never holds site code or an unmarked script, refuses a
 * second provider, and keeps the policy's hashes matching a held inline script.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Site\Consent\ConsentProvider;
use App\Domain\Site\Insertions\PluginMarkup;
use App\Domain\Site\Insertions\Scripts\ApprovedScripts;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Site\Policy\PagePolicy;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Insertions\Insertion;
use Teme\Contracts\Insertions\Position;
use Tests\Fixtures\Plugins\Inserts\Inserts;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/open')]]);
    themeActivate('open');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->admin = User::factory()->create()->assignRole('administrator');
    app()->instance(Elevation::class, new OperatorElevation);

    $this->restart = function (): void {
        app()->instance(LoadedPlugins::class, new LoadedPlugins);
        app(PluginLoader::class)->load();
    };

    $this->enable = function (string $name): void {
        $manifest = app(PluginRegistry::class)->all()[$name]->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput($name, $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
        ($this->restart)();
    };

    // The cardbox fixture with a script for its note card that waits for a kind of consent (none: it waits for nothing).
    $this->scripted = function (?string $kind): string {
        $cardbox = PluginFixtures::manifest('cardbox');
        $script = ['output' => 'card:note', 'file' => 'dist/note.js', ...($kind === null ? [] : ['consent' => $kind])];

        return PluginFixtures::copy('cardbox', ['capabilities' => ['pages.insert', 'site.scripts'], 'contributes' => [...$cardbox['contributes'], 'scripts' => [$script]]], [], ['dist/note.js' => 'document.documentElement.dataset.note = "1";']);
    };

    // A plugin that is the site's consent provider: a copy of another fixture.
    $this->provider = fn (string $fixture): string => PluginFixtures::copy($fixture, ['capabilities' => $fixture === 'hello' ? ['site.consent', 'content.read'] : ['site.consent'], 'contributes' => ['consent' => ['provider' => true]]]);

    $this->noteOnPage = function (): void {
        $region = regionCreate($this->editor, 'open', 'sidebar');
        regionSave($region, $this->editor, [['type' => 'plugin-card', 'attrs' => ['id' => (string) Str::ulid(), 'card' => 'cardbox:note', 'values' => ['body' => 'Hi']]]]);
        listsPublish($region, $this->editor);
        pageArticle($this->editor, 'A story');
    };
});

afterEach(function (): void {
    // Only the test that loads the plugin has its class.
    if (class_exists(Inserts::class, false)) {
        Inserts::$gives = null;
    }

    PluginFixtures::forget();
});

it('holds nothing while no consent provider is enabled', function (): void {
    PluginFixtures::use(($this->scripted)('statistics'));
    ($this->enable)('tests/cardbox');
    ($this->noteOnPage)();

    $html = addrGet('/a-story/')->assertOk()->getContent();

    expect($html)
        ->toMatch('#<script type="module" defer src="[^"]*dist/note\.js\?v=[0-9a-f]+" data-teme-plugin-script="cardbox:card:note"></script>#')
        ->not->toContain('data-teme-consent')
        ->not->toContain('window.teme');
});

it('prints a marked script inert, with its kind and address, and draws the loader before it, while a provider is enabled', function (): void {
    PluginFixtures::use(($this->scripted)('statistics'), ($this->provider)('hello'));
    ($this->enable)('tests/hello');
    ($this->enable)('tests/cardbox');
    ($this->noteOnPage)();

    $html = addrGet('/a-story/')->assertOk()->getContent();

    expect($html)
        ->toMatch('#<script type="text/plain" data-teme-consent="statistics" data-teme-type="module" data-src="[^"]*dist/note\.js\?v=[0-9a-f]+" data-teme-plugin-script="cardbox:card:note"></script>#')
        ->not->toMatch('#<script type="module"[^>]*note\.js#')
        ->and(strpos($html, 'data-teme="consent"'))->toBeLessThan(strpos($html, 'data-teme-consent="statistics"'));
});

it('runs a script with no kind, or the kind necessary, as usual while a provider is enabled', function (?string $kind): void {
    PluginFixtures::use(($this->scripted)($kind), ($this->provider)('hello'));
    ($this->enable)('tests/hello');
    ($this->enable)('tests/cardbox');
    ($this->noteOnPage)();

    expect(addrGet('/a-story/')->assertOk()->getContent())
        ->toMatch('#<script type="module" defer src="[^"]*dist/note\.js#')
        ->not->toContain('data-teme-consent="');
})->with([[null], ['necessary']]);

it('never holds code added in Settings › Site code, and prints it before a plugin’s scripts', function (): void {
    PluginFixtures::use(($this->scripted)('marketing'), ($this->provider)('hello'));
    ($this->enable)('tests/hello');
    ($this->enable)('tests/cardbox');
    scAdd($this->admin, 'Network', 'head', '<script async src="https://consent.network.example/cmp.js"></script>');
    ($this->noteOnPage)();

    $html = addrGet('/a-story/')->assertOk()->getContent();

    expect($html)
        ->toContain('<script async src="https://consent.network.example/cmp.js"></script>')
        ->and(strpos($html, 'consent.network.example'))->toBeLessThan(strpos($html, 'data-teme-plugin-script'))
        ->and(preg_match('#<script[^>]*data-teme-consent[^>]*consent\.network\.example#', $html))->toBe(0);
});

it('refuses to enable a second consent provider, naming the first', function (): void {
    PluginFixtures::use(($this->provider)('hello'), ($this->provider)('cardbox'));
    ($this->enable)('tests/hello');

    expect(fn () => ($this->enable)('tests/cardbox'))->toThrow(ValidationException::class, 'tests/hello');
});

it('lets another plugin become the provider once the first is disabled', function (): void {
    PluginFixtures::use(($this->provider)('hello'), ($this->provider)('cardbox'));
    ($this->enable)('tests/hello');
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/hello', null));
    ($this->restart)();

    ($this->enable)('tests/cardbox');

    expect(app(ConsentProvider::class)->names())->toBe(['tests/cardbox']);
});

it('refuses a provider that doesn’t ask for site.consent, and a script kind that is not one', function (): void {
    PluginFixtures::use(PluginFixtures::copy('hello', ['capabilities' => ['content.read'], 'contributes' => ['consent' => ['provider' => true]]]));

    expect(fn () => ($this->enable)('tests/hello'))->toThrow(ValidationException::class);

    PluginFixtures::forget();
    PluginFixtures::use(($this->scripted)('analytics'));

    expect(fn () => ($this->enable)('tests/cardbox'))->toThrow(ValidationException::class);
});

it('holds an approved inline script of a kind inside an article as well', function (): void {
    // The other tests' theme draws no article body.
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    PluginFixtures::use(PluginFixtures::path('inserts'), ($this->provider)('hello'));
    ($this->enable)('tests/inserts');
    $text = 'window.counted = 1;';
    PluginScript::query()->create([
        'plugin_code' => 'inserts', 'name' => 'Counter', 'hash' => ApprovedScripts::hash($text), 'script' => $text,
        'state' => PluginScript::APPROVED, 'consent' => 'statistics', 'requested_by' => $this->admin->id, 'requested_at' => CarbonImmutable::now(),
    ]);
    ApprovedScripts::forget();
    Inserts::$gives = [new Insertion('inserts.end', Position::afterContent(), '<script>'.$text.'</script>')];
    pageArticle($this->editor, 'A story');

    addrGet('/a-story/')->assertOk()->assertSee('<script>'.$text.'</script>', false);

    ($this->enable)('tests/hello');

    addrGet('/a-story/')->assertOk()->assertSee('<script type="text/plain" data-teme-consent="statistics">'.$text.'</script>', false)->assertDontSee('<script>'.$text, false);
});

it('prints an approved inline script of a kind inert, with its text and its hash in the policy unchanged, only while a provider is enabled', function (): void {
    PluginFixtures::use(($this->scripted)(null), ($this->provider)('hello'));
    ($this->enable)('tests/cardbox');
    $text = 'window.counted = 1;';
    PluginScript::query()->create([
        'plugin_code' => 'cardbox', 'name' => 'Counter', 'hash' => ApprovedScripts::hash($text), 'script' => $text,
        'state' => PluginScript::APPROVED, 'consent' => 'statistics', 'requested_by' => $this->admin->id, 'requested_at' => CarbonImmutable::now(),
    ]);
    ApprovedScripts::forget();
    $markup = '<script>'.$text.'</script>';

    app(PagePolicy::class)->start();
    $plain = app(PluginMarkup::class)->clean('cardbox', $markup);

    expect($plain)->toBe($markup);

    ($this->enable)('tests/hello');
    app(PagePolicy::class)->start();
    $held = app(PluginMarkup::class)->clean('cardbox', $markup);

    expect($held)->toBe('<script type="text/plain" data-teme-consent="statistics">'.$text.'</script>')
        ->and(app(PagePolicy::class)->header('http://localhost'))->toContain(ApprovedScripts::hash($text));
});
