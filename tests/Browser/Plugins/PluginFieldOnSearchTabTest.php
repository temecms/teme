<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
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
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Fixtures/plugins/phraser/src/Phraser.php';

/*
 * A plugin's field on core's own Search tab (issue 1933): between the result
 * preview and the SEO title, marked as the plugin's, with what the plugin's
 * check says of it beneath, and no tab of the plugin's own.
 */

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (TwoEditorsTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('phraser');
    $manifest = PluginFixtures::manifest('phraser');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/phraser', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();

    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    $this->post = lifecycleDraft($this->editor, 'Harbour news');
    $this->edit = "/admin/content/{$this->post->id}/edit";

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->editor)->get($this->edit)->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('draws the field under the result preview, says beneath it what the plugin found, and saves it', function (int $width, string $scheme): void {
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);
    $field = '#editor-plugin_phraser-phrase';
    $said = '[data-test="search-field-check-phraser-phrase"]';
    $says = fn (mixed $page, string $words): mixed => cmWaitUntil($page, "(document.querySelector('{$said}')?.textContent ?? '').includes(".json_encode($words, JSON_THROW_ON_ERROR).')');

    // Written where Save draft is in view, then looked at in its own width.
    $page = cmOpenSearch(cmEditorSettled(cmNavigate(cmSignIn($this->editor)->resize(1440, 900), $this->edit)));
    $says($page, 'Nothing is checked until you add one.');

    // Second of the tab's rows, before the SEO title; the plugin has no tab.
    expect($page->script('() => [...document.querySelectorAll(\'[data-test="search-section"] [role="tabpanel"]:not([hidden]) [data-slot="box-row-guide"]\')].map((row) => (row.querySelector("label, span")?.textContent ?? "").trim())'))->toBe(['Result preview', 'Target phrase', 'SEO title', 'Meta description'])
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="search-section"] [role="tab"]\')].map((tab) => tab.textContent.trim())'))->toBe(['Search', 'Social', 'Schema', 'Advanced']);

    // Marked as the plugin's, and described by its help and what was found.
    $page->assertAttribute($field, 'aria-describedby', 'editor-plugin_phraser-phrase-hint editor-plugin_phraser-phrase-check')
        ->assertScript("document.querySelector('{$field}').closest('[data-slot=\"box-row\"]').textContent.includes('Phraser')", true)
        ->assertScript("document.querySelector('{$said} button') === null", true);

    // What was typed isn't checked before it is saved, and the line says so.
    $page->type($field, 'ferry');
    $says($page, 'Checked again when you save.');
    $state = "document.querySelector('[data-test=\"save-state\"]')";
    cmWaitUntil($page, "{$state}?.dataset.state === 'saved' && {$state}?.dataset.savedAt !== undefined");
    $page->click('[aria-label="Post settings"] button:text-is("Save draft")');
    $says($page, 'Used in 0 of 1 places. Not yet in the title.');
    $page->resize($width, 900);
    expect((array) ContentRevision::query()->findOrFail(Content::query()->findOrFail($this->post->id)->working_revision_id)->fields)->toMatchArray(['plugin_phraser' => ['phrase' => 'ferry']]);

    // See all opens the checks at the plugin's.
    $page->click("{$said} button");
    cmWaitUntil($page, 'document.querySelector(\'[data-test="search-checks-toggle"]\').getAttribute("aria-expanded") === "true" && document.activeElement?.id === "search-checks-phraser"');
    cmNoAccessibilityIssues($page, 3);
    expect($page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)'))->toBe(0);

    // Its check in the list leads back to the field, on the same tab.
    $page->click('#search-checks-phraser button:has-text("Target phrase")');
    cmWaitUntil($page, 'document.activeElement?.id === "editor-plugin_phraser-phrase"');
})->with([[1440, 'light'], [375, 'dark']]);
