<?php

declare(strict_types=1);

use App\Domain\Addresses\PathProjection;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Domain\Updates\TemeVersion;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

/*
 * Teme SEO's Sitemap section, a switches setting in a real browser: one
 * switch a part the sitemap lists, a part hidden from search greyed with
 * its reason, and every part greyed while the sitemap is off.
 */
beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $author = User::factory()->create(['name' => 'Jane Doe'])->assignRole('author');
    app(PathProjection::class)->syncUser($author);
    pageArticle($author, 'Harbour news', tags: [typesTerm($this->admin, 'tag', 'Harbour')]);
    cmSettings(['hide_type_page' => true], SearchAndSocial::KEY);

    // Teme SEO itself, at the Teme its manifest needs: before a release stamps the contracts, a build reports an older one.
    $folder = base_path('plugins/seo');
    $requires = json_decode((string) file_get_contents($folder.'/teme-plugin.json'), true, flags: JSON_THROW_ON_ERROR)['requires']['teme'];
    PluginFixtures::use($folder);

    // The first of the ranges it names, such as 1.25.0 for "^1.25 || ^2.1".
    if (! TemeVersion::meets($requires)) {
        config(['teme.version' => preg_replace('/^\^(\d+)\.(\d+)(?:\s.*)?$/', '$1.$2.0', $requires)]);
    }
    app()->instance(Elevation::class, new OperatorElevation);
    $manifest = app(PluginRegistry::class)->find('teme/seo')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('teme/seo', $manifest?->version() ?? '', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], (string) $this->admin->id));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();
    app()->forgetInstance(Elevation::class);

    // What the switches setting holds now, as the database has it.
    $this->parts = fn (): ?string => DB::table('settings')->where('group_key', 'plugin.seo')->value(DB::raw("overrides->>'sitemap_parts'"));

    // The switches by their labels, each on or off and open or greyed.
    $this->states = fn (mixed $page): array => cmScriptArray($page, <<<'JS'
        () => Object.fromEntries([...document.querySelectorAll('#field-sitemap_parts [role="switch"]')].map((one) => [document.querySelector(`label[for="${one.id}"]`)?.textContent ?? '', (one.getAttribute('aria-checked') === 'true' ? 'on' : 'off') + ' ' + (one.matches(':disabled') ? 'greyed' : 'open')]))
        JS, 'switches');

    // The plugin's settings, at the section holding its sitemap, once it is drawn (issue 1779).
    $this->open = function (): mixed {
        $page = cmNavigate(cmSignIn($this->admin), '/admin/plugin/seo/settings');
        cmWaitUntil($page, "document.querySelector('#field-sitemap_parts label') !== null");
        $page->script("() => { const panel = document.querySelector('#field-sitemap_parts').closest('[role=\"tabpanel\"]'); document.getElementById(panel?.getAttribute('aria-labelledby') ?? '')?.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, button: 0 })); }");
        cmWaitUntil($page, "document.querySelector('#field-sitemap_parts').offsetParent !== null");

        return $page;
    };

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->admin)->get('/admin/plugin/seo/settings')->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('draws a switch for each part, greys a part hidden from search with its reason, and every part while the sitemap is off, with no accessibility issue', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = ($this->open)()
        ->assertSee('List my site in a sitemap')
        ->assertSee('What it lists')
        ->assertSee('Hidden from search in Settings › Search and social');

    expect(($this->states)($page))->toMatchArray(['Posts' => 'on open', 'Tags' => 'on open', 'Pages' => 'off greyed'])
        ->and(cmAxeViolations($page))->toBe([]);

    $page->click('#field-sitemap');
    cmWaitUntil($page, "document.querySelector('#field-sitemap_parts')?.closest('[data-test=\"setting-greyed\"]') !== null");

    expect(($this->states)($page))->toMatchArray(['Posts' => 'on greyed', 'Tags' => 'on greyed', 'Pages' => 'off greyed'])
        ->and(cmAxeViolations($page))->toBe([]);
})->with(['light', 'dark']);

it('saves the parts switched off', function (): void {
    $page = ($this->open)();
    $tags = $page->script("() => [...document.querySelectorAll('#field-sitemap_parts label')].find((label) => label.textContent === 'Tags')?.htmlFor");

    $page->click('#'.$tags)
        ->click('[data-test="settings-save"]');

    // Teme SEO keeps a secret, so saving asks for the password again.
    shellSettled($page, '[data-slot="dialog-content"]');
    $page->type('[data-test="fresh-password-input"]', 'password')
        ->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, "document.querySelector('[data-sonner-toast]') !== null");

    for ($tries = 0; $tries < 100 && ($this->parts)() === null; $tries++) {
        $page->wait(0.1);
    }

    expect(json_decode((string) ($this->parts)(), true))->toBe(['terms-tag']);
});
