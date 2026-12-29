<?php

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

// A terms field that stores slugs: a saved slug shows as a chip with its slug in quiet monospace, and a slug no term has shows Not found.

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PlacardArea::reset();
    $this->editor = User::factory()->create(['name' => 'Eve Editor'])->assignRole('editor');

    // The terms field stores its terms by slug.
    $bySlug = function (array $node) use (&$bySlug): array {
        $node = array_map(fn (mixed $child): mixed => is_array($child) ? $bySlug($child) : $child, $node);

        if (($node['key'] ?? null) === 'terms') {
            $node['storeAs'] = 'slug';
        }

        return $node;
    };
    $manifest = $bySlug(PluginFixtures::manifest('placard'));
    PluginFixtures::use(PluginFixtures::copy('placard', $manifest));
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();

    // An ad whose saved category slug no term has any more.
    DB::table('placard_ads')->insert([
        'name' => 'Stale ad',
        'status' => 'active',
        'impressions' => 0,
        'data' => json_encode(['location' => 'between_items', 'versions' => [['label' => 'Wide', 'code' => '<div>Ad</div>', 'weight' => 1]], 'types' => [], 'terms' => ['no-such-slug']]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($this->editor)->get('/admin/plugin/placard')->assertOk();
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('marks a saved slug that no term has with Not found and the warning tone, so it can be removed', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1440, 900), '/admin/plugin/placard/ads');
    $page->click('[data-test="area-table"] tbody tr:has-text("Stale ad") [data-action="edit"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="record-form"]\') !== null');

    cmWaitUntil($page, 'document.querySelector(\'[data-slot="combobox-chosen"]\')?.textContent.includes("Not found") === true');
    $page->assertSeeIn('[data-slot="combobox-chosen"]', 'no-such-slug')
        ->assertSeeIn('[data-slot="combobox-chosen"]', 'Not found')
        ->assertScript('document.querySelector(\'[data-slot="combobox-chosen"] [data-tone="warn"]\') !== null', true)
        ->assertPresent('[aria-label="Remove no-such-slug, which isn’t a category on this site now"]');

    cmNoJavaScriptErrors($page);
});

it('shows a term just picked by its name, before the form is saved (issue 1540)', function (): void {
    taxonomyTerm('category', 'Harbour');
    $page = cmNavigate(cmSignIn($this->editor)->resize(1440, 900), '/admin/plugin/placard/ads');
    $page->click('[data-test="area-table"] tbody tr:has-text("Stale ad") [data-action="edit"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="terms-picker-terms"] [data-slot="combobox-trigger"]\') !== null');
    $page->click('[data-test="terms-picker-terms"] [data-slot="combobox-trigger"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-slot="combobox-input"]\') !== null');
    $page->type('[data-slot="combobox-input"]', 'Harb');
    cmWaitUntil($page, 'document.querySelector(\'[role="option"]\')?.textContent.includes("Harbour") === true');
    $page->click('[role="option"]:has-text("Harbour")');

    $chips = '[...document.querySelectorAll(\'[data-test="terms-picker-terms"] [data-slot="combobox-chosen"]\')].map((chip) => chip.textContent).join("|")';
    cmWaitUntil($page, "{$chips}.includes('Harbour')");
    $page->assertScript("{$chips}.split('Not found').length", 2);
    cmNoJavaScriptErrors($page);
});

it('shows a saved slug that a term has as the term’s name, with the slug in quiet monospace', function (): void {
    taxonomyTerm('category', 'News');
    DB::table('placard_ads')->where('name', 'Stale ad')->update(['data' => json_encode(['location' => 'between_items', 'versions' => [['label' => 'Wide', 'code' => '<div>Ad</div>', 'weight' => 1]], 'types' => [], 'terms' => ['news']])]);

    $page = cmNavigate(cmSignIn($this->editor)->resize(1440, 900), '/admin/plugin/placard/ads');
    $page->click('[data-test="area-table"] tbody tr:has-text("Stale ad") [data-action="edit"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-slot="combobox-chosen"]\')?.textContent.includes("News") === true');

    $page->assertScript('document.querySelector(\'[data-slot="combobox-chosen"] .font-mono\')?.textContent === "news"', true)
        ->assertScript('document.querySelector(\'[data-slot="combobox-chosen"] [data-tone="warn"]\') === null', true)
        ->assertScript('document.querySelector(\'[data-slot="combobox-chosen"]\').textContent.includes("Not found")', false);

    cmNoJavaScriptErrors($page);
});

it('hints that the plugin saves each term’s slug on a storeAs slug field', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1440, 900), '/admin/plugin/placard/ads');
    $page->click('[data-test="area-table"] tbody tr:has-text("Stale ad") [data-action="edit"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="terms-picker-terms"]\') !== null');

    $page->assertSeeIn('[data-test="terms-picker-terms"]', 'Placard saves each category’s slug, the short form in its address, such as “rivers-state-budget”, not its ID. If you rename a category later, the slug Placard saved stays the old one: come back here and choose the category again.')
        ->assertPresent('[data-test="terms-slug-hint"]')
        ->assertScript('(() => { const hint = document.querySelector(\'[data-test="terms-slug-hint"]\'); const picker = document.querySelector(\'[data-test="terms-picker-terms"] [data-slot="combobox-trigger"]\'); return hint !== null && picker !== null && (picker.getAttribute("aria-describedby") ?? "").split(" ").includes(hint.id); })()', true);

    cmNoJavaScriptErrors($page);
});
