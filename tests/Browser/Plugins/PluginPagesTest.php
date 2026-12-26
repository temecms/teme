<?php

/**
 * A plugin's own pages as approved: the plugin named once, its pages at the
 * side, a report to read, and several counts in one column (issues 1185,
 * 1186, 1187, 1191 and 1192).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\Linkbook\LinkbookArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->editor = User::factory()->create(['name' => 'Eve Editor'])->assignRole('editor');
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('linkbook');
    $manifest = PluginFixtures::manifest('linkbook');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/linkbook', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();

    $this->post = pageArticle($this->editor, 'When to prune roses');
    LinkbookArea::$values = [
        'title' => 'Feeding roses in spring',
        'healthy' => true,
        'linked' => [$this->post->id],
        'from' => [['post' => 'Which soil do you have?', 'words' => 'feeding roses']],
        'address' => 'https://example.org/feeding-roses/',
        'checked' => '2026-12-01T08:12',
    ];
    $this->actingAs($this->editor)->get('/admin/plugin/linkbook')->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('names the plugin once, lists its pages at the side with counts, and passes axe', function (string $scheme): void {
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);
    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/plugin/linkbook/broken');
    cmWaitUntil($page, "document.querySelector('[data-slot=\"side-nav\"]')?.innerText.includes('2')");

    $page->assertScript("[...document.querySelectorAll('[data-slot=\"side-nav\"] a')].map((link) => link.firstElementChild.textContent.trim()).join('|')", 'Overview|Link report|Orphaned posts|Broken links|Anchor text|Exports|Logs')
        ->assertScript("document.querySelector('[data-slot=\"side-nav\"] h2').textContent", 'More')
        ->assertScript("document.querySelector('[data-slot=\"side-nav\"] [aria-current=\"page\"]').textContent.includes('Broken links')", true)
        ->assertScript("document.querySelector('main [data-slot=\"plugin-mark\"]') === null", true)
        ->assertScript("getComputedStyle(document.querySelector('[data-slot=\"in-page-nav\"]')).display", 'none')
        ->assertScript("[...document.querySelectorAll('nav[aria-label=\"Where you are\"] li')].map((item) => item.innerText.trim()).filter((text) => text !== '' && text !== '/').join('|')", 'Plugins|Linkbook|Broken links')
        ->assertScript("document.querySelector('h1').textContent", 'Broken links');
    expect(cmAxeViolations($page))->toBe([]);
    cmNoJavaScriptErrors($page);
})->with(['light', 'dark']);

it('draws the pages as tabs on a phone', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(390, 844), '/admin/plugin/linkbook');
    cmWaitUntil($page, "document.querySelector('[data-slot=\"in-page-nav\"]') !== null");

    $page->assertScript("getComputedStyle(document.querySelector('[data-slot=\"side-nav\"]')).display", 'none')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
    expect(cmAxeViolations($page))->toBe([]);
});

it('opens a report from its table, to read and nothing else', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/plugin/linkbook/report');
    cmWaitUntil($page, "document.querySelector('[data-test=\"area-table\"]') !== null");

    $page->assertNotPresent('[data-test="area-table-add"]')
        ->assertScript("[...document.querySelectorAll('[data-test=\"area-table\"] a')].some((link) => link.innerText.trim().startsWith('Open'))", true)
        ->click('[data-test="area-table"] a span:text-is("Feeding roses in spring")');
    cmWaitUntil($page, "document.querySelector('[data-test=\"record-view\"]') !== null");

    $page->assertNotPresent('[data-test="record-form"]')
        ->assertNotPresent('main input')
        ->assertScript("document.querySelector('[data-field=\"healthy\"]').textContent", 'Yes')
        ->assertScript("document.querySelector('[data-field=\"linked\"] a').getAttribute('href')", "/admin/content/{$this->post->id}/edit")
        ->assertScript("document.querySelector('[data-field=\"from\"]').innerText.includes('Which soil do you have?')", true)
        ->assertScript("document.querySelector('[data-field=\"remark\"]').textContent", 'None')
        ->assertScript("document.querySelector('[data-slot=\"side-nav\"] [aria-current=\"page\"]').textContent.includes('Link report')", true);
    expect(cmAxeViolations($page))->toBe([]);
    cmNoJavaScriptErrors($page);
});

it('draws several counts in one column of the posts list, each opening its report', function (int $width): void {
    lscrPrefer($this->editor, ['lists.post.columns' => ['plugin:linkbook:links']]);
    $page = cmNavigate(cmSignIn($this->editor)->resize($width, 900), '/admin/posts');

    // On a phone a card's columns are behind its arrow (issue 1796).
    if ($width < 640) {
        cmWaitUntil($page, "document.querySelector('[data-test=\"card-details\"]') !== null");
        $page->script("() => document.querySelectorAll('[data-test=\"card-details\"]').forEach((arrow) => arrow.click())");
    }

    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-cell-group\"]') !== null");

    $page->assertScript("document.querySelector('[data-test=\"plugin-cell-group\"]').innerText.includes('12')", true)
        ->assertScript("document.querySelector('[data-test=\"plugin-cell-group\"] a .sr-only').textContent", '12 links in from other posts')
        ->assertScript("document.querySelectorAll('[data-test=\"plugin-cell-group\"] a').length", 1);
    expect(cmAxeViolations($page))->toBe([]);
    $page->click('[data-test="plugin-cell-group"] a');
    cmWaitUntil($page, "document.querySelector('[data-test=\"record-view\"]') !== null");
    cmNoJavaScriptErrors($page);
})->with([1440, 390]);
