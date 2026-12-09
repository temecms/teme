<?php

/**
 * Tests that a plugin's declared page headers reach a rendered page and a cached replay, follow
 * the plugin's own select setting, are settled by the stricter value between two plugins, never
 * weaken core's, are refused at enable when an option is not a value of the header, and leave
 * with the plugin.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Cache\PageEntry;
use App\Domain\Cache\PageKey;
use App\Domain\Cache\PageTags;
use App\Domain\Cache\StaticPages;
use App\Domain\Plugins\Headers\HeaderGrammar;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Status\Checks\PageHeadersNeedTeme;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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

    // A plugin copied from a fixture, with one select setting and the header that follows it.
    $this->copyOf = fn (string $fixture, string $header, array $options, string $default, array $capabilities = ['pages.headers'], ?array $declared = null): string => PluginFixtures::copy($fixture, [
        'capabilities' => $fixture === 'hello' ? [...$capabilities, 'content.read'] : $capabilities,
        'contributes' => [
            'settings' => [['key' => 'option', 'type' => 'select', 'label' => 'Option', 'description' => 'The header’s value.', 'options' => $options, 'default' => $default]],
            'pageHeaders' => $declared ?? [['name' => $header, 'setting' => 'option']],
        ],
    ]);

    $this->enable = function (string $name): void {
        $manifest = app(PluginRegistry::class)->all()[$name]->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput($name, $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
        ($this->restart)();
    };
});

afterEach(function (): void {
    PluginFixtures::forget();
});

it('sends a plugin’s header on a rendered page, with the value its setting has', function (): void {
    PluginFixtures::use(($this->copyOf)('hello', 'x-frame-options', ['DENY' => 'Never framed', 'SAMEORIGIN' => 'Framed by this site'], 'DENY'));
    ($this->enable)('tests/hello');
    pageArticle($this->editor, 'A story');

    addrGet('/a-story/')->assertOk()->assertHeader('X-Frame-Options', 'DENY');
});

it('follows the setting when the administrator changes it, and draws cached pages again', function (): void {
    $folder = cacheOn();
    PluginFixtures::use(($this->copyOf)('hello', 'referrer-policy', ['no-referrer' => 'Never', 'same-origin' => 'Same site'], 'no-referrer'));
    ($this->enable)('tests/hello');
    pageArticle($this->editor, 'A story');
    addrGet('/a-story/')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');

    expect(cacheEntry('/a-story/')?->tags)->toContain(PageTags::SITE_HEADERS);

    app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.hello', ['option' => 'same-origin'], [], [], 0, (string) $this->admin->id));

    expect(cacheEntry('/a-story/'))->toBeNull();

    addrGet('/a-story/')->assertOk()->assertHeader('Referrer-Policy', 'same-origin');

    cacheOff($folder);
});

it('replays the header with a page from the cache', function (): void {
    $folder = cacheOn();
    PluginFixtures::use(($this->copyOf)('hello', 'x-content-type-options', ['nosniff' => 'On'], 'nosniff'));
    ($this->enable)('tests/hello');
    pageArticle($this->editor, 'A story');

    $first = addrGet('/a-story/')->assertOk();
    $second = addrGet('/a-story/')->assertOk();

    expect($first->headers->get('X-Teme-Cache'))->not->toBe('HIT')
        ->and($second->headers->get('X-Teme-Cache'))->toBe('HIT')
        ->and($second->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    cacheOff($folder);
});

it('takes the stricter value where two plugins ask for one header', function (): void {
    PluginFixtures::use(
        ($this->copyOf)('hello', 'cross-origin-opener-policy', ['unsafe-none' => 'Open', 'same-origin' => 'Isolated'], 'unsafe-none'),
        ($this->copyOf)('cardbox', 'cross-origin-opener-policy', ['same-origin-allow-popups' => 'Popups', 'same-origin' => 'Isolated'], 'same-origin-allow-popups', ['pages.headers', 'pages.insert']),
    );
    ($this->enable)('tests/hello');
    ($this->enable)('tests/cardbox');
    pageArticle($this->editor, 'A story');

    addrGet('/a-story/')->assertOk()->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
});

it('never lets a plugin weaken what core’s web server sends', function (): void {
    PluginFixtures::use(($this->copyOf)('hello', 'referrer-policy', ['unsafe-url' => 'Everything', 'no-referrer' => 'Nothing'], 'unsafe-url'));
    ($this->enable)('tests/hello');
    pageArticle($this->editor, 'A story');

    addrGet('/a-story/')->assertOk()->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('merges two permissions policies feature by feature, keeping the narrower allowance', function (): void {
    expect(HeaderGrammar::stricter('permissions-policy', 'camera=(self), geolocation=()', 'camera=(), microphone=(self)'))
        ->toBe('camera=(), geolocation=(), microphone=(self)');
});

it('refuses at enable a header whose setting has an option the header can’t have', function (): void {
    PluginFixtures::use(($this->copyOf)('hello', 'x-frame-options', ['DENY' => 'Never', 'ALLOW-FROM https://x.test' => 'One site'], 'DENY'));

    expect(fn () => ($this->enable)('tests/hello'))->toThrow(ValidationException::class);
});

it('refuses a plugin that sets the content security policy this way', function (): void {
    PluginFixtures::use(($this->copyOf)('hello', 'content-security-policy', ['default-src \'self\'' => 'Strict'], 'default-src \'self\''));

    expect(fn () => ($this->enable)('tests/hello'))->toThrow(ValidationException::class);
});

it('refuses a plugin that declares page headers without pages.headers', function (): void {
    PluginFixtures::use(($this->copyOf)('hello', 'x-frame-options', ['DENY' => 'Never'], 'DENY', ['content.read']));

    expect(fn () => ($this->enable)('tests/hello'))->toThrow(ValidationException::class);
});

it('stops sending the header when the plugin is disabled', function (): void {
    $folder = cacheOn();
    PluginFixtures::use(($this->copyOf)('hello', 'x-frame-options', ['DENY' => 'Never'], 'DENY'));
    ($this->enable)('tests/hello');
    pageArticle($this->editor, 'A story');
    addrGet('/a-story/')->assertOk()->assertHeader('X-Frame-Options', 'DENY');

    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/hello', null));
    ($this->restart)();

    expect(cacheEntry('/a-story/'))->toBeNull();

    addrGet('/a-story/')->assertOk()->assertHeaderMissing('X-Frame-Options');

    cacheOff($folder);
});

it('never makes a page that carries a plugin’s header a file the web server answers alone', function (): void {
    $entry = fn (array $headers): PageEntry => new PageEntry(
        (string) PageKey::of(Request::create('/harbour/'))?->url,
        200,
        ['Content-Type' => ['text/html; charset=UTF-8'], ...$headers],
        '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Harbour</title></head><body><p>The harbour</p></body></html>',
        now()->getTimestamp(),
        now()->getTimestamp() + 3600,
        [],
    );
    $folder = cacheOnStatic();

    expect(StaticPages::wanted($entry([])))->toBeTrue();

    foreach (['X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'no-referrer', 'Permissions-Policy' => 'camera=()'] as $name => $value) {
        expect(StaticPages::wanted($entry([$name => [$value]])))->toBeFalse();
    }

    cacheOff($folder);
});

it('says on Status why pages are served by Teme, naming each plugin that adds headers, and says nothing otherwise', function (): void {
    expect(app(PageHeadersNeedTeme::class)->banner())->toBeNull();

    PluginFixtures::use(
        ($this->copyOf)('hello', 'x-frame-options', ['DENY' => 'Never'], 'DENY'),
        ($this->copyOf)('cardbox', 'referrer-policy', ['no-referrer' => 'Never'], 'no-referrer', ['pages.headers', 'pages.insert']),
    );
    ($this->enable)('tests/hello');

    expect(app(PageHeadersNeedTeme::class)->banner()?->level)->toBe('info')
        ->and(app(PageHeadersNeedTeme::class)->banner()?->message)->toContain('because Hello adds security headers to every page');

    ($this->enable)('tests/cardbox');

    expect(app(PageHeadersNeedTeme::class)->banner()?->message)->toContain('because Cardbox, Hello adds');

    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/hello', null));
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/cardbox', null));

    expect(app(PageHeadersNeedTeme::class)->banner())->toBeNull();
});
