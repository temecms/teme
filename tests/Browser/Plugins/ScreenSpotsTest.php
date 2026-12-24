<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once dirname(__DIR__, 2).'/Fixtures/plugins/decorator/src/Decorator.php';

uses(RefreshDatabase::class);

/*
 * The parts a plugin draws itself on Teme's screens (issue 1362, step 2):
 * on Home, above a list, in a file's details and under a Settings page. One
 * that breaks leaves one line, and the screen goes on.
 */
beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('decorator');
    $manifest = app(PluginRegistry::class)->find('tests/decorator')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/decorator', $manifest?->version() ?? '', $manifest?->capabilities() ?? [], [], [], null));
    app(PluginLoader::class)->load();

    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->ferry = mediaUpload($this->admin, mediaJpeg(900, 600), 'ferry.jpg')->refresh();
});

afterEach(fn () => PluginFixtures::forget());

/** Whether the part with this page's id is on the screen, saying these words. */
function spotSays(string $page, string $words): string
{
    return "document.querySelector('[data-test=\"decorator-{$page}\"]')?.innerText.includes(".json_encode($words).') === true';
}

it('draws the plugin’s own panel on Home, and runs its action', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin');
    cmWaitUntil($page, spotSays('ideas', 'Drawn by the plugin: ideas'));
    $page->click('[data-test="decorator-ideas"] [data-test="decorator-act"]');
    cmWaitUntil($page, spotSays('ideas', 'ideas.press no file'));
    $page->screenshot(false, 'spots-home');
});

it('draws parts above a list, which fold and stay folded, and never widen it', function (): void {
    lifecycleDraft($this->admin, 'Harbour news');
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/posts');
    cmWaitUntil($page, spotSays('orphans', 'orphans, post'));
    $page->screenshot(false, 'spots-list');

    $page->click('[aria-label="Fold Posts nothing links to"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"decorator-orphans\"]') === null");
    $page = cmNavigate($page, '/admin/posts');
    cmWaitUntil($page, spotSays('everywhere', 'everywhere, post'));
    $page->assertPresent('[aria-label="Show Posts nothing links to"]')->assertMissing('[data-test="decorator-orphans"]');

    $page = cmNavigate($page->resize(375, 800), '/admin/posts');
    cmWaitUntil($page, spotSays('everywhere', 'everywhere, post'));
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
});

it('leaves one line for a part that breaks, and the list goes on', function (): void {
    typesDraft($this->admin, 'page', 'About us');
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/pages');
    cmWaitUntil($page, 'document.body.innerText.includes("Decorator couldn’t show this part. The rest of the page is unaffected.")');
    $page->assertSee('About us')->assertPresent('[data-test="decorator-everywhere"]');
});

it('draws a part in a file’s details, which knows the file', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/media?view=list');
    $page->click("[data-media-name=\"{$this->ferry->id}\"]");
    cmWaitUntil($page, spotSays('similar', 'similar, '));
    $page->click('[data-test="decorator-similar"] [data-test="decorator-act"]');
    cmWaitUntil($page, spotSays('similar', "similar.press {$this->ferry->id}"));
    $page->screenshot(false, 'spots-media');
});

it('draws a part under the Settings page it names, and passes axe there', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/settings/media');
    cmWaitUntil($page, spotSays('quality', 'Drawn by the plugin: quality'));
    $page->assertNoAccessibilityIssues();
    $page->screenshot(true, 'spots-settings');
});

it('draws a part beside, below or above the screen it names, and never widens it', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1440, 900), '/admin/comments');
    cmWaitUntil($page, spotSays('beside', 'beside, comments'));
    $page->assertScript("document.querySelector('[data-test=\"decorator-beside\"]').getBoundingClientRect().left > document.querySelector('h1').getBoundingClientRect().right");
    expect(cmAxeViolations($page))->toBe([]);
    $page->screenshot(false, 'spots-beside');

    $page = cmNavigate($page->resize(375, 800), '/admin/comments');
    cmWaitUntil($page, spotSays('beside', 'beside, comments'));
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript("document.querySelector('[data-test=\"decorator-beside\"]').getBoundingClientRect().top > document.querySelector('h1').getBoundingClientRect().bottom");
    $page->screenshot(true, 'spots-beside-375');

    $page = cmNavigate($page->resize(1280, 900), '/admin/tools/redirects');
    cmWaitUntil($page, spotSays('under', 'under, tools/redirects'));
    $page->assertScript("document.querySelector('[data-test=\"decorator-under\"]').getBoundingClientRect().top > document.querySelector('h1').getBoundingClientRect().bottom");
    $page->screenshot(true, 'spots-under');
});

it('moves a part on its screen and in Provider choices, and can undo it', function (): void {
    lifecycleDraft($this->admin, 'Harbour news');
    $first = fn (string $page): string => "document.querySelector('[data-test^=\"decorator-\"]')?.dataset.test === 'decorator-{$page}'";
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/posts');
    cmWaitUntil($page, spotSays('everywhere', 'everywhere, post'));
    cmWaitUntil($page, spotSays('orphans', 'orphans, post'));
    $page->assertScript($first('orphans'));

    $page->click('[aria-label="Move Posts nothing links to"]')->click('[role="menuitem"]:has-text("Move down")');
    cmWaitUntil($page, $first('everywhere'));
    $page->assertSee('Order saved for everyone.');
    $page->screenshot(false, 'order-moved');
    $page->click('button:has-text("Undo")');
    cmWaitUntil($page, $first('orphans'));

    $page = cmNavigate($page->resize(375, 800), '/admin/plugins/slots');
    cmWaitUntil($page, 'document.body.innerText.includes("Everyone sees this order.")');
    expect(cmAxeViolations($page))->toBe([]);
    $page->click('[aria-label="Move Posts nothing links to down"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"order-list.top\"] li').innerText.includes('On every list')");
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    $page->screenshot(false, 'order-choices-375');
});
